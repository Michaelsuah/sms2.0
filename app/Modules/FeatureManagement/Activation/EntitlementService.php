<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Models\PlanFeature;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;

/**
 * Plans, plan entitlements, a school's plan, and school-level overrides (§8.7.2, FEA-02). Plans hold feature
 * entitlements only: prices are Prompt 26 and come from AfroLandTech (D-34, EV-11). Plan changes need plans.manage;
 * overrides need features.activate. Every change is audited; plan changes invalidate every school's cached states.
 */
final class EntitlementService
{
    public function __construct(
        private readonly PlatformAuthority $authority,
        private readonly CatalogRepository $catalog,
        private readonly FeatureStateCache $cache,
        private readonly AuditLogger $audit,
        private readonly UsageGuard $usage,
    ) {}

    public function createPlan(CentralUser $actor, string $key, string $name, ?string $description = null): Plan
    {
        $this->authority->require($actor, PlatformAuthority::PLANS);
        $key = strtolower(trim($key));
        if (preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $key) !== 1) {
            throw new FeatureChangeRefused('A plan code is 2–64 lower-case letters, digits, "-" or "_", starting with a letter.');
        }
        if (Plan::query()->where('key', $key)->exists()) {
            throw new FeatureChangeRefused('A plan with this code already exists. Plan codes are permanent.');
        }

        $plan = Plan::query()->create(['key' => $key, 'name' => trim($name), 'description' => $description, 'is_active' => true]);
        $this->audit->record('features.plan_created', $plan, after: ['key' => $key, 'name' => $plan->name], actor: AuditActor::fromUser($actor));

