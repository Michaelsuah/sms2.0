<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\Foundations;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;

/**
 * The feature-state part of every authorization decision (§8.7.3, FEA-03, AUZ-*, replaces Prompt 07's
 * FailClosedFeatureGate). Bound to the Authorization module's FeatureGate contract, so ModulePolicy::featureAllows(),
 * the authz.permission middleware, the feature:<key>,<mode> middleware, Livewire components, menus and jobs all ask
 * the same question.
 *
 *   - Foundation keys (§29.A.6) are always allowed: they are not catalog entries and cannot be deactivated.
 *   - Unknown keys are refused (fail closed).
 *   - With a resolved school: the school's effective state (FeatureStateResolver, cached per school) must permit the
 *     action: Active everything; Read-only view/print/export (§8.7.4).
 *   - Without a school: a released platform service is allowed; a released governance module is allowed (D8-3, Q-105:
 *     governance users have no school context, so only release status applies); any school module is refused.
 */
final class RuntimeFeatureGate implements FeatureGate
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly FeatureStateResolver $resolver,
        private readonly FeatureStateCache $cache,
        private readonly TenantContext $context,
    ) {}

    public function allows(string $featureKey, string $action): bool
    {
        return $this->permits($featureKey, FeatureAction::fromName($action));
    }

    public function permits(string $featureKey, FeatureAction $action): bool
    {
        if (Foundations::has($featureKey)) {
            return true;
        }

        // Unknown keys are refused for every action, archive export included (architecture review R-2).
        $feature = $this->catalog->find($featureKey);
        if ($feature === null) {
            return false;
        }

        $tenantId = $this->context->tenantId();
        if ($tenantId !== null) {
            return $this->stateForTenantId($tenantId, $featureKey)->permits($action);
        }

        return ($feature->activation_class === ActivationClass::Platform
            || ($feature->activation_class === ActivationClass::Central && $feature->domain === 'governance'))
            && $this->releasedWithRequirements($featureKey, []);
    }

    /**
     * Without a school (D8-3): the feature and everything it requires (parent and dependencies, transitively) must be
     * released (code review S5): District Reporting is not usable while School Reporting is unreleased.
     *
     * @param  array<string, true>  $seen
     */
    private function releasedWithRequirements(string $key, array $seen): bool
    {
        $feature = $this->catalog->find($key);
        if ($feature === null || isset($seen[$key]) || ! FeatureStateResolver::released($feature)) {
            return false;
        }

        $seen[$key] = true;
        foreach ($this->resolver->requirements($feature) as $required) {
            if (! $this->releasedWithRequirements($required, $seen)) {
                return false;
            }
        }

        return true;
    }

    /** The effective state of a feature for a school (also used by the platform screens and job middleware). */
    public function stateFor(Tenant $tenant, string $featureKey): FeatureState
    {
        if (Foundations::has($featureKey)) {
            return FeatureState::Active;
        }

        return $this->snapshot($tenant)->state($featureKey);
    }

    public function snapshot(Tenant $tenant): FeatureSnapshot
    {
        $key = $this->cache->key($tenant->id); // before computing (code review S2)
        $snapshot = $this->cache->get($tenant->id, $key);
        if ($snapshot === null) {
            $snapshot = $this->resolver->snapshot($tenant);
            $this->cache->put($key, $snapshot);
        }

        return $snapshot;
    }

    private function stateForTenantId(string $tenantId, string $featureKey): FeatureState
    {
        $key = $this->cache->key($tenantId);
        $snapshot = $this->cache->get($tenantId, $key);
        if ($snapshot === null) {
            $tenant = Tenant::query()->find($tenantId);
            if ($tenant === null) {
                return FeatureState::Inactive;
            }
            $snapshot = $this->resolver->snapshot($tenant);
            $this->cache->put($key, $snapshot);
        }

        return $snapshot->state($featureKey);
    }
}
