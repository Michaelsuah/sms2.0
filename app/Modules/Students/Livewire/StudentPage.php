<?php

declare(strict_types=1);

namespace App\Modules\Students\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Guardians\Actions\GuardianInput;
use App\Modules\Guardians\Actions\Guardians;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\StudentGuardian;
use App\Modules\LearnerIdentity\Models\LearnerExternalId;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentLifecycle;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * One student's record (§10.2, §10.2.1, §10.2.2 E–G, §10.2.3; STU-01–STU-03, LID-04): details, IDs, photo, guardians,
 * previous schools, external identifiers, the school's own form fields, the lifecycle, and a request to AfroLandTech to
 * correct the central identity. The student is looked up in the RESOLVED school only (TEN-03); every action is
 * authorized again in its service. A learner who has left is read-only until re-enrolled.
 */
#[Layout('platform-admin::layout')]
#[Title('Student')]
final class StudentPage extends Component
{
    use SchoolStudentPage;
    use WithFileUploads;

    #[Locked]
    public string $studentId;

    /** @var array<string, string> */
    public array $details = [];

    /** @var array<string, mixed> */
    public array $custom = [];

    /** @var array<string, mixed> */
    public array $guardian = ['first_name' => '', 'last_name' => '', 'phone' => '', 'relationship' => '', 'primary' => false];

    public string $unlink_reason = '';

    /** @var array<string, string> */
    public array $previous_school = ['school_name' => '', 'school_code' => '', 'student_id' => '', 'class' => '', 'admitted_on' => '', 'departed_on' => '', 'notes' => ''];

    /** @var array<string, string> */
    public array $external = ['authority' => '', 'number' => '', 'method' => ''];

    public string $status_to = '';

    public string $status_reason = '';

    public string $status_effective_on = '';

    public string $status_academic_year = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public string $id_kind = 'correction';

    /** @var array<string, string> */
    public array $id_after = [];

    public string $id_other = '';

    public string $id_reason = '';

    public string $id_evidence = '';

    protected function pagePermission(): string
    {
        return StudentAuthority::VIEW;
    }

    public function mount(string $student, CustomFields $fields): void
    {
        // Refuse before looking the learner up, so a refused user cannot tell an existing record from a missing one.
        abort_unless($this->authorizeComponent(), 403);
        $record = Student::query()->findOrFail($student);
        // D17-1: outside their assigned classes a teacher cannot tell an existing learner from a missing one.
        abort_unless(app(StudentAuthority::class)->canSee(auth('school')->user(), $record), 404);
        $this->studentId = $record->id;
        $this->fillFrom($record, $fields);
    }

    public function saveDetails(Students $students): void
    {
        if ($this->attempt(fn () => $students->updateDetails($this->user(), $this->student(), $this->details), 'The details are saved.', 'details.') && $students->lastNotice !== null) {
            $this->notice = $students->lastNotice;
        }
    }

    public function saveCustom(Students $students): void
    {
        $this->attempt(fn () => $students->updateCustomFields($this->user(), $this->student(), $this->custom), 'The details are saved.', '');
    }

    public function uploadPhoto(Students $students): void
    {
        if (! $this->photo instanceof TemporaryUploadedFile) {
            $this->addError('photo', 'Choose a photo first.');

            return;
        }
        $file = $this->photo;
        if ($this->attempt(fn () => $students->setPhoto($this->user(), $this->student(), (string) file_get_contents($file->getRealPath()), $file->getClientOriginalExtension()), 'The photo is saved.')) {
            $this->photo = null;
        }
    }

    public function addGuardian(Guardians $guardians): void
    {
        if ($this->attempt(fn () => $guardians->add($this->user(), $this->student(), GuardianInput::fromArray($this->guardian)), 'The guardian is linked.', 'guardian.')) {
            $this->guardian = ['first_name' => '', 'last_name' => '', 'phone' => '', 'relationship' => '', 'primary' => false];
        }
    }

    public function makePrimary(string $guardianId, Guardians $guardians): void
    {
        $guardian = Guardian::query()->findOrFail($guardianId);
        $this->attempt(fn () => $guardians->makePrimary($this->user(), $this->student(), $guardian), $guardian->fullName().' is now the main contact.');
    }

    public function unlinkGuardian(string $guardianId, Guardians $guardians): void
    {
        $guardian = Guardian::query()->findOrFail($guardianId);
        if ($this->attempt(fn () => $guardians->unlink($this->user(), $this->student(), $guardian, $this->unlink_reason), $guardian->fullName().' is no longer linked.')) {
            $this->unlink_reason = '';
        }
    }

    public function addPreviousSchool(Students $students): void
    {
        if ($this->attempt(fn () => $students->addPreviousSchool($this->user(), $this->student(), $this->previous_school), 'The previous school is recorded.', '')) {
            $this->previous_school = array_map(fn () => '', $this->previous_school);
        }
    }

