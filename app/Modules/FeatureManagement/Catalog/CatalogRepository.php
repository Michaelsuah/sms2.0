<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\FeatureDependency;

/**
 * The stored catalog (features + catalog and admin dependencies), read once per request or job (scoped binding).
 */
final class CatalogRepository
{
    /** @var array<string, Feature>|null */
    private ?array $features = null;

    /** @var array<string, list<string>>|null */
    private ?array $requires = null;

    /** @return array<string, Feature> */
    public function features(): array
    {
        return $this->features ??= Feature::query()->orderBy('key')->get()->keyBy('key')->all();
    }

    public function find(string $key): ?Feature
    {
        $features = $this->features();

        return array_key_exists($key, $features) ? $features[$key] : null;
    }

    /** @return list<string> Keys $key requires: its dependencies (catalog + admin). The parent is handled separately. */
    public function requires(string $key): array
    {
        return $this->requiresMap()[$key] ?? [];
    }

    /** @return list<string> Keys that require $key directly, or have it as parent. */
    public function dependents(string $key): array
    {
        $out = [];
        foreach ($this->requiresMap() as $feature => $required) {
            if (in_array($key, $required, true)) {
                $out[] = $feature;
            }
        }
        foreach ($this->features() as $feature) {
            if ($feature->parent_key === $key) {
                $out[] = $feature->key;
            }
        }

        return array_values(array_unique($out));
    }

    /** @return array<string, list<string>> */
    private function requiresMap(): array
    {
        if ($this->requires === null) {
            $this->requires = [];
            foreach (FeatureDependency::query()->orderBy('requires_key')->get() as $dependency) {
                $this->requires[$dependency->feature_key][] = $dependency->requires_key;
            }
        }

        return $this->requires;
    }

    /** After a catalog change in this request. */
    public function refresh(): void
    {
        $this->features = null;
        $this->requires = null;
    }
}
