<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * One feature for several selected schools or for every school on a plan (§8.7.2). Each school is checked on its own
 * and gets its own result line; a refusal for one school never stops the others.
 */
#[Title('Bulk activation')]
final class BulkActivation extends PlatformScreen
{
    public string $featureKey = '';

    public string $mode = 'schools';

    /** @var list<string> School keys */
    public array $schools = [];

    public string $planKey = '';

    public string $action = 'activate';

    public string $reason = '';

    public string $at = '';

    /** @var array<string, string> */
    public array $results = [];

    public function run(): void
    {
        $this->results = [];
        $this->attempt(function () {
            $tenants = $this->mode === 'plan'
                ? Tenant::query()->where('plan_ref', $this->planKey === '' ? '-' : $this->planKey)->orderBy('key')->get()
                : Tenant::query()->whereIn('key', $this->schools)->orderBy('key')->get();

            if ($tenants->isEmpty()) {
                throw new FeatureChangeRefused('No schools selected.');
            }

            $service = app(ActivationService::class);
            $this->results = match ($this->action) {
                'activate' => $service->activateMany($this->actor(), $tenants, $this->featureKey, $this->reason, $this->moment($this->at)),
                'read_only' => $service->deactivateMany($this->actor(), $tenants, $this->featureKey, FeatureState::ReadOnly, $this->reason),
                'inactive' => $service->deactivateMany($this->actor(), $tenants, $this->featureKey, FeatureState::Inactive, $this->reason),
                default => throw new FeatureChangeRefused('Choose an action.'),
            };
        }, 'Done. See the result for each school below.');
    }

    public function render(CatalogRepository $catalog): View
    {
        return view('features::livewire.bulk', [
            'features' => array_filter($catalog->features(), fn ($f) => $f->activation_class === ActivationClass::Central),
            'tenants' => Tenant::query()->orderBy('key')->limit(500)->get(),
            'plans' => Plan::query()->orderBy('key')->get(),
        ]);
    }
}
