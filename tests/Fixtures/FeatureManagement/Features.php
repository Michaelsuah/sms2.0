<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Models\PlanFeature;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;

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

    /**
     * A platform administrator holding exactly these platform permissions (granted individually, §16.1).
     *
     * @param  list<string>  $permissions
     */
    public static function platformUser(array $permissions = ['features.activate']): CentralUser
    {
        Identities::centralCatalog();
        $user = Identities::central('platform');
        $role = CentralRole::query()->create(['key' => 'p08_'.Str::lower(Str::random(8)), 'domain' => 'platform', 'name' => 'Feature operator', 'admin_level' => null]);
        $role->permissions()->attach(CentralPermission::query()->where('domain', 'platform')->whereIn('key', $permissions)->pluck('id')->all());
        $user->roles()->attach($role->id);

        return $user;
    }

    /** Puts the school on a new plan that includes $keys (entitlement through a plan, §8.7.2). */
    public static function planWith(Tenant $tenant, string ...$keys): Plan
    {
        $plan = Plan::query()->create(['key' => 'plan-'.Str::lower(Str::random(6)), 'name' => 'Test plan', 'is_active' => true]);
        foreach ($keys as $key) {
            PlanFeature::query()->create(['plan_id' => $plan->id, 'feature_key' => $key]);
        }
        $tenant->forceFill(['plan_ref' => $plan->key])->save();
        self::changed();

        return $plan;
    }

    /**
     * A provisioned school with the sample module installed, and the sample feature (library) and what it needs
     * (Student Management, a base entry) released. Nothing is activated.
     */
    public static function sampleSchool(string $label): Tenant
    {
        $tenant = Identities::school($label);
        self::release(ReleaseStatus::Pilot, SampleModule::FEATURE, 'students');
        Identities::in($tenant, fn () => SampleModule::install());

        return $tenant;
    }

    /** Entitles (grant override) and activates $key for $tenant through the real services. */
    public static function activate(CentralUser $admin, Tenant $tenant, string $key = SampleModule::FEATURE): void
    {
        app(EntitlementService::class)->override($admin, $tenant, $key, OverrideEffect::Grant, 'Pilot school agreement');
        app(ActivationService::class)->activate($admin, $tenant, $key, 'Requested by the school');
    }

    /**
     * Deactivates through the real two-step path: preview (built inside the school), then confirm.
     *
     * @param  array<string, array{action: string, reason?: string}>  $resolutions
     */
    public static function deactivate(CentralUser $admin, Tenant $tenant, FeatureState $target, array $resolutions = [], string $key = SampleModule::FEATURE): mixed
    {
        $service = app(ActivationService::class);
        $previewId = $service->requestPreview($admin, $tenant, $key, $target);

        return $service->deactivate($admin, $tenant, $key, $target, 'Module no longer used this term', $previewId, $resolutions);
    }

    public static function changed(): void
    {
        app(CatalogRepository::class)->refresh();
        app(FeatureStateCache::class)->bumpCatalog();
    }
}
