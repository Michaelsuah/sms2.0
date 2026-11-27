<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Idempotency key store (IR-03, §14.3 "idempotency key per transaction", §29.A.6 core data integrity).
 *
 * Keyed by (scope, key). The first caller acquires the key, does the work and stores the result; a repeat with the
 * same request gets the stored result; a repeat with a different request is a conflict. Uniqueness is enforced by
 * the database, so two concurrent first requests cannot both acquire the key. Inside a resolved school the school's
 * own table is used; otherwise the central one.
 */
final class IdempotencyStore
{
    /** The current school is looked up at call time, never captured at construction. */
    public function __construct(private readonly Container $container) {}

    public function begin(string $scope, string $key, string $requestHash): Attempt
    {
        if ($scope === '' || $key === '' || preg_match('/^[0-9a-f]{64}$/', $requestHash) !== 1) {
            throw new LogicException('An idempotency scope, key and SHA-256 request hash are required.');
        }

        $scope = self::fitScope($scope);

        for ($try = 0; $try < 2; $try++) {
            $existing = $this->query()->where('scope', $scope)->where('idempotency_key', $key)->first();

            if ($existing !== null && $this->isStale($existing)) {
                $this->query()->whereKey($existing->getKey())->delete();
                $existing = null;
            }

            if ($existing !== null) {
                return new Attempt($this->outcomeFor($existing, $requestHash), $existing);
            }

            $record = $this->newRecord();
            $record->forceFill([
                'scope' => $scope,
                'idempotency_key' => $key,
                'request_hash' => $requestHash,
                'status' => IdempotencyStatus::Processing,
                'expires_at' => Carbon::now('UTC')->addHours((int) config('alt.idempotency.ttl_hours')),
            ]);

            try {
                $record->save();

                return new Attempt(Outcome::Acquired, $record);
            } catch (UniqueConstraintViolationException) {
                // Another request acquired the key between our read and insert: read it again.
            }
        }

        throw new LogicException('The idempotency key could not be acquired.');
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function complete(IdempotencyKey|TenantIdempotencyKey $record, int $status, array $headers, string $body): void
    {
        $record->forceFill([
            'status' => IdempotencyStatus::Completed,
            'response_status' => $status,
            'response_headers' => $headers,
            'response_body' => $body,
        ]);

        // Ownership check: only the row this attempt acquired, still processing. If a retry took the key over after
        // the processing timeout, this attempt must not overwrite it silently.
        $updated = $this->query()
            ->whereKey($record->getKey())
            ->where('request_hash', $record->request_hash)
            ->where('status', IdempotencyStatus::Processing->value)
            ->update($record->getDirty() + ['updated_at' => Carbon::now('UTC')]);

        if ($updated !== 1) {
            throw new IdempotencyConflict(Outcome::InProgress, 'The idempotency key was taken over by a retry after the processing timeout; this result was not stored.');
        }

        $record->syncOriginal();
    }

    /** Forget an acquired key after a failure, so the same request can be retried. */
    public function release(IdempotencyKey|TenantIdempotencyKey $record): void
    {
        $this->query()->whereKey($record->getKey())->where('status', IdempotencyStatus::Processing->value)->delete();
    }

    /**
     * Run $work at most once per (scope, key) — for jobs and webhooks. A repeat returns the first result.
     *
     * @template T of array<array-key, mixed>|scalar|null
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function once(string $scope, string $key, string $requestHash, callable $work): mixed
    {
        $attempt = $this->begin($scope, $key, $requestHash);

        if ($attempt->outcome === Outcome::Replay) {
            return json_decode((string) $attempt->record->response_body, true, 512, JSON_THROW_ON_ERROR);
        }
        if ($attempt->outcome !== Outcome::Acquired) {
            throw new IdempotencyConflict($attempt->outcome);
        }

        try {
            $result = $work();
        } catch (\Throwable $e) {
            $this->release($attempt->record);
            throw $e;
        }

        $this->complete($attempt->record, 200, [], json_encode($result, JSON_THROW_ON_ERROR));

        return $result;
    }

    /** Scopes longer than the 191-character column are shortened to a readable prefix plus their SHA-256. */
    public static function fitScope(string $scope): string
    {
        return strlen($scope) <= 191 ? $scope : substr($scope, 0, 126).'#'.hash('sha256', $scope);
    }

    private function outcomeFor(IdempotencyKey|TenantIdempotencyKey $record, string $requestHash): Outcome
    {
        if (! hash_equals($record->request_hash, $requestHash)) {
            return Outcome::Conflict;
        }

        return $record->status === IdempotencyStatus::Completed ? Outcome::Replay : Outcome::InProgress;
    }

    private function isStale(IdempotencyKey|TenantIdempotencyKey $record): bool
    {
        $now = Carbon::now('UTC');

        if ($record->expires_at->lessThan($now)) {
            return true;
        }

        $timeout = (int) config('alt.idempotency.processing_timeout_seconds');

        return $record->status === IdempotencyStatus::Processing
            && $record->updated_at !== null
            && $record->updated_at->addSeconds($timeout)->lessThan($now);
    }

    private function newRecord(): IdempotencyKey|TenantIdempotencyKey
    {
        return $this->container->make(CurrentTenant::class)->key() === null ? new IdempotencyKey : new TenantIdempotencyKey;
    }

    /** @return Builder<IdempotencyKey>|Builder<TenantIdempotencyKey> */
    private function query(): Builder
    {
        return $this->container->make(CurrentTenant::class)->key() === null ? IdempotencyKey::query() : TenantIdempotencyKey::query();
    }
}
