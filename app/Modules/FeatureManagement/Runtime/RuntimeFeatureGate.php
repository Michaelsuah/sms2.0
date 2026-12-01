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

        $tenantId = $this->context->tenantId();
        if ($tenantId !== null) {
            return $this->stateForTenantId($tenantId, $featureKey)->permits($action);
        }

        $feature = $this->catalog->find($featureKey);
        if ($feature === null || ! FeatureStateResolver::released($feature)) {
            return false;
        }

        return $feature->activation_class === ActivationClass::Platform
            || ($feature->activation_class === ActivationClass::Central && $feature->domain === 'governance');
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
        $snapshot = $this->cache->get($tenant->id);
        if ($snapshot === null) {
            $snapshot = $this->resolver->snapshot($tenant);
            $this->cache->put($tenant->id, $snapshot);
        }

        return $snapshot;
    }

    private function stateForTenantId(string $tenantId, string $featureKey): FeatureState
    {
        $snapshot = $this->cache->get($tenantId);
        if ($snapshot === null) {
            $tenant = Tenant::query()->find($tenantId);
            if ($tenant === null) {
                return FeatureState::Inactive;
            }
            $snapshot = $this->resolver->snapshot($tenant);
            $this->cache->put($tenantId, $snapshot);
        }

        return $snapshot->state($featureKey);
    }
}
