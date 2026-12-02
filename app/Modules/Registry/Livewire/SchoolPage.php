<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\RegistryStatus;
use App\Modules\Registry\Models\School;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One school: permanent code, registration district, current district and its full dated history (D-39), "Change
 * the administrative district" (redistricting), rename and deactivate. The Student ID prefix is shown for reference.
 */
#[Title('School')]
final class SchoolPage extends RegistryScreen
{
    #[Locked]
    public string $schoolId = '';

    public string $newName = '';

    public string $reason = '';

    public string $toDistrict = '';

    public string $effectiveFrom = '';

    public string $moveReason = '';

    public string $supportingReference = '';

    public function mount(string $schoolCode): void
    {
        $this->schoolId = (School::query()->where('code', $schoolCode)->value('id') ?? abort(404));
        $this->newName = (string) $this->school()->name;
    }

    private function school(): School
    {
        return School::query()->with('registrationDistrict.county')->findOrFail($this->schoolId);
    }

    public function rename(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->rename($this->actor(), $this->school(), $this->newName, $this->reason), 'Name corrected. The code did not change.', 'newName')) {
            $this->reason = '';
        }
    }

    public function toggleStatus(RegistryService $registry): void
    {
        $school = $this->school();
        $target = $school->isActive() ? RegistryStatus::Inactive : RegistryStatus::Active;
        if ($this->attempt(fn () => $registry->setStatus($this->actor(), $school, $target, $this->reason), $target === RegistryStatus::Active ? 'School reactivated.' : 'School deactivated. It keeps its code.', 'reason')) {
            $this->reason = '';
        }
    }

    public function reassign(RegistryService $registry): void
    {
        $districtId = District::query()->where('code', $this->toDistrict)->value('id');
        if ($this->attempt(fn () => $registry->reassign($this->actor(), $this->school(), (string) $districtId, $this->day($this->effectiveFrom), $this->moveReason, $this->supportingReference),
            'District changed from the date given. The school code and issued Student IDs did not change (D-39).', 'toDistrict')) {
            $this->reset('toDistrict', 'effectiveFrom', 'moveReason', 'supportingReference');
        }
    }

    public function render(CurrentDistrict $current): View
    {
        $school = $this->school();

        return view('registry::livewire.school', [
            'school' => $school,
            'current' => $current->currentDistrictOn($school),
            'history' => $school->districtAssignments()->with('district.county')->get(),
            'prefix' => StudentIdPrefix::fromSchoolCode($school->code),
            'districts' => District::query()->where('status', 'active')->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($d) => [$d->code => $d->code.' '.$d->name])->all(),
        ]);
    }
}
