<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

use Illuminate\Contracts\Cache\Factory as CacheFactory;

/**
 * Short-lived store of computed impact previews (D8-1). Keys carry the school prefix "t:{tenant_id}:" (TEN-06), so a
 * preview of one school can never be confirmed for another.
 */
final class PreviewStore
{
    public function __construct(private readonly CacheFactory $cache) {}

    public function put(ImpactPreview $preview): void
    {
        $this->cache->store()->put($this->key($preview->tenantId, $preview->id), $preview->toArray(), now()->addMinutes((int) config('alt.features.preview_ttl_minutes', 30)));
    }

    public function get(string $tenantId, string $previewId): ?ImpactPreview
    {
        $data = $this->cache->store()->get($this->key($tenantId, $previewId));

        return is_array($data) && ($data['tenant_id'] ?? null) === $tenantId ? ImpactPreview::fromArray($data) : null;
    }

    private function key(string $tenantId, string $previewId): string
    {
        return 't:'.$tenantId.':feature-preview:'.$previewId;
    }
}
