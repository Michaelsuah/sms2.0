<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\FeatureDependency;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;

/**
 * Release status and configured dependencies (§8.7.1, §8.7.2 "Configure dependencies", FEA-01). Catalog dependencies
 * from the document cannot be removed here; administrators add (and remove) their own. Changes invalidate every
 * school's cached feature states.
 */
final class CatalogAdministration
{
    public function __construct(
        private readonly PlatformAuthority $authority,
        private readonly CatalogRepository $catalog,
        private readonly FeatureStateCache $cache,
        private readonly AuditLogger $audit,
        private readonly UsageGuard $usage,
        private readonly RuntimeFeatureGate $gate,
    ) {}

    public function setReleaseStatus(CentralUser $actor, string $key, ReleaseStatus $status, string $reason): void
    {
        $this->authority->require($actor);
        $feature = $this->catalog->find($key) ?? throw new FeatureChangeRefused('This feature is not in the catalog.');
        if (FeatureCatalog::isFixed($key)) {
            throw new FeatureChangeRefused('The release status of '.$feature->name.' is fixed.');
        }
        $this->requireReason($reason);

        // C-2 / SEC8-S4: taking a released feature back (In development, Retired) would switch it off everywhere at
        // once. A released base entry is never taken back here (D-49; needs an AfroLandTech decision, Q-110); a
        // centrally activated one only when no school uses it any more.
        if ($feature->release_status->isReleased() && ! $status->isReleased()) {
            if ($feature->activation_class === ActivationClass::Base) {
                throw new FeatureChangeRefused('A released base record feature cannot be taken back: every active school relies on it (D-49).');
            }
            if ($feature->activation_class === ActivationClass::Central) {
                $this->usage->refuseIfUsed($key, 'Taking it back from release');
            }
            // Everything that requires it stops too (code review R2): a platform service such as SMS, or a central
            // module, cannot be taken back while a school uses a centrally activated feature that needs it.
            foreach ($this->allDependents($key) as $dependent) {
                if ($this->catalog->find($dependent)?->activation_class === ActivationClass::Central) {
                    $this->usage->refuseIfUsed($dependent, 'Taking '.$feature->name.' back from release');
                }
            }
        }

        $before = $feature->release_status;
        $feature->release_status = $status;
        $feature->save();
        $this->changed();
        $this->audit->record('features.release_status_changed', $feature, before: ['release_status' => $before->value], after: ['release_status' => $status->value],
            reason: trim($reason), actor: AuditActor::fromUser($actor));
    }

    /** @return list<string> every feature that requires $key, directly or through others (parents included) */
    private function allDependents(string $key): array
    {
        $seen = [];
        $queue = [$key];
        while ($queue !== []) {
            foreach ($this->catalog->dependents(array_shift($queue)) as $dependent) {
                if (! isset($seen[$dependent])) {
                    $seen[$dependent] = true;
                    $queue[] = $dependent;
                }
            }
        }

        return array_keys($seen);
    }

    public function addDependency(CentralUser $actor, string $key, string $requires, string $reason): FeatureDependency
    {
        $this->authority->require($actor);
        $this->requireReason($reason);
        $feature = $this->catalog->find($key) ?? throw new FeatureChangeRefused('This feature is not in the catalog.');
        $required = $this->catalog->find($requires) ?? throw new FeatureChangeRefused('The required feature is not in the catalog.');

        if ($key === $requires || $this->reaches($requires, $key)) {
            throw new FeatureChangeRefused('This dependency would create a cycle.');
        }
        if ($feature->activation_class === ActivationClass::Base && $required->activation_class === ActivationClass::Central) {
            throw new FeatureChangeRefused('A base record feature is always active, so it cannot depend on a centrally activated one (D-49).');
        }
        if (FeatureDependency::query()->where('feature_key', $key)->where('requires_key', $requires)->exists()) {
            throw new FeatureChangeRefused('This dependency already exists.');
        }
        // C-2 / code review S6: a new requirement that is not Active where the feature is used would switch it off
        // there without the §8.7.4 safeguards.
        $cutOff = [];
        foreach ($this->usage->schoolsUsing($key) as $schoolKey) {
            $school = Tenant::findByKey($schoolKey);
            if ($school !== null && $this->gate->stateFor($school, $requires) !== FeatureState::Active) {
                $cutOff[] = $schoolKey;
            }
        }
        if ($cutOff !== []) {
            throw new FeatureChangeRefused('These schools use the feature but not what it would require. Activate it for them first:', $cutOff);
        }

        $dependency = FeatureDependency::query()->create([
            'feature_key' => $key, 'requires_key' => $requires, 'source' => FeatureDependency::SOURCE_ADMIN, 'created_by' => $actor->id,
        ]);
        $this->changed();
        $this->audit->record('features.dependency_added', $dependency, after: ['feature' => $key, 'requires' => $requires], reason: trim($reason), actor: AuditActor::fromUser($actor));

        return $dependency;
    }

    public function removeDependency(CentralUser $actor, FeatureDependency $dependency, string $reason): void
    {
        $this->authority->require($actor);
        $this->requireReason($reason);
        if ($dependency->source !== FeatureDependency::SOURCE_ADMIN) {
            throw new FeatureChangeRefused('Dependencies from the architecture catalog cannot be removed.');
        }

        $this->audit->record('features.dependency_removed', $dependency, before: ['feature' => $dependency->feature_key, 'requires' => $dependency->requires_key],
            reason: trim($reason), actor: AuditActor::fromUser($actor));
        $dependency->delete();
        $this->changed();
    }

    /** Whether $to is reachable from $from through dependencies and parents. */
    private function reaches(string $from, string $to): bool
    {
        $stack = [$from];
        $seen = [];
        while ($stack !== []) {
            $key = array_pop($stack);
            if ($key === $to) {
                return true;
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $parent = $this->catalog->find($key)?->parent_key;
            $stack = [...$stack, ...$this->catalog->requires($key), ...($parent !== null ? [$parent] : [])];
        }

        return false;
    }

    private function changed(): void
    {
        $this->catalog->refresh();
        $this->cache->bumpCatalog();
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new FeatureChangeRefused('Give a reason (at least 5 characters).');
        }
    }
}
