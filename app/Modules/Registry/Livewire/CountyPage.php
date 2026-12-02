<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\CodeAllocator;
use App\Modules\Registry\Codes\CodeLimits;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\RegistryStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/** One county: its districts, "Add a district" (D-52: at most 99), rename and deactivate (§8.5). */
#[Title('County')]
final class CountyPage extends RegistryScreen
{
    #[Locked]
    public string $countyId = '';

    public string $districtName = '';

    public string $newName = '';

    public string $reason = '';

    public function mount(string $county): void
    {
        $this->countyId = (County::query()->where('code', $county)->value('id') ?? abort(404));
        $this->newName = (string) $this->county()->name;
    }

    private function county(): County
    {
        return County::query()->findOrFail($this->countyId);
    }

    public function addDistrict(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->registerDistrict($this->actor(), $this->countyId, $this->districtName), 'District added. Its code was generated automatically.', 'districtName')) {
            $this->districtName = '';
        }
    }

    public function rename(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->rename($this->actor(), $this->county(), $this->newName, $this->reason), 'Name corrected. The code did not change.', 'newName')) {
            $this->reason = '';
        }
    }

    public function toggleStatus(RegistryService $registry): void
    {
        $county = $this->county();
        $target = $county->isActive() ? RegistryStatus::Inactive : RegistryStatus::Active;
        if ($this->attempt(fn () => $registry->setStatus($this->actor(), $county, $target, $this->reason), $target === RegistryStatus::Active ? 'County reactivated.' : 'County deactivated. It keeps its code.', 'reason')) {
            $this->reason = '';
        }
    }

    public function render(CodeAllocator $codes): View
    {
        $county = $this->county();
        $next = $codes->peek('county', $county->id);

        return view('registry::livewire.county', [
            'county' => $county,
            'districts' => $county->districts()->withCount('registeredSchools')->orderBy('code')->get(),
            'issued' => $next - 1,
            'max' => CodeLimits::DISTRICTS_PER_COUNTY,
            'nearLimit' => $next - 1 >= CodeLimits::warnAt('county'),
        ]);
    }
}
