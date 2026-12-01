<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * "The school is entitled (plan or override)" (§8.7.2, §8.7.3). A feature is entitled when the school's plan
 * (tenants.plan_ref = plans.key, plan active) includes it or a grant override is in force, and no withhold override
 * is in force (a withhold always wins). Base and platform entries need no entitlement.
 */
final class Entitlements
{
    /**
     * @return array{entitled: array<string, true>, valid_until: CarbonImmutable|null, plan: string|null}
     */
    public function for(Tenant $tenant, ?CarbonImmutable $at = null): array
    {
        $at ??= CarbonImmutable::now();
        $entitled = [];

        $plan = $tenant->plan_ref === null ? null : Plan::query()->where('key', $tenant->plan_ref)->where('is_active', true)->first();
        foreach ($plan?->featureKeys() ?? [] as $key) {
            $entitled[$key] = true;
        }

        $overrides = TenantFeatureOverride::query()->where('tenant_id', $tenant->id)->whereNull('revoked_at')->get();
        $withheld = [];
        $validUntil = null;

        foreach ($overrides as $override) {
            // The next moment any override starts or ends bounds how long this answer is valid.
            foreach ([$override->starts_at, $override->ends_at] as $moment) {
                if ($moment !== null && $moment->greaterThan($at) && ($validUntil === null || $moment->lessThan($validUntil))) {
                    $validUntil = $moment;
                }
            }

            $inForce = $override->starts_at->lessThanOrEqualTo($at) && ($override->ends_at === null || $override->ends_at->greaterThan($at));
            if (! $inForce) {
                continue;
            }

            if ($override->effect === OverrideEffect::Grant) {
                $entitled[$override->feature_key] = true;
            } else {
                $withheld[$override->feature_key] = true;
            }
        }

        return ['entitled' => array_diff_key($entitled, $withheld), 'valid_until' => $validUntil, 'plan' => $plan?->key];
    }
}
