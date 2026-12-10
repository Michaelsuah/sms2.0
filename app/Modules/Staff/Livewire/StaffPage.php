<?php

declare(strict_types=1);

namespace App\Modules\Staff\Livewire;

use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Staff\Actions\EmployeeNumbers;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\EmploymentType;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffStatus;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Staff list, new staff record, departments and the employee number pattern (§10.10; HR-01). staff.view opens the
 * page; staff.manage writes. HR and administrators only.
 */
#[Layout('platform-admin::layout')]
#[Title('Staff')]
final class StaffPage extends Component
{
    use RecordsPage;
    use WithPagination;

    public string $search = '';

    public string $status = 'active';

    public bool $creating = false;

    /** @var array<string, string> */
    public array $form = [];

    public string $department_code = '';

    public string $department_name = '';

    public string $pattern = '';

    protected function pagePermission(): string
    {
        return Authority::STAFF_VIEW;
    }

    public function mount(SchoolSettings $settings): void
    {
        $this->pattern = $settings->employeeNumberPattern();
        $this->resetForm();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function startCreate(): void
    {
        $this->requireWritable();
        $this->resetForm();
        $this->creating = true;
    }

    public function create(StaffRecords $records): void
    {
        $staff = null;
        $ok = $this->attempt(function () use ($records, &$staff) {
            $staff = $records->create($this->user(), $this->form);
        }, fieldPrefix: 'form.');
        if ($ok && $staff instanceof StaffMember) {
            $this->redirectRoute('school.staff.show', $staff->id, navigate: true);
        }
    }

    public function addDepartment(StaffRecords $records): void
    {
        if ($this->attempt(fn () => $records->addDepartment($this->user(), $this->department_code, $this->department_name), 'The department is added.')) {
            $this->reset(['department_code', 'department_name']);
        }
    }

    public function retireDepartment(string $id, StaffRecords $records): void
    {
        $this->attempt(fn () => $records->retireDepartment($this->user(), Department::query()->findOrFail($id)), 'The department is no longer used.');
    }

    public function savePattern(SchoolSettings $settings, AuditLogger $audit): void
    {
        $this->attempt(function () use ($settings, $audit) {
            app(Authority::class)->require(auth('school')->user(), Authority::STAFF_MANAGE);
            $pattern = trim($this->pattern);
            if (($error = EmployeeNumbers::validate($pattern)) !== null) {
                throw RecordRefused::fields(['pattern' => $error]);
            }
            $before = $settings->employeeNumberPattern();
            $settings->put(SchoolSettings::STAFF, [...$settings->get(SchoolSettings::STAFF), 'employee_number_pattern' => $pattern]);
            $audit->record('staff.number_pattern_changed', null, before: ['pattern' => $before], after: ['pattern' => $pattern], domain: AuditDomain::School);
        }, 'The pattern is saved. It applies to new staff records only; issued numbers never change.');
    }

    private function resetForm(): void
    {
        $this->form = ['first_name' => '', 'middle_name' => '', 'last_name' => '', 'sex' => '', 'date_of_birth' => '', 'phone' => '', 'email' => '',
            'address' => '', 'emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
            'employment_type' => '', 'start_date' => now('UTC')->toDateString(), 'position_title' => '', 'department_id' => ''];
        $this->creating = false;
    }

    public function render(): View
    {
        $term = trim($this->search);
        $staff = StaffMember::query()
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('last_name', 'like', "%{$term}%")->orWhere('first_name', 'like', "%{$term}%")
                ->orWhere('employee_number', 'like', "%{$term}%")))
            ->with('positions.department')->orderBy('last_name')->orderBy('first_name')->paginate(25);

        return view('school-records::staff.list', [
            'staff' => $staff,
            'canManage' => $this->can(Authority::STAFF_MANAGE) && $this->featureIsWritable(),
            'types' => EmploymentType::options(),
            'statuses' => [StaffStatus::Active->value => 'Active', StaffStatus::Left->value => 'Left the school'],
            'departments' => Department::query()->orderBy('name')->get(),
            'patternExample' => EmployeeNumbers::validate($this->pattern) === null ? EmployeeNumbers::example($this->pattern) : null,
        ]);
    }
}
