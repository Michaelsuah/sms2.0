<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use Carbon\CarbonImmutable;

/**
 * Computes the effective state of every catalog feature for one school (§8.7.3, FEA-03, ADR 0011 §4):
 *
 *   effective(f) = Inactive                  when f is not released, or its production gate (EV) is open in production
 *                = Active                    for a platform service (P) whose own platform dependencies are released
 *                = tenant ceiling            for a base entry (B, D-49): Active for an active tenant; Read-only when the
 *                                             tenant is Suspended or Archived (§9.10); Inactive otherwise
 *                = most restrictive of       for a centrally activated entry (C):
 *                    stored state (none = Inactive; Scheduled = not yet), entitlement (none = Inactive, D8-4),
 *                    effective(parent), effective(each dependency), tenant ceiling
 *
 * Parents and dependencies are combined at run time, so a feature can never be more usable than what it relies on,
 * even if a dependency's entitlement ends later.
 */
final class FeatureStateResolver
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly Entitlements $entitlements,
    ) {}

    public function snapshot(Tenant $tenant, ?CarbonImmutable $at = null): FeatureSnapshot
    {
        $at ??= CarbonImmutable::now();
        $context = $this->context($tenant, $at);
        $states = [];

        foreach (array_keys($this->catalog->features()) as $key) {
            $states[$key] = $this->effective($key, $context, $states, []);
        }

        return new FeatureSnapshot($states, $context['valid_until']);
    }

    /**
     * Plain-language reasons why $key is not fully Active for $tenant (empty when Active). For the platform screens.
     *
     * @return list<string>
     */
    public function reasons(Tenant $tenant, string $key): array
    {
        $feature = $this->catalog->find($key);
        if ($feature === null) {
            return ['Not in the feature catalog.'];
        }

        $context = $this->context($tenant, CarbonImmutable::now());
        $states = [];
        $reasons = [];

        if (! self::released($feature)) {
            $reasons[] = $feature->release_status->isReleased()
                ? 'Blocked in production until external validation '.$feature->production_gate.' is closed.'
                : 'Not released (release status: '.$feature->release_status->label().').';
        }

        if ($feature->activation_class === ActivationClass::Central) {
            $stored = $context['stored'][$key] ?? FeatureState::Inactive;
            if ($stored !== FeatureState::Active) {
                $reasons[] = 'Activation state is '.$stored->label().'.';
            }
            if (! isset($context['entitled'][$key])) {
                $reasons[] = 'The school is not entitled (not in its plan and no grant override).';
            }
            foreach ($this->requirements($feature) as $required) {
                $state = $this->effective($required, $context, $states, []);
                if ($state !== FeatureState::Active) {
                    $name = $this->catalog->find($required)->name ?? $required;
                    $reasons[] = "Requires {$name}, which is {$state->label()} for this school.";
                }
            }
        }

        if ($feature->activation_class !== ActivationClass::Platform && $context['ceiling'] !== FeatureState::Active) {
            $reasons[] = 'The school\'s status ('.$tenant->status->value.') limits it to '.$context['ceiling']->label().'.';
        }

        return $reasons;
    }

    /** True when the feature is released for production (§8.7.3 condition 1). */
    public static function released(Feature $feature): bool
    {
        if (! $feature->release_status->isReleased()) {
            return false;
        }

        // A production gate stays closed in EVERY environment except local development and tests, so a host named
        // "staging", "prod" or "pilot" can never open it by accident (security review SEC8-S1).
        return $feature->production_gate === null
            || app()->environment(['local', 'testing'])
            || in_array($feature->production_gate, (array) config('alt.features.closed_external_gates'), true);
    }

    /** The tenant lifecycle ceiling (D-49: base records become read-only only through suspension or offboarding). */
    public static function ceiling(TenantStatus $status): FeatureState
    {
        return match (true) {
            $status->allowsNormalAccess() => FeatureState::Active,
            $status === TenantStatus::Suspended, $status === TenantStatus::Archived => FeatureState::ReadOnly,
            default => FeatureState::Inactive,
        };
    }

    /** @return list<string> Parent (if any) and dependencies. */
    public function requirements(Feature $feature): array
    {
        $out = $this->catalog->requires($feature->key);
        if ($feature->parent_key !== null) {
            $out[] = $feature->parent_key;
        }

        return array_values(array_unique($out));
    }

    /**
     * @return array{stored: array<string, FeatureState>, entitled: array<string, true>, ceiling: FeatureState, valid_until: CarbonImmutable|null}
     */
    private function context(Tenant $tenant, CarbonImmutable $at): array
    {
        $stored = [];
        foreach (TenantFeatureState::query()->where('tenant_id', $tenant->id)->get() as $row) {
            $stored[$row->feature_key] = $row->state;
        }

        $entitlements = $this->entitlements->for($tenant, $at);

        return [
            'stored' => $stored,
            'entitled' => $entitlements['entitled'],
            'ceiling' => self::ceiling($tenant->status),
            'valid_until' => $entitlements['valid_until'],
        ];
    }

    /**
     * @param  array{stored: array<string, FeatureState>, entitled: array<string, true>, ceiling: FeatureState, valid_until: CarbonImmutable|null}  $context
     * @param  array<string, FeatureState>  $memo
     * @param  array<string, true>  $visiting
     */
    private function effective(string $key, array $context, array &$memo, array $visiting): FeatureState
    {
        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $feature = $this->catalog->find($key);
        // Unknown, cyclic (refused when configured; fail closed here as well) or unreleased: Inactive.
        if ($feature === null || isset($visiting[$key]) || ! self::released($feature)) {
            return $memo[$key] = FeatureState::Inactive;
        }

        $visiting[$key] = true;

        $state = match ($feature->activation_class) {
            // A platform service needs only release, of itself and of the platform services it depends on (S5).
            ActivationClass::Platform => FeatureState::mostRestrictive(FeatureState::Active,
                ...array_map(fn (string $required) => $this->effective($required, $context, $memo, $visiting), $this->requirements($feature))),
            ActivationClass::Base => $context['ceiling'],
            ActivationClass::Central => $this->central($feature, $context, $memo, $visiting),
        };

        return $memo[$key] = $state;
    }

    /**
     * @param  array{stored: array<string, FeatureState>, entitled: array<string, true>, ceiling: FeatureState, valid_until: CarbonImmutable|null}  $context
     * @param  array<string, FeatureState>  $memo
     * @param  array<string, true>  $visiting
     */
    private function central(Feature $feature, array $context, array &$memo, array $visiting): FeatureState
    {
        if (! isset($context['entitled'][$feature->key])) {
            return FeatureState::Inactive;
        }

        $states = [$context['stored'][$feature->key] ?? FeatureState::Inactive, $context['ceiling']];
        foreach ($this->requirements($feature) as $required) {
            $states[] = $this->effective($required, $context, $memo, $visiting);
        }

        return FeatureState::mostRestrictive(...$states);
    }
}
