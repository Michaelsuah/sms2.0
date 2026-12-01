<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Schools and their plan, with the number of active features (§8.7.2). The internal tenant ID is never shown. */
#[Title('School features')]
final class SchoolList extends PlatformScreen
{
    public string $search = '';

    public function render(): View
    {
        $tenants = Tenant::query()->when($this->search !== '', fn ($q) => $q->where('key', 'like', '%'.$this->search.'%'))->orderBy('key')->limit(200)->get();
        $active = TenantFeatureState::query()->where('state', FeatureState::Active->value)->selectRaw('tenant_id, count(*) as n')->groupBy('tenant_id')
            ->pluck('n', 'tenant_id')->all();

        return view('features::livewire.schools', ['tenants' => $tenants, 'active' => $active]);
    }
}
