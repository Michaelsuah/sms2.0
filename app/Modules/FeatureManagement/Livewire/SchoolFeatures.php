<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\ChangeRequestStatus;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Runtime\Entitlements;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateResolver;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One school's features (§8.7.2, §8.7.4, FEA-02, FEA-04): state per feature with the reasons it is not usable,
 * activation (now or scheduled), deactivation with the impact preview and a decision for every pending item, schedule
 * cancellation, overrides, the school's plan and the school's activation history. The school is addressed by its
 * key; the internal tenant ID is never sent to the browser.
 */
#[Title('School features')]
final class SchoolFeatures extends PlatformScreen
{
    #[Locked]
    public string $school = '';

    public string $activateKey = '';

    public string $activateReason = '';

    public string $activateAt = '';

    public string $deactivateKey = '';

    public string $deactivateTarget = 'read_only';

    public string $deactivateReason = '';

    public string $deactivateAt = '';

    #[Locked]
    public ?string $previewId = null;

    #[Locked]
    public ?string $previewKey = null;

    #[Locked]
    public ?string $previewTarget = null;

    /** @var array<string, array{action?: string, reason?: string}> */
    public array $resolutions = [];

    public string $cancelReason = '';

    public string $overrideKey = '';

    public string $overrideEffect = 'grant';

    public string $overrideReason = '';

    public string $overrideEndsAt = '';

    public string $revokeReason = '';

    public string $planKey = '';

    public string $planReason = '';

    public function mount(string $school): void
    {
        $tenant = $this->tenantByKey($school);
        $this->school = $tenant->key;
        $this->planKey = (string) $tenant->plan_ref;
    }

    public function activate(): void
    {
        $this->attempt(function () {
            app(ActivationService::class)->activate($this->actor(), $this->tenant(), $this->activateKey, $this->activateReason, $this->moment($this->activateAt));
        }, $this->activateAt === '' ? 'Activated.' : 'Activation scheduled.', 'activate');
        $this->activateReason = '';
    }

    /** Step 1 of deactivation: build the impact preview inside the school (D8-1). */
    public function previewDeactivation(): void
    {
        $target = FeatureState::tryFrom($this->deactivateTarget) ?? FeatureState::ReadOnly;
        $this->attempt(function () use ($target) {
            $this->previewId = app(ActivationService::class)->requestPreview($this->actor(), $this->tenant(), $this->deactivateKey, $target);
            $this->previewKey = $this->deactivateKey;
            $this->previewTarget = $target->value;
            $this->resolutions = [];
        }, 'Impact preview requested. It appears below when ready.', 'deactivate');
    }

    /** Step 2: confirm with a decision for every pending item. */
    public function confirmDeactivation(): void
    {
        if ($this->previewId === null || $this->previewKey === null || $this->previewTarget === null) {
            $this->addError('deactivate', 'Preview the impact first.');

            return;
        }

        $result = null;
        $ok = $this->attempt(function () use (&$result) {
            $result = app(ActivationService::class)->deactivate(
                $this->actor(), $this->tenant(), $this->previewKey, FeatureState::from((string) $this->previewTarget), $this->deactivateReason,
                (string) $this->previewId, $this->resolutions, $this->moment($this->deactivateAt),
            );
        }, 'Deactivation submitted.', 'deactivate');

        if ($ok) {
            $this->notice = $result === 'queued' ? 'Deactivation submitted. The history below shows the result.' : 'Deactivation scheduled.';
            $this->previewId = $this->previewKey = $this->previewTarget = null;
            $this->resolutions = [];
            $this->deactivateReason = '';
        }
    }

    public function cancelSchedule(string $key): void
    {
        $this->attempt(fn () => app(ActivationService::class)->cancelSchedule($this->actor(), $this->tenant(), $key, $this->cancelReason),
            'Scheduled change cancelled.', 'cancel');
    }

    public function addOverride(): void
    {
        $this->attempt(function () {
            app(EntitlementService::class)->override($this->actor(), $this->tenant(), $this->overrideKey,
                OverrideEffect::tryFrom($this->overrideEffect) ?? OverrideEffect::Grant, $this->overrideReason, $this->moment($this->overrideEndsAt));
        }, 'Override recorded.', 'override');
        $this->overrideReason = '';
    }

    public function revokeOverride(string $id): void
    {
        $override = TenantFeatureOverride::query()->where('tenant_id', $this->tenant()->id)->findOrFail($id);
        $this->attempt(fn () => app(EntitlementService::class)->revokeOverride($this->actor(), $override, $this->revokeReason), 'Override revoked.', 'override');
    }

    public function assignPlan(): void
    {
        $this->attempt(fn () => app(EntitlementService::class)->assignPlan($this->actor(), $this->tenant(), $this->planKey === '' ? null : $this->planKey, $this->planReason),
            'Plan changed.', 'plan');
        $this->planReason = '';
    }

    public function render(CatalogRepository $catalog, RuntimeFeatureGate $gate, FeatureStateResolver $resolver, Entitlements $entitlements): View
    {
        $tenant = $this->tenant();
        $stored = TenantFeatureState::query()->where('tenant_id', $tenant->id)->get()->keyBy('feature_key');
        $entitled = $entitlements->for($tenant)['entitled'];

        $rows = [];
        foreach ($catalog->features() as $feature) {
            if ($feature->activation_class !== ActivationClass::Central) {
                continue;
            }
            $row = $stored->get($feature->key);
            $effective = $gate->stateFor($tenant, $feature->key);
            $rows[] = [
                'feature' => $feature,
                'stored' => $row instanceof TenantFeatureState ? $row->state : FeatureState::Inactive,
                'effective' => $effective,
                'entitled' => isset($entitled[$feature->key]),
                'released' => FeatureStateResolver::released($feature),
                'activate_at' => $row instanceof TenantFeatureState ? $row->activate_at : null,
                'deactivate_at' => $row instanceof TenantFeatureState ? $row->deactivate_at : null,
                'deactivate_to' => $row instanceof TenantFeatureState ? $row->deactivate_to : null,
                'reasons' => $effective === FeatureState::Active ? [] : $resolver->reasons($tenant, $feature->key),
            ];
        }

        $preview = $this->previewId === null ? null : app(ActivationService::class)->preview($tenant, $this->previewId);

        return view('features::livewire.school', [
            'tenant' => $tenant,
            'rows' => $rows,
            'preview' => $preview,
            'catalog' => $catalog->features(),
            'overrides' => TenantFeatureOverride::query()->where('tenant_id', $tenant->id)->orderByDesc('created_at')->limit(50)->get(),
            'history' => TenantFeatureStateChange::query()->where('tenant_id', $tenant->id)->orderByDesc('occurred_at')->limit(50)->get(),
            'requests' => FeatureChangeRequest::query()->where('tenant_id', $tenant->id)->where('status', ChangeRequestStatus::Open->value)->get(),
            'plans' => Plan::query()->orderBy('key')->get(),
            'now' => CarbonImmutable::now(),
        ]);
    }

    private function tenant(): Tenant
    {
        return $this->tenantByKey($this->school);
    }
}
