<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

/**
 * Job middleware: a job with the same (scope, key) runs to completion at most once (IR-03).
 * A duplicate of a finished job is skipped; a duplicate of a running job is released back to the queue.
 */
final class RunOnce
{
    public function __construct(private readonly int $retryAfterSeconds = 30) {}

    public function handle(IdempotentJob $job, callable $next): void
    {
        $store = app(IdempotencyStore::class);
        $hash = hash('sha256', $job::class."\n".$job->idempotencyScope()."\n".$job->idempotencyKey());
        $attempt = $store->begin('job:'.$job->idempotencyScope(), $job->idempotencyKey(), $hash);

        if ($attempt->outcome === Outcome::Replay) {
            return;
        }
        if ($attempt->outcome !== Outcome::Acquired) {
            if (method_exists($job, 'release')) {
                $job->release($this->retryAfterSeconds);

                return;
            }
            throw new IdempotencyConflict($attempt->outcome);
        }

        try {
            $next($job);
        } catch (\Throwable $e) {
            $store->release($attempt->record);
            throw $e;
        }

        $store->complete($attempt->record, 200, [], 'null');
    }
}
