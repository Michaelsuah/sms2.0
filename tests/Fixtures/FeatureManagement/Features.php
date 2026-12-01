<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Test helpers for feature state (Prompt 08). Tests that exercise OTHER rules (permission, scope) use enable() to make
 * the features they need usable for a school, with every requirement. Prompt 08's own acceptance tests go through
 * ActivationService instead, so the activation rules themselves are tested on the real path.
 */
final class Features
{
    /** The complete catalog in the central test database (idempotent). */
    public static function catalog(): void
    {
        if (Feature::query()->doesntExist()) {
            app(FeatureCatalogSync::class)->sync();
        }
        app(CatalogRepository::class)->refresh();
    }

    /** Sets the release status of features (and nothing else). */
    public static function release(ReleaseStatus $status, string ...$keys): void
    {
        self::catalog();
        Feature::query()->whereIn('key', $keys)->update(['release_status' => $status->value]);
        self::changed();
    }

    /**
     * Makes $keys fully usable for $tenant: releases them and everything they require (parents and dependencies,
     * transitively), entitles the school with a grant override, and records Active for every centrally activated one.
     */
    public static function enable(Tenant $tenant, string ...$keys): void
    {
        self::catalog();
        $catalog = app(CatalogRepository::class);
        $all = self::closure($catalog, $keys);

        Feature::query()->whereIn('key', $all)->whereNotIn('release_status', [ReleaseStatus::Pilot->value, ReleaseStatus::GenerallyAvailable->value])
            ->update(['release_status' => ReleaseStatus::Pilot->value]);

        foreach ($all as $key) {
            if ($catalog->find($key)?->activation_class !== ActivationClass::Central) {
                continue;
            }
            TenantFeatureOverride::query()->create([
                'tenant_id' => $tenant->id, 'feature_key' => $key, 'effect' => OverrideEffect::Grant, 'reason' => 'Test fixture',
                'starts_at' => CarbonImmutable::now()->subMinute(), 'approved_by' => (string) Str::ulid(),
            ]);
            TenantFeatureState::query()->updateOrCreate(['tenant_id' => $tenant->id, 'feature_key' => $key], ['state' => FeatureState::Active, 'version' => 1]);
        }

        self::changed();
    }

    /** @param list<string> $keys @return list<string> */
    public static function closure(CatalogRepository $catalog, array $keys): array
    {
        $out = [];
        $stack = $keys;
        while ($stack !== []) {
            $key = array_pop($stack);
            if (isset($out[$key]) || $catalog->find($key) === null) {
                continue;
            }
            $out[$key] = true;
            $parent = $catalog->find($key)->parent_key;
            $stack = [...$stack, ...$catalog->requires($key), ...($parent !== null ? [$parent] : [])];
        }

        return array_keys($out);
    }

    public static function changed(): void
    {
        app(CatalogRepository::class)->refresh();
        app(FeatureStateCache::class)->bumpCatalog();
    }
}