        return $plan;
    }

    /**
     * Replaces the plan's entitlements with $featureKeys (centrally activated entries only: base and platform entries
     * need no entitlement).
     *
     * @param  list<string>  $featureKeys
     */
    public function setPlanFeatures(CentralUser $actor, Plan $plan, array $featureKeys, string $reason): void
    {
        $this->authority->require($actor, PlatformAuthority::PLANS);
        $this->requireReason($reason);
        $featureKeys = array_values(array_unique($featureKeys));
        foreach ($featureKeys as $key) {
            if ($this->catalog->find($key)?->activation_class !== ActivationClass::Central) {
                throw new FeatureChangeRefused("Only centrally activated features belong in a plan ({$key}).");
            }
        }

        $before = $plan->featureKeys();
        $onPlan = Tenant::query()->where('plan_ref', $plan->key)->pluck('id')->all();
        foreach (array_diff($before, $featureKeys) as $removed) {
            $this->usage->refuseIfUsed($removed, 'Removing it from the plan', $onPlan, withoutGrant: true);
        }
        $plan->getConnection()->transaction(function () use ($plan, $featureKeys, $actor) {
            PlanFeature::query()->where('plan_id', $plan->id)->whereNotIn('feature_key', $featureKeys)->delete();
            foreach ($featureKeys as $key) {
                PlanFeature::query()->firstOrCreate(['plan_id' => $plan->id, 'feature_key' => $key], ['added_by' => $actor->id]);
            }
        });

        $this->cache->bumpCatalog();
        $this->audit->record('features.plan_entitlements_changed', $plan, before: ['features' => $before], after: ['features' => $featureKeys],
            reason: trim($reason), actor: AuditActor::fromUser($actor));
    }

    public function setPlanActive(CentralUser $actor, Plan $plan, bool $active, string $reason): void
    {
        $this->authority->require($actor, PlatformAuthority::PLANS);
        $this->requireReason($reason);
        if (! $active) {
            $onPlan = Tenant::query()->where('plan_ref', $plan->key)->pluck('id')->all();
            foreach ($plan->featureKeys() as $key) {
                $this->usage->refuseIfUsed($key, 'Making the plan not active', $onPlan, withoutGrant: true);
            }
        }

        $before = $plan->is_active;
        $plan->is_active = $active;
        $plan->save();
        $this->cache->bumpCatalog();
        $this->audit->record('features.plan_status_changed', $plan, before: ['is_active' => $before], after: ['is_active' => $active], reason: trim($reason), actor: AuditActor::fromUser($actor));
    }

    /** Puts a school on a plan (tenants.plan_ref), or removes it from any plan with null. */
    public function assignPlan(CentralUser $actor, Tenant $tenant, ?string $planKey, string $reason): void
    {
        $this->authority->require($actor, PlatformAuthority::PLANS);
        $this->requireReason($reason);
        if ($planKey !== null && ! Plan::query()->where('key', $planKey)->exists()) {
            throw new FeatureChangeRefused('Unknown plan.');
        }

        // Features the school uses that only its current plan entitles it to must be in the new plan (C-2).
        $current = $tenant->plan_ref === null ? null : Plan::query()->where('key', $tenant->plan_ref)->where('is_active', true)->first();
        // An inactive plan entitles nothing, so moving onto one loses all of the current plan's features (SEC8-S4 re-verification).
        $next = $planKey === null ? [] : (Plan::query()->where('key', $planKey)->where('is_active', true)->first()?->featureKeys() ?? []);
        foreach (array_diff($current?->featureKeys() ?? [], $next) as $lost) {
            $this->usage->refuseIfUsed($lost, 'Changing the plan', [$tenant->id], withoutGrant: true);
        }

        $before = $tenant->plan_ref;
        $tenant->plan_ref = $planKey;
        $tenant->save();
        $this->cache->forgetTenant($tenant->id);
        $this->audit->record('features.plan_assigned', null, before: ['plan' => $before], after: ['plan' => $planKey], reason: trim($reason),
            tenant: new TenantKey($tenant->key), actor: AuditActor::fromUser($actor));
    }

    /** An authorized school-level override with a reason and optional end date (§8.7.2). */
    public function override(CentralUser $actor, Tenant $tenant, string $featureKey, OverrideEffect $effect, string $reason, ?CarbonImmutable $endsAt = null): TenantFeatureOverride
    {
        $this->authority->require($actor);
        $this->requireReason($reason);
        $reason = trim($reason);
        if ($this->catalog->find($featureKey)?->activation_class !== ActivationClass::Central) {
            throw new FeatureChangeRefused('Overrides apply only to centrally activated features.');
        }
        if ($endsAt !== null && $endsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new FeatureChangeRefused('The end date must be in the future.');
        }
        if ($effect === OverrideEffect::Withhold) {
            $this->usage->refuseIfUsed($featureKey, 'Withholding it', [$tenant->id]);
        }

        $override = TenantFeatureOverride::query()->create([
            'tenant_id' => $tenant->id,
            'feature_key' => $featureKey,
            'effect' => $effect,
            'reason' => $reason,
            'starts_at' => CarbonImmutable::now(),
            'ends_at' => $endsAt,
            'approved_by' => $actor->id,
        ]);

        $this->recordOverride($actor, $tenant, $featureKey, $effect === OverrideEffect::Grant ? TenantFeatureStateChange::OVERRIDE_GRANTED : TenantFeatureStateChange::OVERRIDE_WITHHELD,
            $reason.($endsAt !== null ? ' (until '.$endsAt->toIso8601String().' UTC)' : ''), $override);

        return $override;
    }

    public function revokeOverride(CentralUser $actor, TenantFeatureOverride $override, string $reason): void
    {
        $this->authority->require($actor);
        $this->requireReason($reason);
        if ($override->revoked_at !== null) {
            throw new FeatureChangeRefused('This override is already revoked.');
        }

        // Architecture review C-2a: revoking the grant that entitles a school that uses the feature would cut it off
        // without the §8.7.4 safeguards. Allowed when its plan or another grant still entitles it.
        $tenant = Tenant::query()->findOrFail($override->tenant_id);
        if ($override->effect === OverrideEffect::Grant) {
            $plan = $tenant->plan_ref === null ? null : Plan::query()->where('key', $tenant->plan_ref)->where('is_active', true)->first();
            $otherGrant = TenantFeatureOverride::query()->inForce(CarbonImmutable::now())->where('tenant_id', $tenant->id)
                ->where('feature_key', $override->feature_key)->where('effect', OverrideEffect::Grant->value)->whereKeyNot($override->id)->exists();
            if (! $otherGrant && ! in_array($override->feature_key, $plan?->featureKeys() ?? [], true)) {
                $this->usage->refuseIfUsed($override->feature_key, 'Revoking the grant', [$tenant->id]);
            }
        }

        $override->revoked_at = CarbonImmutable::now();
        $override->revoked_by = $actor->id;
        $override->revoke_reason = trim($reason);
        $override->save();

        $this->recordOverride($actor, $tenant, $override->feature_key, TenantFeatureStateChange::OVERRIDE_REVOKED, trim($reason), $override);
    }

    private function recordOverride(CentralUser $actor, Tenant $tenant, string $featureKey, string $event, string $reason, TenantFeatureOverride $override): void
    {
        TenantFeatureStateChange::query()->create([
            'tenant_id' => $tenant->id,
            'feature_key' => $featureKey,
            'event' => $event,
            'actor_id' => $actor->id,
            'actor_display' => mb_substr($actor->displayName(), 0, 120),
            'reason' => $reason,
            'occurred_at' => CarbonImmutable::now(),
        ]);

        $this->cache->forgetTenant($tenant->id);
        $this->audit->record('features.'.$event, $override, after: ['feature' => $featureKey, 'effect' => $override->effect->value],
            reason: $reason, domain: AuditDomain::Platform, tenant: new TenantKey($tenant->key), actor: AuditActor::fromUser($actor));
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new FeatureChangeRefused('Give a reason (at least 5 characters).');
        }
    }
}
