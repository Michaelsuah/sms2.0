<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Server-side cache of map responses (§8.8.4 "server-side caching"). Keys are tenant-independent (the map is central
 * data) and include the caller's domain, a hash of their SCOPE and the normalised bbox and filters, so two scopes never
 * share an entry. Every location change bumps a version AFTER the central transaction commits, so a request running
 * during the transaction cannot store the old answer under the new version. Other profile, district or tenant-status
 * changes are picked up within the 60 s lifetime (P14-F7 wires them to bump() as well).
 */
final class GeoCache
{
    private const VERSION_KEY = 'mapping:geo:version';

    public function bump(): void
    {
        // Runs at once outside a transaction; inside one, only after it commits (never on rollback).
        DB::connection('central')->afterCommit(static fn () => Cache::store()->increment(self::VERSION_KEY));
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $parameters
     * @param  Closure(): T  $build
     * @return T
     */
    public function remember(string $domain, string $scopeHash, array $parameters, Closure $build): mixed
    {
        ksort($parameters);
        $version = (int) Cache::store()->get(self::VERSION_KEY, 0);
        $key = 'mapping:geo:'.$domain.':v'.$version.':'.hash('sha256', $scopeHash.'|'.json_encode($parameters, JSON_THROW_ON_ERROR));

        return Cache::store()->remember($key, (int) config('alt.mapping.geo.cache_seconds'), $build);
    }
}
