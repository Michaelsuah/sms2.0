<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\CodeAllocator;
use App\Modules\Registry\Codes\CodeLimits;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\RegistryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One district: schools currently assigned to it (D-39) and schools registered in it (code prefix), "Register a school"
 * (at most 999), rename (the code never changes) and deactivate (§8.5).
 */
#[Title('District')]
final class DistrictPage extends RegistryScreen
{
    #[Locked]
    public string $districtId = '';

    public string $schoolName = '';

    public string $newName = '';

    public string $reason = '';

    public function mount(string $district): void
    {
        $this->districtId = (District::query()->where('code', $district)->value('id') ?? abort(404));
        $this->newName = (string) $this->district()->name;
    }

    private function district(): District
    {
        return District::query()->with('county')->findOrFail($this->districtId);
    }

    public function addSchool(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->registerSchool($this->actor(), $this->districtId, $this->schoolName), 'School registered. Its code was generated automatically.', 'schoolName')) {
            $this->schoolName = '';
        }
    }

    public function rename(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->rename($this->actor(), $this->district(), $this->newName, $this->reason), 'Name corrected. The code did not change (D-39).', 'newName')) {
            $this->reason = '';
        }
    }

    public function toggleStatus(RegistryService $registry): void
    {
        $district = $this->district();
        $target = $district->isActive() ? RegistryStatus::Inactive : RegistryStatus::Active;
        if ($this->attempt(fn () => $registry->setStatus($this->actor(), $district, $target, $this->reason), $target === RegistryStatus::Active ? 'District reactivated.' : 'District deactivated. It keeps its code.', 'reason')) {
            $this->reason = '';
        }
    }

    public function render(CodeAllocator $codes): View
    {
        $district = $this->district();
        $next = $codes->peek('district', $district->id);
        $current = DB::connection('central')->table('schools as s')->joinSub(CurrentDistrict::asOf(CarbonImmutable::now('UTC')), 'cur', 'cur.school_id', '=', 's.id')
            ->where('cur.district_id', $district->id)->orderBy('s.code')->get(['s.code', 's.name', 's.status']);

        return view('registry::livewire.district', [
            'district' => $district,
            'current' => $current,
            'registered' => $district->registeredSchools()->orderBy('code')->get(['code', 'name', 'status']),
            'issued' => $next - 1,
            'max' => CodeLimits::SCHOOLS_PER_DISTRICT,
            'nearLimit' => $next - 1 >= CodeLimits::warnAt('district'),
        ]);
    }
}
