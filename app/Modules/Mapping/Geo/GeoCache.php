<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Server-side cache of map responses (§8.8.4 "server-side caching"). Keys are tenant-independent (the map is central
 * data) and include the caller's domain, a hash of their SCOPE and the normalised bbox and filters, so two scopes never
 * share an entry. Every location or profile change bumps a version, so a cached answer never outlives a change.
 */
final class GeoCache
{
    private const VERSION_KEY = 'mapping:geo:version';

    public function bump(): void
    {
        Cache::store()->increment(self::VERSION_KEY);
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
