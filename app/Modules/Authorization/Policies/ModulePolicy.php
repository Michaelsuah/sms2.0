<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Policies;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Identity\Contracts\Identity;

/**
 * Base class of every module policy (Prompt 07 task 7, §8.7.3, §16.2, §18.5 "Permission-scoped access", ADR 0010 §6).
 *
 * allows() is the one decision a policy method returns: feature state AND permission AND (when the record is scoped)
 * an active assignment/link/ownership. Each helper is also available on its own. Geographic scope for governance
 * queries is applied to the query itself (GeoScope / ->withinGeoScope), not here.
 */
abstract class ModulePolicy
{
    public function __construct(
        protected readonly Permissions $permissions,
        protected readonly ScopeEvaluator $scopes,
        protected readonly FeatureGate $features,
    ) {}

    /** Role permission held by one of the user's roles in their own domain (§16). */
    protected function permits(Identity $user, string $permission): bool
    {
        return $this->permissions->has($user, $permission);
    }

    /** An active assignment, formal link or ownership covers the record (§10.3.1, §16.2). */
    protected function inScope(Identity $user, ScopeTarget $target): bool
    {
        return $this->scopes->covers($user, $target);
    }

    /** Feature state permits the action (§8.7.3): released, entitled, activation state (Prompt 08 RuntimeFeatureGate). */
    protected function featureAllows(string $featureKey, string $action): bool
    {
        return $this->features->allows($featureKey, $action);
    }

    /**
     * Feature state (of the permission's module) + permission + scope. $action "view" or "write".
     */
    protected function allows(Identity $user, string $permission, ?ScopeTarget $target = null, string $action = 'write'): bool
    {
        $definition = PermissionCatalog::find($user->authGuard()->auditDomain(), $permission);

        return $definition !== null
            && $this->featureAllows($definition->featureKey, $action)
            && $this->permits($user, $permission)
            && ($target === null || $this->inScope($user, $target));
    }
}
