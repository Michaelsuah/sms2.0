<?php

declare(strict_types=1);

use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Livewire\ClassesPage;
use App\Modules\Classes\Livewire\ClassSubjectsPage;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Livewire\SponsoredClassWidget;
use App\Modules\ClassSponsors\Livewire\SponsorsPage;
use App\Modules\ClassSponsors\Livewire\UnsponsoredClassesWidget;
use App\Modules\ClassSponsors\Models\AssistantSponsorGrant;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Enrollment\Livewire\EnrollmentPage;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Livewire\StaffMemberPage;
use App\Modules\Staff\Livewire\StaffPage;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Subjects\Livewire\SubjectsPage;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Timetable\Actions\Timetable;
use App\Modules\Timetable\Livewire\MyLessonsTodayWidget;
use App\Modules\Timetable\Livewire\TimetablePage;
use App\Modules\Timetable\Models\TimetableEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// Prompt 17 §11 (TEN-03, TEN-05; HR-01, CLS-01–CLS-03, STU-05): school A vs school B for every new route and Livewire
// action. Staff, classes, subjects, assignments, enrolments and the timetable live only in the school's own database;
// an id of school A is "not found" while school B is resolved, on every page, action and URL; a teacher or sponsor of A
// has no scope in B.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->a = Records::school('p17-iso-a');
    $this->b = Records::school('p17-iso-b');
    $this->adminA = Records::admin($this->a);
    $this->adminB = Records::admin($this->b);
    [$this->teacherUserA, $this->teacherA] = Records::teacher($this->a, $this->adminA, 'Comfort', 'Kollie');
    [$this->assistantUserA, $this->assistantA] = Records::teacher($this->a, $this->adminA, 'Joseph', 'Toe');
    $this->studentA = Learners::register($this->a, Learners::registrar($this->a));
    Identities::in($this->a, function () {
        $this->sectionA = Records::section($this->adminA, 'Grade 10A', 'Grade 10');
        $this->subjectA = Records::subject($this->adminA, 'MATH', 'Mathematics');
        $this->levelA = $this->sectionA->level;
        $this->assignmentA = app(ClassSubjects::class)->assign($this->adminA, $this->sectionA, $this->subjectA, $this->teacherA, '2026-09-01', 'Timetable');
        app(Sponsors::class)->assign($this->adminA, $this->sectionA, $this->teacherA, SponsorType::Primary, '2026-09-01', 'Sponsor');
        $this->assistA = app(Sponsors::class)->assign($this->adminA, $this->sectionA, $this->assistantA, SponsorType::Assistant, '2026-09-01', 'Assistant');
        $this->enrolmentA = app(Enrollments::class)->enroll($this->adminA, $this->studentA, $this->sectionA, '2026-09-01');
        $this->slotA = app(Timetable::class)->addSlot($this->adminA, $this->sectionA->academic_year_id, 1, '08:00', '08:45', 'Period 1', false);
        $this->lessonA = app(Timetable::class)->place($this->adminA, $this->slotA, $this->sectionA, $this->subjectA, $this->teacherA, null);
        $this->departmentA = app(StaffRecords::class)->addDepartment($this->adminA, 'SCI', 'Science');
    });
    // B has its own year, so a page of B has something to show.
    Identities::in($this->b, fn () => Records::section($this->adminB, 'Grade 9B', 'Grade 9'));
});

/** Counts of A's records, to prove that nothing done in B changed them. */
function p17isoCounts(object $t): array
{
    return Identities::in($t->a, fn () => [
        StaffMember::query()->count(), ClassSection::query()->count(), ClassSponsorAssignment::query()->whereNull('effective_to')->count(),
        Enrollment::query()->whereNull('effective_to')->count(), TimetableEntry::query()->count(),
        AssistantSponsorGrant::query()->count(),
    ]);
}

test('isolation: the Prompt 17 tables live only in school databases', function () {
    foreach (['staff', 'staff_positions', 'departments', 'employee_number_counters', 'class_levels', 'class_sections', 'subjects', 'subject_academic_levels',
        'class_subject_assignments', 'class_sponsor_assignments', 'assistant_sponsor_grants', 'enrollments', 'timetable_slots', 'timetable_entries', 'rooms'] as $table) {
        expect(Schema::connection('central')->hasTable($table))->toBeFalse($table);
    }
});