    public function addExternal(Students $students): void
    {
        if ($this->attempt(fn () => $students->addExternalId($this->user(), $this->student(), $this->external['authority'], $this->external['number'], $this->external['method']), 'The identifier is recorded.')) {
            $this->external = ['authority' => '', 'number' => '', 'method' => ''];
        }
    }

    public function changeStatus(StudentLifecycle $lifecycle): void
    {
        $to = StudentStatus::tryFrom($this->status_to);
        if ($to === null) {
            $this->addError('status_to', 'Choose what happened.');

            return;
        }
        if ($this->attempt(fn () => $lifecycle->manual($this->user(), $this->student(), $to, $this->status_reason, $this->status_effective_on ?: null, $this->status_academic_year ?: null),
            'The learner is now '.$to->label().'.', 'status_')) {
            $this->reset(['status_to', 'status_reason', 'status_effective_on', 'status_academic_year']);
        }
    }

    public function requestIdentityChange(Students $students): void
    {
        if ($this->attempt(fn () => $students->requestIdentityChange($this->user(), $this->student(), $this->id_kind, $this->id_after, $this->id_other ?: null, $this->id_reason, $this->id_evidence),
            'Your request is sent to AfroLandTech. Two people there will check it before anything changes.', 'id_')) {
            $this->reset(['id_other', 'id_reason', 'id_evidence']);
        }
    }

    public function render(CustomFields $fields, Students $students): View
    {
        $student = $this->student()->load(['guardians', 'previousSchools', 'identifiers', 'statusHistory']);

        return view('students::show', [
            'student' => $student,
            'photoUrl' => $students->photoUrl($this->user(), $student),
            'fields' => $fields->active('student'),
            'relationships' => StudentGuardian::RELATIONSHIPS,
            'externalMethods' => LearnerExternalId::METHODS,
            'nextStatuses' => collect($student->status->next())->filter(fn (StudentStatus $s) => $s->isManual())->mapWithKeys(fn (StudentStatus $s) => [$s->value => $s->label()])->all(),
            'years' => app(AcademicCalendar::class)->yearOptions(),
            'canEdit' => $this->can(StudentAuthority::EDIT) && $this->featureIsWritable(),
            'canRegister' => $this->can(StudentAuthority::REGISTER),
            'readOnly' => $student->status->hasLeft(),
            // D17-1, D17-6: without school-wide scope the record is limited: no guardians or their contacts, previous
            // schools, other identifiers, custom fields, history, date of birth, age or sex.
            'limited' => $limited = ! app(StudentAuthority::class)->seesAll(auth('school')->user()),
            'age' => $limited ? null : $student->ageOn(CarbonImmutable::now('UTC')),
            'enrolments' => $this->enrolments($student),
        ]);
    }

    /** The learner's enrolments, newest first; year labels through the AcademicCalendar API (§9.11.6). */
    private function enrolments(Student $student): Collection
    {
        $years = app(AcademicCalendar::class)->yearOptions();

        return DB::connection('tenant')->table('enrollments')->join('class_sections', 'class_sections.id', '=', 'enrollments.class_section_id')
            ->where('enrollments.student_id', $student->id)->orderByDesc('enrollments.effective_from')
            ->get(['class_sections.name as class', 'enrollments.academic_year_id', 'enrollments.status', 'enrollments.effective_from', 'enrollments.effective_to'])
            ->map(function (object $row) use ($years) {
                $row->year = $years[(string) $row->academic_year_id] ?? '—';

                return $row;
            });
    }

    private function student(): Student
    {
        $student = Student::query()->findOrFail($this->studentId);
        // Checked on every Livewire request too: access follows the active assignment (§10.3.1).
        abort_unless(app(StudentAuthority::class)->canSee(auth('school')->user(), $student), 404);

        return $student;
    }

    private function fillFrom(Student $student, CustomFields $fields): void
    {
        // D17-1 and D17-6: the limited record a teacher sees has no date of birth, sex or custom fields, so none of them
        // ever reaches the browser (not even as a Livewire property).
        $all = app(StudentAuthority::class)->seesAll(auth('school')->user());
        $this->details = ['first_name' => $student->first_name, 'middle_name' => (string) $student->middle_name, 'last_name' => $student->last_name,
            'preferred_name' => (string) $student->preferred_name, 'date_of_birth' => $all ? $student->date_of_birth->toDateString() : '', 'sex' => $all ? (string) $student->sex : ''];
        $this->custom = $all ? array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : $v, $fields->valuesOf('student', $student->id)) : [];
        $this->id_after = $all ? ['first_name' => $student->first_name, 'middle_name' => (string) $student->middle_name, 'last_name' => $student->last_name,
            'date_of_birth' => $student->date_of_birth->toDateString(), 'sex' => (string) $student->sex] : [];
    }
}
