<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Per-school cache of effective feature states (§8.7.3 "Feature states are cached per tenant and invalidated on
 * change", FEA-03, TEN-06). Keys use the TenantCache prefix "t:{tenant_id}:" so one school's entry can never be
 * read for another. A catalog-wide stamp is part of every key: a catalog, dependency or plan change bumps the stamp
 * and so invalidates every school at once; a school-level change bumps that school's generation (code review S2).
 * The key is taken BEFORE the snapshot is computed and the snapshot is stored under that key, so a snapshot computed
 * from data read before a change can never be stored under the key that is current after the change.
 *
 * Request/job scoped (bound with scoped()): the in-memory copy never outlives one request or one queued job.
 */
final class FeatureStateCache
{
    public const STAMP_KEY = 'features:catalog-stamp';

    public const TTL_SECONDS = 600;

    /** @var array<string, FeatureSnapshot> */
    private array $memo = [];

    public function __construct(private readonly CacheFactory $cache) {}

    public function key(string $tenantId): string
    {
        return 't:'.$tenantId.':features:'.$this->stamp().':'.$this->generation($tenantId);
    }

    /**
     * The snapshot under $key (from key(), taken before computing), or null.
     */
    public function get(string $tenantId, ?string $key = null): ?FeatureSnapshot
    {
        $key ??= $this->key($tenantId);
        if (isset($this->memo[$key]) && $this->memo[$key]->isFresh()) {
            return $this->memo[$key];
        }

        $stored = $this->store()->get($key);
        $snapshot = is_array($stored) ? FeatureSnapshot::fromArray($stored) : null;

        if ($snapshot === null || ! $snapshot->isFresh()) {
            return null;
        }

        return $this->memo[$key] = $snapshot;
    }

    /** Stores under $key, the key taken before the snapshot was computed. */
    public function put(string $key, FeatureSnapshot $snapshot): void
    {
        $this->memo[$key] = $snapshot;
        $this->store()->put($key, $snapshot->toArray(), self::TTL_SECONDS);
    }

    /** A change for one school (state, override, schedule, tenant status or plan): a new generation. */
    public function forgetTenant(string $tenantId): void
    {
        $this->memo = [];
        $this->store()->forget($this->key($tenantId));
        $this->store()->forever($this->generationKey($tenantId), (string) Str::ulid());
    }

    private function generation(string $tenantId): string
    {
        $generation = $this->store()->get($this->generationKey($tenantId));

        return is_string($generation) && $generation !== '' ? $generation : '0';
    }

    private function generationKey(string $tenantId): string
    {
        return 't:'.$tenantId.':features-generation';
    }

    /** A change that can affect every school (catalog, release status, dependency, plan, plan assignment). */
    public function bumpCatalog(): void
    {
        $this->memo = [];
        $this->store()->forever(self::STAMP_KEY, (string) Str::ulid());
    }

    private function stamp(): string
    {
        $stamp = $this->store()->get(self::STAMP_KEY);
        if (! is_string($stamp) || $stamp === '') {
            $stamp = (string) Str::ulid();
            $this->store()->forever(self::STAMP_KEY, $stamp);
        }

        return $stamp;
    }

    private function store(): Repository
    {
        return $this->cache->store();
    }
}
