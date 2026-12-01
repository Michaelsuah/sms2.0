<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditDomain;

/**
 * The parts of the impact preview (§8.7.4): which features stop together, which other features would be degraded
 * (blocking: they must be changed first, §8.7.2), and (inside the school only) the affected users.
 */
final class ImpactAnalyzer
{
    public function __construct(private readonly CatalogRepository $catalog, private readonly RuntimeFeatureGate $gate) {}

    /**
     * The feature and its centrally activated descendants: a submodule or capability cannot be more usable than its
     * parent, so they stop with it. Base descendants (HR staff records) never stop (D-49).
     *
     * @return list<string>
     */
    public function stoppingWith(string $featureKey): array
    {
        $out = [$featureKey];
        foreach ($this->catalog->features() as $feature) {
            if ($feature->parent_key === $featureKey && $feature->activation_class === ActivationClass::Central) {
                $out = [...$out, ...$this->stoppingWith($feature->key)];
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Centrally activated features (not descendants) that depend on $featureKey and are more usable for this school
     * than $target would leave them. A change that would silently degrade them is blocked until they are changed first.
     *
     * @return array<string, string> key => name
     */
    public function blockingDependents(Tenant $tenant, string $featureKey, FeatureState $target): array
    {
        $stopping = $this->stoppingWith($featureKey);
        $out = [];

        foreach ($stopping as $key) {
            foreach ($this->catalog->dependents($key) as $dependent) {
                $feature = $this->catalog->find($dependent);
                if ($feature === null || in_array($dependent, $stopping, true) || $feature->activation_class !== ActivationClass::Central) {
                    continue;
                }
                if ($this->gate->stateFor($tenant, $dependent)->rank() > $target->effective()->rank()) {
                    $out[$dependent] = $feature->name;
                }
            }
        }

        ksort($out);

        return $out;
    }

    /**
     * Number of the resolved school's users holding at least one permission of these features. Runs only inside the
     * school context (BuildImpactPreview). Counts only: no user is named (D8-1).
     *
     * @param  list<string>  $features
     */
    public function affectedUsers(array $features): int
    {
        $keys = [];
        foreach (PermissionCatalog::forDomain(AuditDomain::School) as $permission) {
            if (in_array($permission->featureKey, $features, true)) {
                $keys[] = $permission->key;
            }
        }

        if ($keys === []) {
            return 0;
        }

        return (new SchoolUser)->getConnection()->table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->whereIn('permissions.key', $keys)
            ->distinct()
            ->count('user_roles.user_id');
    }
}
