<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * Keeps catalog and entitlement changes from cutting a school's access without the §8.7.4 safeguards (architecture
 * review C-2, security review SEC8-S4). Release-status regressions, withhold overrides and plan changes are refused
 * while a school still uses the feature (Active, Read-only, or activation scheduled); the administrator deactivates
 * it per school first, through the impact preview, pending-item decisions and notice. D8-4 (no entitlement = no
 * access) still applies to entitlements that end by themselves.
 */
final class UsageGuard
{
    /**
     * School keys using $featureKey: state Active or Read-only, or an activation scheduled.
     *
     * @param  list<string>|null  $tenantIds  limit to these schools
     * @return list<string>
     */
    public function schoolsUsing(string $featureKey, ?array $tenantIds = null, bool $withoutGrant = false): array
    {
        $query = TenantFeatureState::query()->where('feature_key', $featureKey)
            ->where(fn ($q) => $q->whereIn('state', [FeatureState::Active->value, FeatureState::ReadOnly->value])->orWhereNotNull('activate_at'));
        if ($tenantIds !== null) {
            $query->whereIn('tenant_id', $tenantIds);
        }
        $ids = $query->pluck('tenant_id')->all();

        if ($withoutGrant && $ids !== []) {
            $now = CarbonImmutable::now();
            $granted = TenantFeatureOverride::query()->inForce($now)->where('feature_key', $featureKey)
                ->where('effect', OverrideEffect::Grant->value)->whereIn('tenant_id', $ids)->pluck('tenant_id')->all();
            $ids = array_values(array_diff($ids, $granted));
        }

        return $ids === [] ? [] : Tenant::query()->whereIn('id', $ids)->orderBy('key')->pluck('key')->all();
    }

    /** @param list<string>|null $tenantIds */
    public function refuseIfUsed(string $featureKey, string $what, ?array $tenantIds = null, bool $withoutGrant = false): void
    {
        $schools = $this->schoolsUsing($featureKey, $tenantIds, $withoutGrant);
        if ($schools !== []) {
            throw new FeatureChangeRefused($what.' would cut off schools that use '.$featureKey.'. Deactivate it for them first (with the impact preview):', $schools);
        }
    }
}
