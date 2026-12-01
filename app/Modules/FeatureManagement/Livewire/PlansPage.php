<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Activation\PlatformAuthority;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Plans and their feature entitlements (§8.7.2 "activate features from a subscription plan's entitlements").
 * No prices here: pricing is Prompt 26, supplied by AfroLandTech (D-34, EV-11). Requires plans.manage.
 */
#[Title('Plans and entitlements')]
final class PlansPage extends PlatformScreen
{
    public string $newKey = '';

    public string $newName = '';

    public string $newDescription = '';

    public string $planKey = '';

    /** @var list<string> */
    public array $selected = [];

    public string $reason = '';

    protected function permission(): string
    {
        return PlatformAuthority::PLANS;
    }

    public function createPlan(): void
    {
        $this->attempt(function () {
            $plan = app(EntitlementService::class)->createPlan($this->actor(), $this->newKey, $this->newName, $this->newDescription === '' ? null : $this->newDescription);
            $this->planKey = $plan->key;
            $this->selected = [];
        }, 'Plan created.', 'create');
        $this->newKey = $this->newName = $this->newDescription = '';
    }

    public function updatedPlanKey(): void
    {
        $this->selected = Plan::query()->where('key', $this->planKey)->first()?->featureKeys() ?? [];
    }

    public function saveEntitlements(): void
    {
        $plan = Plan::query()->where('key', $this->planKey)->firstOrFail();
        $this->attempt(fn () => app(EntitlementService::class)->setPlanFeatures($this->actor(), $plan, $this->selected, $this->reason),
            'Entitlements saved.', 'entitlements');
        $this->reason = '';
    }

    public function toggleActive(): void
    {
        $plan = Plan::query()->where('key', $this->planKey)->firstOrFail();
        $this->attempt(fn () => app(EntitlementService::class)->setPlanActive($this->actor(), $plan, ! $plan->is_active, $this->reason),
            'Plan status changed.', 'entitlements');
    }

    public function render(CatalogRepository $catalog): View
    {
        return view('features::livewire.plans', [
            'plans' => Plan::query()->orderBy('key')->get(),
            'plan' => $this->planKey === '' ? null : Plan::query()->where('key', $this->planKey)->first(),
            'features' => array_filter($catalog->features(), fn ($f) => $f->activation_class === ActivationClass::Central),
            'schoolCounts' => Tenant::query()->whereNotNull('plan_ref')->selectRaw('plan_ref, count(*) as n')->groupBy('plan_ref')->pluck('n', 'plan_ref')->all(),
        ]);
    }
}
