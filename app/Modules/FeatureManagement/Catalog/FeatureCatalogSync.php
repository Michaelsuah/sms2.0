<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\FeatureDependency;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use LogicException;

/**
 * Writes the code catalog (FeatureCatalog) to the central `features` and `feature_dependencies` tables (FEA-01).
 * Idempotent; run by the seeder and `php artisan features:sync`.
 *
 * - New entries get their initial release status. Existing entries keep the release status an administrator set
 *   (§8.7.2); everything else follows the code.
 * - An entry removed from the code is RETIRED, never deleted (keys are permanent).
 * - Catalog dependencies follow the code; admin-configured dependencies are never touched.
 * - The catalog is validated first: parents and dependencies exist, no cycles, base entries depend only on base or
 *   platform entries (a base entry is always active, D-49), and every permission names a known feature key.
 */
final class FeatureCatalogSync
{
    public function __construct(private readonly FeatureStateCache $cache) {}

    /** @return array{created: int, updated: int, retired: int} */
    public function sync(): array
    {
        self::validate();
        $definitions = FeatureCatalog::all();
        $permissions = self::permissionsByFeature();
        $counts = ['created' => 0, 'updated' => 0, 'retired' => 0];

        (new Feature)->getConnection()->transaction(function () use ($definitions, $permissions, &$counts) {
            foreach ($definitions as $key => $d) {
                $attributes = [
                    'name' => $d->name,
                    'description' => $d->description,
                    'level' => $d->level,
                    'parent_key' => $d->parent,
                    'activation_class' => $d->class,
                    'domain' => $d->domain,
                    'deactivatable' => $d->deactivatable,
                    'production_gate' => $d->productionGate,
                    'default_permissions' => $permissions[$key] ?? [],
                    'background_jobs' => $d->jobs,
                    'sections' => $d->sections,
                    'catalog_version' => FeatureCatalog::VERSION,
                ];

                $feature = Feature::query()->where('key', $key)->first();
                if ($feature === null) {
                    Feature::query()->create(['key' => $key, 'release_status' => $d->initialRelease, ...$attributes]);
                    $counts['created']++;
                } else {
                    // A fixed entry (Feature Management itself) always carries its code release status.
                    $feature->fill(FeatureCatalog::isFixed($key) ? [...$attributes, 'release_status' => $d->initialRelease] : $attributes);
                    if ($feature->isDirty()) {
                        $feature->save();
                        $counts['updated']++;
                    }
                }

                foreach ($d->dependsOn as $required) {
                    FeatureDependency::query()->updateOrCreate(
                        ['feature_key' => $key, 'requires_key' => $required],
                        ['source' => FeatureDependency::SOURCE_CATALOG],
                    );
                }
                FeatureDependency::query()->where('feature_key', $key)->where('source', FeatureDependency::SOURCE_CATALOG)
                    ->whereNotIn('requires_key', $d->dependsOn)->delete();
            }

            $counts['retired'] = Feature::query()->whereNotIn('key', array_keys($definitions))
                ->where('release_status', '!=', ReleaseStatus::Retired->value)
                ->update(['release_status' => ReleaseStatus::Retired->value]);
        });

        $this->cache->bumpCatalog();

        return $counts;
    }

    /** Fails with a list of every problem in the code catalog (also run by tests/Unit/FeatureManagement). */
    public static function validate(): void
    {
        $all = FeatureCatalog::all();
        $problems = [];

        foreach ($all as $key => $d) {
            if (preg_match('/^[a-z][a-z_]*(\.[a-z][a-z_]*)*$/', $key) !== 1 || strlen($key) > 64) {
                $problems[] = "{$key}: invalid key";
            }
            if (Foundations::has($key)) {
                $problems[] = "{$key}: foundations are not catalog entries (§8.7.4)";
            }
            if ($d->parent !== null && ! isset($all[$d->parent])) {
                $problems[] = "{$key}: unknown parent {$d->parent}";
            }
            if (($d->level === FeatureLevel::Module) !== ($d->parent === null)) {
                $problems[] = "{$key}: modules have no parent; submodules and capabilities have one";
            }
            foreach ($d->dependsOn as $required) {
                if (! isset($all[$required])) {
                    $problems[] = "{$key}: unknown dependency {$required}";
                } elseif ($d->isBase() && $all[$required]->class === ActivationClass::Central) {
                    $problems[] = "{$key}: a base entry cannot depend on a centrally activated one ({$required})";
                } elseif ($d->class === ActivationClass::Platform && $all[$required]->class !== ActivationClass::Platform) {
                    $problems[] = "{$key}: a platform service depends only on platform services ({$required})";
                }
            }
        }

        foreach (array_keys($all) as $key) {
            if (self::reaches($key, $key, $all, [])) {
                $problems[] = "{$key}: dependency cycle";
            }
        }

        foreach (PermissionCatalog::all() as $permission) {
            if (! FeatureCatalog::isKnownKey($permission->featureKey)) {
                $problems[] = "permission {$permission->qualifiedKey()}: unknown feature key {$permission->featureKey}";
            }
        }

        if ($problems !== []) {
            throw new LogicException("The feature catalog is invalid:\n- ".implode("\n- ", $problems));
        }
    }

    /**
     * Whether $target is reachable from $from through dependencies and parents.
     *
     * @param  array<string, FeatureDefinition>  $all
     * @param  array<string, true>  $seen
     */
    private static function reaches(string $from, string $target, array $all, array $seen): bool
    {
        $next = [...($all[$from]->dependsOn ?? []), ...(($all[$from]->parent ?? null) !== null ? [$all[$from]->parent] : [])];
        foreach ($next as $n) {
            if ($n === $target) {
                return true;
            }
            if (! isset($seen[$n]) && isset($all[$n])) {
                $seen[$n] = true;
                if (self::reaches($n, $target, $all, $seen)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, list<string>> feature key => qualified permission keys (§8.7.1 "default role permissions") */
    public static function permissionsByFeature(): array
    {
        $out = [];
        foreach (PermissionCatalog::all() as $permission) {
            $out[$permission->featureKey][] = $permission->qualifiedKey();
        }

        return $out;
    }
}
