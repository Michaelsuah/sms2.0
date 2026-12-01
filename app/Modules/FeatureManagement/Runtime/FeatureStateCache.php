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
 * and so invalidates every school at once; a school-level change forgets only that school.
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
        return 't:'.$tenantId.':features:'.$this->stamp();
    }

    public function get(string $tenantId): ?FeatureSnapshot
    {
        if (isset($this->memo[$tenantId]) && $this->memo[$tenantId]->isFresh()) {
            return $this->memo[$tenantId];
        }

        $stored = $this->store()->get($this->key($tenantId));
        $snapshot = is_array($stored) ? FeatureSnapshot::fromArray($stored) : null;

        if ($snapshot === null || ! $snapshot->isFresh()) {
            return null;
        }

        return $this->memo[$tenantId] = $snapshot;
    }

    public function put(string $tenantId, FeatureSnapshot $snapshot): void
    {
        $this->memo[$tenantId] = $snapshot;
        $this->store()->put($this->key($tenantId), $snapshot->toArray(), self::TTL_SECONDS);
    }

    /** A change for one school (state, override, schedule). */
    public function forgetTenant(string $tenantId): void
    {
        unset($this->memo[$tenantId]);
        $this->store()->forget($this->key($tenantId));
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
