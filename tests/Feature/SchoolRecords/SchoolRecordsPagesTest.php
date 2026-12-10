<?php

declare(strict_types=1);

use App\Modules\Classes\Livewire\ClassesPage;
use App\Modules\Classes\Livewire\ClassSubjectsPage;
use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\ClassSponsors\Livewire\SponsorsPage;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\Enrollment\Livewire\EnrollmentPage;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Staff\Livewire\StaffMemberPage;
use App\Modules\Staff\Livewire\StaffPage;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Livewire\SubjectsPage;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Timetable\Livewire\TimetablePage;
use App\Modules\Timetable\Models\TimetableEntry;
use App\Modules\Timetable\Models\TimetableSlot;
use App\Support\Audit\TenantAuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// Prompt 17 screens (§10.3, §10.3.1, §10.10, §30.3): driven like a School Administrator would, in the order of the
// setup checklist. The rules themselves are proven in tests/Acceptance/Prompt17; here, that each screen does its job,
// shows plain errors and never lets a role past its permission.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->school = Records::school('p17-ui');
    $this->admin = Records::admin($this->school);
});

test('a School Administrator records staff, departments and the employee number pattern on the Staff pages', function () {
    $teacherAccount = Identities::schoolUser($this->school, [], ['teacher' => null]);

    Identities::in($this->school, function () use ($teacherAccount) {
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(StaffPage::class)->set('department_code', 'SCI')->set('department_name', 'Science')->call('addDepartment')->assertHasNoErrors()
            ->set('pattern', 'EMP-{SEQ}')->call('savePattern')->assertHasErrors('pattern')
            ->set('pattern', 'KCH-{YEAR}-{SEQ:4}')->call('savePattern')->assertHasNoErrors()
            ->call('startCreate')->set('form.first_name', 'Comfort')->set('form.last_name', 'Kollie')->set('form.employment_type', 'full_time')
            ->set('form.start_date', '2026-08-15')->set('form.phone', '0777123456')->set('form.position_title', 'Mathematics teacher')
            ->call('create')->assertHasNoErrors()->assertRedirect();

        $staff = StaffMember::query()->sole();
        expect($staff->employee_number)->toBe('KCH-2026-0001')->and($staff->phone)->toBe('+231777123456');

        Livewire::test(StaffMemberPage::class, ['staff' => $staff->id])->assertSee('KCH-2026-0001')->assertSee('Mathematics teacher')
            ->set('user_id', $teacherAccount->id)->set('link_reason', 'Teacher account for the timetable')->call('linkAccount')->assertHasNoErrors();
        expect($staff->refresh()->user_id)->toBe($teacherAccount->id)
            ->and(TenantAuditEvent::query()->where('action', 'staff.record_viewed')->count())->toBeGreaterThanOrEqual(1);

        // Required fields are explained in plain words.
        Livewire::test(StaffPage::class)->call('startCreate')->call('create')->assertHasErrors(['form.first_name', 'form.last_name']);
    });
});

test('classes, subjects, teachers by class, sponsors, enrolment and the timetable are built on their screens', function () {
    [$teacherUser, $teacher] = Records::teacher($this->school, $this->admin, 'Comfort', 'Kollie');
    $student = Learners::register($this->school, Learners::registrar($this->school));

    Identities::in($this->school, function () use ($teacher, $student) {
        $year = Records::year($this->admin);
        $level = Records::academicLevel($this->admin);
        Livewire::actingAs($this->admin, 'school');

        Livewire::test(ClassesPage::class)->set('academic_level_id', $level->id)->set('level_name', 'Grade 10')->call('addLevel')->assertHasNoErrors();
        $classLevel = ClassLevel::query()->sole();
        Livewire::test(ClassesPage::class)->set('year', $year->id)->set('class_level_id', $classLevel->id)->set('section_name', 'Grade 10A')->set('capacity', '40')
            ->call('addSection')->assertHasNoErrors()->assertSee('Grade 10A');
        $section = ClassSection::query()->sole();

        Livewire::test(SubjectsPage::class)->set('code', 'MATH')->set('name', 'Mathematics')->set('levels', [$level->id])->call('add')->assertHasNoErrors();
        $math = Subject::query()->sole();

        Livewire::test(ClassSubjectsPage::class)->set('year', $year->id)->set('section', $section->id)->call('open', $math->id, 'assign')
            ->set('staff_id', $teacher->id)->set('effective_from', '2026-09-01')->set('reason', 'Timetable 2026/2027')->call('submit')->assertHasNoErrors();
        expect(ClassSubjectAssignment::query()->sole()->staff_id)->toBe($teacher->id);

        Livewire::test(SponsorsPage::class)->set('year', $year->id)->call('open', $section->id, 'primary')
            ->set('staff_id', $teacher->id)->set('effective_from', '2026-09-01')->set('reason', 'Class Sponsor 2026/2027')->call('submit')->assertHasNoErrors()
            ->assertSee('Kollie');
        expect(ClassSponsorAssignment::query()->sole()->type->value)->toBe('primary');

        Livewire::test(EnrollmentPage::class)->set('year', $year->id)->set('section', $section->id)->call('choose', $student->id)
            ->set('effective_from', '2026-09-01')->call('enroll')->assertHasNoErrors();
        expect(Enrollment::query()->sole()->class_section_id)->toBe($section->id);

        Livewire::test(TimetablePage::class)->set('year', $year->id)->set('view', 'class')->set('section', $section->id)
            ->set('day', '1')->set('starts_at', '08:00')->set('ends_at', '08:45')->set('label', 'Period 1')->call('addSlot')->assertHasNoErrors();
        $slot = TimetableSlot::query()->sole();
        Livewire::test(TimetablePage::class)->set('year', $year->id)->set('view', 'class')->set('section', $section->id)
            ->set('slot_id', $slot->id)->set('subject_id', $math->id)->call('place')->assertHasNoErrors()->assertSee('Mathematics');
        expect(TimetableEntry::query()->sole()->staff_id)->toBe($teacher->id);
    });
});

test('a Teacher is refused every management screen on the server; a Registrar gets enrolment only', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $registrar = Learners::registrar($this->school);

    Identities::in($this->school, function () use ($teacher, $registrar) {
        Livewire::actingAs($teacher, 'school');
        foreach ([StaffPage::class, ClassesPage::class, SubjectsPage::class, ClassSubjectsPage::class, SponsorsPage::class, EnrollmentPage::class] as $page) {
            Livewire::test($page)->assertForbidden();
        }
        Livewire::test(TimetablePage::class)->assertOk()->assertDontSee('Time slots');

        Livewire::actingAs($registrar, 'school');
        Livewire::test(EnrollmentPage::class)->assertOk();
        Livewire::test(ClassesPage::class)->assertForbidden();
    });
});
