<?php

declare(strict_types=1);

namespace App\Modules\Staff\Livewire;

use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\EmploymentType;
use App\Modules\Staff\Models\StaffMember;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * One staff record (§10.10; HR-01): profile, contacts, emergency contact, employment, positions, account link,
 * photo, teaching assignments (read-only here; made on the class screens) and leaving. staff.view reads; every read of
 * a record is audited as a sensitive read (HR data, §18.2). staff.manage writes.
 */
#[Layout('platform-admin::layout')]
#[Title('Staff record')]
final class StaffMemberPage extends Component
{
    use RecordsPage;
    use WithFileUploads;

    #[Locked]
    public string $staffId = '';

    public bool $editing = false;

    /** @var array<string, string> */
    public array $form = [];

    public string $position_title = '';

    public string $position_department = '';

    public string $position_from = '';

    public string $user_id = '';

    public string $link_reason = '';

    public string $end_date = '';

    public string $leave_reason = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    protected function pagePermission(): string
    {
        return Authority::STAFF_VIEW;
    }

    public function mount(string $staff, AuditLogger $audit): void
    {
        $record = StaffMember::query()->findOrFail($staff);
        $this->staffId = $record->id;
        $this->user_id = (string) $record->user_id;
        $this->position_from = now('UTC')->toDateString();
        $this->end_date = now('UTC')->toDateString();
        $audit->recordRead('staff.record_viewed', $record, domain: AuditDomain::School);
    }

    public function edit(): void
    {
        $this->requireWritable();
        $s = $this->staff();
        $this->form = [];
        foreach (StaffRecords::FIELDS as $field) {
            $value = $s->getAttribute($field);
            $this->form[$field] = $value instanceof \BackedEnum ? (string) $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value);
        }
        $this->editing = true;
    }

    public function save(StaffRecords $records): void
    {
        if ($this->attempt(fn () => $records->update($this->user(), $this->staff(), $this->form), 'The record is saved.', 'form.')) {
            $this->editing = false;
        }
    }

    public function changePosition(StaffRecords $records): void
    {
        if ($this->attempt(fn () => $records->changePosition($this->user(), $this->staff(), $this->position_title, $this->position_department ?: null, $this->position_from), 'The position is recorded.')) {
            $this->reset(['position_title', 'position_department']);
        }
    }

    public function linkAccount(StaffRecords $records): void
    {
        if ($this->attempt(fn () => $records->linkAccount($this->user(), $this->staff(), $this->user_id ?: null, $this->link_reason), 'The sign-in account link is saved.')) {
            $this->link_reason = '';
        }
    }

    public function recordLeaving(StaffRecords $records): void
    {
        $this->attempt(fn () => $records->recordLeaving($this->user(), $this->staff(), $this->end_date, $this->leave_reason), 'The leaving is recorded. The record is kept read-only.');
    }

    public function savePhoto(StaffRecords $records): void
    {
        if (! $this->photo instanceof TemporaryUploadedFile) {
            $this->addError('photo', 'Choose a photo first.');

            return;
        }
        $file = $this->photo;
        if ($this->attempt(fn () => $records->setPhoto($this->user(), $this->staff(), (string) file_get_contents($file->getRealPath()), $file->getClientOriginalExtension()), 'The photo is saved.')) {
            $this->photo = null;
        }
    }

    private function staff(): StaffMember
    {
        return StaffMember::query()->findOrFail($this->staffId);
    }

    public function render(StaffRecords $records, TeachingStaff $teaching): View
    {
        $staff = $this->staff()->load(['positions' => fn ($q) => $q->with('department')->orderByDesc('starts_on'), 'user']);
        $linked = StaffMember::query()->whereNotNull('user_id')->whereKeyNot($staff->id)->pluck('user_id')->all();

        return view('school-records::staff.show', [
            'staff' => $staff,
            'canManage' => $this->can(Authority::STAFF_MANAGE) && $this->featureIsWritable() && $staff->isActive(),
            'types' => EmploymentType::options(),
            'departments' => Department::query()->whereNull('retired_at')->orderBy('name')->pluck('name', 'id')->all(),
            'accounts' => SchoolUser::query()->where('user_type', 'staff')->whereNotIn('id', $linked)->orderBy('name')->get()
                ->mapWithKeys(fn (SchoolUser $u) => [$u->id => $u->name.' ('.$u->email.')'])->all(),
            'isTeaching' => $teaching->isTeaching($staff),
            'subjects' => ClassSubjectAssignment::query()->where('staff_id', $staff->id)->with(['section', 'subject'])->orderByDesc('effective_from')->get(),
            'sponsorships' => ClassSponsorAssignment::query()->where('staff_id', $staff->id)->with('section')->orderByDesc('effective_from')->get(),
            'photoUrl' => $records->photoUrl($this->user(), $staff),
        ]);
    }
}
