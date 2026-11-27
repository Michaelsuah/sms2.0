<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;

/**
 * School-scoped cache (TEN-06). Every key is prefixed "t:{tenant_id}:" for the resolved school, so two schools can
 * never read or overwrite each other's entries. With no school resolved, every call throws (fail closed).
 * Platform-wide cache entries use the Cache facade directly and must not hold school data.
 */
final class TenantCache
{
    public function __construct(private readonly CacheFactory $cache, private readonly TenantContext $context) {}

    public function key(string $key): string
    {
        return 't:'.$this->context->requireTenantId().':'.$key;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store()->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, \DateTimeInterface|\DateInterval|int|null $ttl = null): bool
    {
        return $this->store()->put($this->key($key), $value, $ttl);
    }

    public function has(string $key): bool
    {
        return $this->store()->has($this->key($key));
    }

    public function forget(string $key): bool
    {
        return $this->store()->forget($this->key($key));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, \DateTimeInterface|\DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return $this->store()->remember($this->key($key), $ttl, $callback);
    }

    private function store(): Repository
    {
        return $this->cache->store();
    }
}