test('isolation: school B sees none of A\'s staff, classes, subjects, assignments, enrolments or lessons', function () {
    Identities::in($this->b, function () {
        expect(StaffMember::query()->find($this->teacherA->id))->toBeNull()
            ->and(ClassSection::query()->find($this->sectionA->id))->toBeNull()
            ->and(Subject::query()->find($this->subjectA->id))->toBeNull()
            ->and(ClassSponsorAssignment::query()->count())->toBe(0)
            ->and(Enrollment::query()->count())->toBe(0)
            ->and(TimetableEntry::query()->count())->toBe(0);

        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(StaffPage::class)->assertDontSee('Kollie')->assertDontSee($this->teacherA->id);
        Livewire::test(ClassesPage::class)->assertDontSee($this->sectionA->id)->assertDontSee($this->levelA->id);
        Livewire::test(SubjectsPage::class)->assertDontSee($this->subjectA->id);
        Livewire::test(SponsorsPage::class)->assertDontSee('Kollie');
        Livewire::test(EnrollmentPage::class)->assertDontSee($this->sectionA->id)->assertDontSee($this->studentA->student_id);
        Livewire::test(TimetablePage::class)->assertDontSee($this->sectionA->id)->assertDontSee('Mathematics');
    });
});

test('isolation: every page and action of B given an id of A answers "not found" and changes nothing in A', function () {
    $before = p17isoCounts($this);

    Identities::in($this->b, function () {
        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(StaffMemberPage::class, ['staff' => $this->teacherA->id])->assertStatus(404);

        Livewire::test(StaffPage::class)->call('retireDepartment', $this->departmentA->id)->assertHasErrors('form');
        Livewire::test(ClassesPage::class)->call('retireLevel', $this->levelA->id, true)->assertHasErrors('form');
        Livewire::test(ClassesPage::class)->call('removeSection', $this->sectionA->id)->assertHasErrors('form');
        Livewire::test(ClassesPage::class)->call('editSection', $this->sectionA->id)->assertStatus(404);
        Livewire::test(SubjectsPage::class)->call('retire', $this->subjectA->id, true)->assertHasErrors('form');
        Livewire::test(ClassSubjectsPage::class)->set('section', $this->sectionA->id)->call('open', $this->subjectA->id, 'assign')
            ->set('staff_id', $this->assistantA->id)->set('reason', 'Cross-school attempt')->call('submit')->assertHasErrors('form');
        Livewire::test(SponsorsPage::class)->call('open', $this->sectionA->id, 'primary')
            ->set('staff_id', $this->assistantA->id)->set('reason', 'Cross-school attempt')->call('submit')->assertHasErrors('form');
        Livewire::test(SponsorsPage::class)->call('toggleGrant', $this->assistA->id, ReportType::Periodic->value, 'view')->assertStatus(404);
        Livewire::test(EnrollmentPage::class)->call('choose', $this->studentA->id)->assertStatus(404);
        Livewire::test(EnrollmentPage::class)->set('section', $this->sectionA->id)->set('student_id', $this->studentA->id)->set('effective_from', '2026-09-01')
            ->call('enroll')->assertHasErrors('form');
        Livewire::test(TimetablePage::class)->call('removeSlot', $this->slotA->id)->assertHasErrors('form');
        Livewire::test(TimetablePage::class)->call('removeLesson', $this->lessonA->id)->assertHasErrors('form');
        Livewire::test(TimetablePage::class)->call('moveLessons', $this->assignmentA->id)->assertHasErrors('form');
        Livewire::test(TimetablePage::class)->set('view', 'class')->set('section', $this->sectionA->id)->assertDontSee('Mathematics');
    });

    expect(p17isoCounts($this))->toBe($before);

    Identities::fullySignedIn($this->adminB, $this->b);
    $this->get(route('school.staff.show', $this->teacherA->id))->assertNotFound();
});

test('isolation: a teacher, sponsor or assistant of A has no scope in B, and sees no learner of A there', function () {
    $sameUserInB = $this->teacherUserA;

    expect(Identities::in($this->a, fn () => app(StudentAuthority::class)->canSee($this->teacherUserA, $this->studentA)))->toBeTrue()
        ->and(Identities::in($this->b, fn () => app(ScopeEvaluator::class)->activeAssignments($sameUserInB)))->toBe([])
        ->and(Identities::in($this->b, fn () => app(ScopeEvaluator::class)->activeAssignments($this->assistantUserA)))->toBe([]);
});

/** Refused either way a page answers a foreign id: "not found" (404) or a plain form error. */
function p17isoRefused(Testable $component): void
{
    if ($component->errors()->has('form')) {
        return;
    }
    $component->assertStatus(404);
}

