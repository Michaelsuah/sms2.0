<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\ChangeRequestStatus;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Requests\ChangeRequestService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Activation history across schools (§8.7.2) and the schools' open change requests (§8.4.1). */
#[Title('Feature history and requests')]
final class FeatureHistory extends PlatformScreen
{
    public string $featureKey = '';

    public string $schoolKey = '';

    /** @var array<string, string> request ID => decision note */
    public array $notes = [];

    public function decide(string $id, bool $approve): void
    {
        $request = FeatureChangeRequest::query()->findOrFail($id);
        $this->attempt(fn () => app(ChangeRequestService::class)->decide($this->actor(), $request, $approve, (string) ($this->notes[$id] ?? '')),
            $approve ? 'Request approved. Now activate or deactivate the feature for the school.' : 'Request declined.', 'request');
    }

    public function render(CatalogRepository $catalog): View
    {
        $tenantKeys = Tenant::query()->pluck('key', 'id')->all();
        $tenantId = $this->schoolKey === '' ? null : array_search($this->schoolKey, $tenantKeys, true);

        $history = TenantFeatureStateChange::query()
            ->when($this->featureKey !== '', fn ($q) => $q->where('feature_key', $this->featureKey))
            ->when($this->schoolKey !== '', fn ($q) => $q->where('tenant_id', $tenantId === false ? '-' : $tenantId))
            ->orderByDesc('occurred_at')->limit(100)->get();

        return view('features::livewire.history', [
            'history' => $history,
            'requests' => FeatureChangeRequest::query()->where('status', ChangeRequestStatus::Open->value)->orderBy('created_at')->get(),
            'tenantKeys' => $tenantKeys,
            'catalog' => $catalog->features(),
        ]);
    }
}
