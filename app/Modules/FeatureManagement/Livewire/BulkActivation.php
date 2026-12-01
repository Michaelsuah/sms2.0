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
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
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

    /** @var array<string, string> school key => preview ID (set by the server only) */
    #[Locked]
    public array $previews = [];

    #[Locked]
    public ?string $previewFor = null;

    /** Deactivation step 1: one impact preview per school (§8.7.4, architecture review C-3). */
    public function preview(): void
    {
        $this->results = [];
        $this->attempt(function () {
            $target = $this->target() ?? throw new FeatureChangeRefused('Previews are for Read-only or Inactive.');
            $this->previews = app(ActivationService::class)->requestPreviews($this->actor(), $this->tenants(), $this->featureKey, $target);
            $this->previewFor = $this->featureKey.'|'.$target->value;
        }, 'Impact previews requested. They appear below when ready.');
    }

    public function run(): void
    {
        $this->results = [];
        $this->attempt(function () {
            $tenants = $this->tenants();
            $service = app(ActivationService::class);
            $target = $this->target();

            if ($target === null) {
                $this->results = $service->activateMany($this->actor(), $tenants, $this->featureKey, $this->reason, $this->moment($this->at));

                return;
            }
            if ($this->previewFor !== $this->featureKey.'|'.$target->value) {
                throw new FeatureChangeRefused('Preview the impact for these schools first.');
            }
            $this->results = $service->deactivateMany($this->actor(), $tenants, $this->featureKey, $target, $this->reason, $this->previews);
            $this->previews = [];
            $this->previewFor = null;
        }, 'Done. See the result for each school below.');
    }

    private function target(): ?FeatureState
    {
        return match ($this->action) {
            'activate' => null,
            'read_only' => FeatureState::ReadOnly,
            'inactive' => FeatureState::Inactive,
            default => throw new FeatureChangeRefused('Choose an action.'),
        };
    }

    /** @return Collection<int, Tenant> */
    private function tenants(): Collection
    {
        $tenants = $this->mode === 'plan'
            ? Tenant::query()->where('plan_ref', $this->planKey === '' ? '-' : $this->planKey)->orderBy('key')->get()
            : Tenant::query()->whereIn('key', $this->schools)->orderBy('key')->get();

        return $tenants->isEmpty() ? throw new FeatureChangeRefused('No schools selected.') : $tenants;
    }

    public function render(CatalogRepository $catalog): View
    {
        $service = app(ActivationService::class);
        $impact = [];
        foreach ($this->previews as $schoolKey => $previewId) {
            $tenant = Tenant::findByKey($schoolKey);
            $impact[$schoolKey] = $tenant === null ? null : $service->preview($tenant, $previewId);
        }

        return view('features::livewire.bulk', [
            'impact' => $impact,
            'features' => array_filter($catalog->features(), fn ($f) => $f->activation_class === ActivationClass::Central),
            'tenants' => Tenant::query()->orderBy('key')->limit(500)->get(),
            'plans' => Plan::query()->orderBy('key')->get(),
        ]);
    }
}