test('isolation (S17-7): forms and modes of B given ids of A — including with B\'s own staff — refuse and change nothing in A or B', function () {
    [$teacherUserB, $teacherB] = Records::teacher($this->b, $this->adminB, 'Musu', 'Kamara');
    $before = p17isoCounts($this);
    $countsB = fn () => Identities::in($this->b, fn () => [StaffMember::query()->count(), ClassSection::query()->count(), Subject::query()->count(),
        ClassSponsorAssignment::query()->count(), Enrollment::query()->count(), TimetableEntry::query()->count(), DB::connection('tenant')->table('class_levels')->count(),
        DB::connection('tenant')->table('timetable_slots')->count()]);
    $beforeB = $countsB();

    Identities::in($this->b, function () use ($teacherB) {
        Livewire::actingAs($this->adminB, 'school');
        // Staff: A's department, A's account on B's own staff record.
        p17isoRefused(Livewire::test(StaffPage::class)->call('startCreate')->set('form.first_name', 'Kebeh')->set('form.last_name', 'Flomo')
            ->set('form.employment_type', 'full_time')->set('form.department_id', $this->departmentA->id)->call('create'));
        p17isoRefused(Livewire::test(StaffMemberPage::class, ['staff' => $teacherB->id])->set('user_id', $this->teacherUserA->id)
            ->set('link_reason', 'Cross-school attempt')->call('linkAccount'));
        // Classes and subjects: A's academic level, A's class level.
        p17isoRefused(Livewire::test(ClassesPage::class)->set('academic_level_id', $this->levelA->academic_level_id)->set('level_name', 'Grade 11')->call('addLevel'));
        p17isoRefused(Livewire::test(ClassesPage::class)->set('class_level_id', $this->levelA->id)->set('section_name', 'Grade 10Z')->call('addSection'));
        p17isoRefused(Livewire::test(ClassesPage::class)->call('editLevel', $this->levelA->id));
        p17isoRefused(Livewire::test(SubjectsPage::class)->set('code', 'BIO')->set('name', 'Biology')->set('levels', [$this->levelA->academic_level_id])->call('add'));
        // Assignments and sponsors in their change and end modes, with B's own teacher and A's class.
        p17isoRefused(Livewire::test(ClassSubjectsPage::class)->set('section', $this->sectionA->id)->call('open', $this->subjectA->id, 'change')
            ->set('staff_id', $teacherB->id)->set('reason', 'Cross-school attempt')->call('submit'));
        p17isoRefused(Livewire::test(SponsorsPage::class)->call('open', $this->sectionA->id, 'primary')
            ->set('staff_id', $teacherB->id)->set('reason', 'Cross-school attempt')->call('submit'));
        p17isoRefused(Livewire::test(SponsorsPage::class)->call('open', $this->sectionA->id, 'end:'.$this->assistA->id)
            ->set('reason', 'Cross-school attempt')->call('submit'));
        // Enrolment: move and end A's enrolment.
        p17isoRefused(Livewire::test(EnrollmentPage::class)->call('open', 'move:'.$this->enrolmentA->id)->set('to_section', $this->sectionA->id)
            ->set('reason', 'Cross-school attempt')->call('submit'));
        p17isoRefused(Livewire::test(EnrollmentPage::class)->call('open', 'end:'.$this->enrolmentA->id)->set('end_status', 'withdrawn')
            ->set('reason', 'Cross-school attempt')->call('submit'));
        // Timetable: A's year for slots, A's slot for a lesson.
        p17isoRefused(Livewire::test(TimetablePage::class)->set('year', $this->sectionA->academic_year_id)->set('day', '2')->set('starts_at', '10:00')
            ->set('ends_at', '10:45')->set('label', 'Cross')->call('addSlot'));
        p17isoRefused(Livewire::test(TimetablePage::class)->set('year', $this->sectionA->academic_year_id)->call('copyMonday'));
        p17isoRefused(Livewire::test(TimetablePage::class)->set('section', $this->sectionA->id)->set('subject_id', $this->subjectA->id)
            ->set('slot_id', $this->slotA->id)->call('place'));
    });

    expect(p17isoCounts($this))->toBe($before)->and($countsB())->toBe($beforeB);
});

test('isolation (S17-7): the sponsor and lesson widgets of B show nothing of A', function () {
    Identities::in($this->b, function () {
        Livewire::actingAs($this->adminB, 'school');
        Livewire::withoutLazyLoading()->test(UnsponsoredClassesWidget::class)->assertDontSee('Grade 10A')->assertDontSee($this->sectionA->id);
        Livewire::actingAs($this->teacherUserA, 'school');
        Livewire::withoutLazyLoading()->test(SponsoredClassWidget::class)->assertDontSee('Grade 10A');
        Livewire::withoutLazyLoading()->test(MyLessonsTodayWidget::class)->assertDontSee('Mathematics');
    });
});
