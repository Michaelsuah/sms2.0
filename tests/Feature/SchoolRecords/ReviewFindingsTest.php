<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicLevels;
use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\Authorization\Access\LastAdministrator;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Actions\ClassRecords;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Livewire\SponsoredClassWidget;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Enrollment\Livewire\EnrollmentPage;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Enrollment\Models\EnrollmentStatus;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Models\Role;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Livewire\StaffMemberPage;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentLifecycle;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Timetable\Actions\Timetable;
use App\Support\Audit\TenantAuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// Prompt 17 independent reviews: the fixes for the security review (S17-1 to S17-9) and the code review (C17-1 to
// C17-14), with the AfroLandTech answers D17-5 (no scope after a year closes), D17-6 (no date of birth or sex in the
// limited record) and D17-7 (no account change while a teacher still holds assignments).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->school = Records::school('p17-review');
    $this->admin = Records::admin($this->school);
    [$this->teacherUser, $this->teacher] = Records::teacher($this->school, $this->admin, 'Comfort', 'Kollie');
    $this->registrar = Learners::registrar($this->school);
    $this->learner = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2011-03-14']));
    Identities::in($this->school, function () {
        $this->g10a = Records::section($this->admin, 'Grade 10A', 'Grade 10');
        $this->g10b = Records::section($this->admin, 'Grade 10B', 'Grade 10');
        $this->math = Records::subject($this->admin);
        $this->assignment = app(ClassSubjects::class)->assign($this->admin, $this->g10a, $this->math, $this->teacher, '2026-09-01', 'Mathematics 10A');
        $this->enrolment = app(Enrollments::class)->enroll($this->admin, $this->learner, $this->g10a, '2026-09-01');
    });
});

test('S17-1, C17-1, D17-7: an HR Officer cannot move a teacher\'s class access to another account', function () {
    $hr = Identities::schoolUser($this->school, [], ['hr_officer' => null]);
    $other = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::in($this->school, function () use ($hr, $other) {
        $records = app(StaffRecords::class);
        expect(fn () => $records->linkAccount($hr, $this->teacher, $other->id, 'Wrong account linked'))->toThrow(RecordRefused::class, 'still teaches')
            ->and(fn () => $records->linkAccount($hr, $this->teacher, null, 'Unlink'))->toThrow(RecordRefused::class, 'still teaches')
            ->and($this->teacher->refresh()->user_id)->toBe($this->teacherUser->id)
            ->and(app(ScopeEvaluator::class)->activeAssignments($other))->toBe([]);

        // A record without assignments may be linked, but only to an active account.
        $clerk = $records->create($this->admin, ['first_name' => 'Kebeh', 'last_name' => 'Flomo', 'employment_type' => 'part_time', 'start_date' => '2026-09-01']);
        $other->forceFill(['status' => 'suspended'])->save();
        expect(fn () => $records->linkAccount($hr, $clerk, $other->id, 'Clerk account'))->toThrow(RecordRefused::class);
        $other->forceFill(['status' => 'active'])->save();
        $records->linkAccount($hr, $clerk, $other->id, 'Clerk account');
        expect($clerk->refresh()->user_id)->toBe($other->id);
    });
});

test('S17-2, D17-5: once the academic year is closed its assignments give no access', function () {
    Identities::in($this->school, function () {
        $authority = app(StudentAuthority::class);
        expect($authority->canSee($this->teacherUser, $this->learner))->toBeTrue();

        AcademicYear::query()->whereKey($this->g10a->academic_year_id)->update(['status' => AcademicYearStatus::Closed->value]);
        ScopeEvaluator::forgetResolved();
        expect(app(ScopeEvaluator::class)->activeAssignments($this->teacherUser))->toBe([])
            ->and($authority->canSee($this->teacherUser, $this->learner))->toBeFalse();
    });
});

test('C17-2: withdrawing a learner ends the enrolment; teachers no longer see them and the place is free', function () {
    Identities::in($this->school, function () {
        app(StudentLifecycle::class)->manual($this->registrar, $this->learner, StudentStatus::Withdrawn, 'Family moved to Gbarnga', '2026-12-01');

        $row = Enrollment::query()->findOrFail($this->enrolment->id);
        expect($row->status)->toBe(EnrollmentStatus::Withdrawn)->and($row->effective_to->toDateString())->toBe('2026-12-01')
            ->and(app(StudentAuthority::class)->canSee($this->teacherUser, $this->learner))->toBeFalse()
            ->and(Enrollments::openCount($this->g10a))->toBe(0)
            ->and(TenantAuditEvent::query()->where('action', 'enrollment.ended_with_student')->count())->toBe(1);
    });
});

test('C17-3: the student page cannot set Enrolled by hand', function () {
    Identities::in($this->school, function () {
        $new = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Satta', 'last_name' => 'Kamara', 'date_of_birth' => '2013-07-02']));
        expect(fn () => app(StudentLifecycle::class)->manual($this->registrar, $new, StudentStatus::Enrolled, 'Placed', null, $this->g10a->academic_year_id))
            ->toThrow(StudentRefused::class, 'its own workflow');
    });
});

test('C17-4: a learner cannot have two enrolments running on the same day', function () {
    Identities::in($this->school, function () {
        $enrollments = app(Enrollments::class);
        $enrollments->end($this->admin, $this->enrolment, EnrollmentStatus::Withdrawn, '2027-03-31', 'Leaving at the end of the term');
        expect(fn () => $enrollments->enroll($this->admin, $this->learner, $this->g10b, '2026-12-10'))->toThrow(RecordRefused::class, 'already enrolled')
            ->and(Enrollment::query()->where('student_id', $this->learner->id)->count())->toBe(1);
    });
});

test('C17-8, S17-9: no grant reaches an Assistant Sponsor whose assignment has just ended', function () {
    [, $assistant] = Records::teacher($this->school, $this->admin, 'Joseph', 'Toe');
    Identities::in($this->school, function () use ($assistant) {
        $sponsors = app(Sponsors::class);
        $assist = $sponsors->assign($this->admin, $this->g10a, $assistant, SponsorType::Assistant, '2026-09-01', 'Assistant 10A');
        $stale = clone $assist;
        $sponsors->end($this->admin, $assist, '2026-12-09', 'Moved to Grade 12');
        expect(fn () => $sponsors->grant($this->admin, $stale, ReportType::Periodic, 'view', 'Periodic reports'))->toThrow(RecordRefused::class, 'active Assistant Sponsor');
    });
});

test('C17-9, S17-3: a closed year\'s assignments, enrolments and lessons are history', function () {
    Identities::in($this->school, function () {
        AcademicYear::query()->whereKey($this->g10a->academic_year_id)->update(['status' => AcademicYearStatus::Closed->value]);
        $assignment = $this->assignment->fresh();
        $enrolment = $this->enrolment->fresh();
        expect(fn () => app(ClassSubjects::class)->end($this->admin, $assignment, '2026-12-09', 'After the close'))->toThrow(RecordRefused::class, 'closed')
            ->and(fn () => app(Enrollments::class)->end($this->admin, $enrolment, EnrollmentStatus::Completed, '2026-12-09', 'After the close'))->toThrow(RecordRefused::class, 'closed')
            ->and($assignment->fresh()->effective_to)->toBeNull();
    });
});

test('C17-10: a teacher change dated tomorrow leaves today\'s lessons with today\'s teacher', function () {
    [, $next] = Records::teacher($this->school, $this->admin, 'Joseph', 'Toe');
    Identities::in($this->school, function () use ($next) {
        $timetable = app(Timetable::class);
        $slot = $timetable->addSlot($this->admin, $this->g10a->academic_year_id, 1, '08:00', '08:45', 'Period 1', false);
        $timetable->place($this->admin, $slot, $this->g10a, $this->math, $this->teacher, null);
        $new = app(ClassSubjects::class)->changeTeacher($this->admin, $this->assignment, $next, '2026-12-10', 'New mathematics teacher');

        expect($timetable->lessonsNeedingAttention($this->g10a->academic_year_id))->toHaveCount(0)
            ->and(fn () => $timetable->moveLessons($this->admin, $new))->toThrow(RecordRefused::class, 'starts on 2026-12-10');

        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'UTC'));
        expect($timetable->lessonsNeedingAttention($this->g10a->academic_year_id))->toHaveCount(1)
            ->and($timetable->moveLessons($this->admin, $new->fresh()))->toBe(1);
    });
});

test('S17-4, C17-13: a person without the page permission is refused before the staff record is read or audited', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->teacherUser, 'school');
        Livewire::test(StaffMemberPage::class, ['staff' => $this->teacher->id])->assertForbidden();
        expect(TenantAuditEvent::query()->where('action', 'staff.record_viewed')->count())->toBe(0);
    });
});

test('S17-5: the last activated administrator cannot be reset when no activation link can reach them', function () {
    $school = Academic::school('p17-review-mfa');
    $only = Academic::admin($school);
    $deputy = Identities::schoolUser($school, [], ['deputy_records_officer' => 100]);
    Identities::in($school, function () use ($only, $deputy) {
        // No email and no phone: after the reset nobody could set two-step login up again, so the school would be
        // locked out of its roles and accounts. Refused, and nothing changes.
        $only->forceFill(['email' => null, 'phone' => null])->save();
        expect(fn () => app(IdentityAdministration::class)->resetSecondFactor($deputy, $only, 'Lost the phone with the app'))->toThrow(LastAdministrator::class)
            ->and($only->fresh()->activation_required)->toBeFalse()
            ->and(TenantAuditEvent::query()->where('action', 'identity.mfa.reset')->count())->toBe(0);

        // With an email the link reaches them: the ordinary D-61 recovery (Prompt 06 AC2) goes ahead.
        $only->forceFill(['email' => 'only.admin@p17-review.test'])->save();
        app(IdentityAdministration::class)->resetSecondFactor($deputy, $only->fresh(), 'Lost the phone with the app');
        expect($only->fresh()->activation_required)->toBeTrue()
            ->and(TenantAuditEvent::query()->where('action', 'identity.mfa.reset')->count())->toBe(1);
    });
});

test('S17-6: enrolling needs school-wide student scope; enrollment.manage alone opens nothing', function () {
    $clerk = Identities::schoolUser($this->school, [], ['enrolment_clerk' => null]);
    Identities::in($this->school, function () use ($clerk) {
        Role::query()->where('key', 'enrolment_clerk')->firstOrFail()->permissions()->attach(Permission::query()->where('key', 'enrollment.manage')->value('id'));
        $new = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Satta', 'last_name' => 'Kamara', 'date_of_birth' => '2013-07-02']));

        Livewire::actingAs($clerk, 'school');
        Livewire::test(EnrollmentPage::class)->assertForbidden();
        expect(fn () => app(Enrollments::class)->enroll($clerk, $new, $this->g10b, '2026-12-09'))->toThrow(AuthorizationException::class);
    });
});

test('S17-8, C17-14, D17-6: the limited record shows no date of birth, age or sex, not even as page data', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->teacherUser, 'school');
        $page = Livewire::test(StudentPage::class, ['student' => $this->learner->id])->assertOk()->assertSee($this->learner->student_id)
            ->assertDontSee('2011-03-14')->assertDontSee('Date of birth')->assertDontSee('Age today');
        expect($page->get('details')['date_of_birth'])->toBe('')->and($page->get('details')['sex'])->toBe('')->and($page->get('id_after'))->toBe([]);

        Livewire::actingAs($this->registrar, 'school');
        Livewire::test(StudentPage::class, ['student' => $this->learner->id])->assertOk()->assertSee('Date of birth');
    });
});

test('Prompt 17 §13: an Assistant Sponsor sees on the dashboard exactly the grade-sheet permissions granted to them', function () {
    [$assistantUser, $assistant] = Records::teacher($this->school, $this->admin, 'Joseph', 'Toe');
    Identities::in($this->school, function () use ($assistantUser, $assistant) {
        $sponsors = app(Sponsors::class);
        $assist = $sponsors->assign($this->admin, $this->g10a, $assistant, SponsorType::Assistant, '2026-09-01', 'Assistant 10A');
        Livewire::actingAs($assistantUser, 'school');
        Livewire::withoutLazyLoading()->test(SponsoredClassWidget::class)->assertSee('Assistant Sponsor')->assertSee('No grade-sheet permissions yet');

        $sponsors->grant($this->admin, $assist, ReportType::Periodic, 'view', 'Periodic reports for the term');
        ScopeEvaluator::forgetResolved();
        Livewire::withoutLazyLoading()->test(SponsoredClassWidget::class)->assertSee('You may: Periodic report: view.')->assertDontSee('Master report')->assertDontSee('compile');
    });
});

test('ACS-06, ADR 0022 §2: a year a class uses is never deleted, and a level a class uses is retired, not deleted (CalendarReferences)', function () {
    Identities::in($this->school, function () {
        expect(app(CalendarReferences::class)->recordTypes())->toContain('class_level', 'class_section', 'class_subject_assignment', 'class_sponsor_assignment',
            'subject_level', 'enrollment', 'timetable_slot', 'timetable_entry');

        // A Draft year with nothing in it can still be deleted; once a class is added to it, it is kept.
        $empty = app(AcademicYears::class)->create($this->admin, '2030/2031', '2030-09-01', '2031-07-31');
        app(AcademicYears::class)->delete($this->admin, $empty);
        $used = app(AcademicYears::class)->create($this->admin, '2031/2032', '2031-09-01', '2032-07-31');
        app(ClassRecords::class)->addSection($this->admin, $used->id, $this->g10a->level, 'Grade 10A', null);
        expect(AcademicYear::query()->whereKey($empty->id)->exists())->toBeFalse()
            ->and(fn () => app(AcademicYears::class)->delete($this->admin, $used))->toThrow(AcademicRefused::class, 'kept')
            ->and(AcademicYear::query()->whereKey($used->id)->exists())->toBeTrue();

        // An academic level used by a class level is retired, never deleted; an unused one is still removed.
        $level = AcademicLevel::query()->findOrFail($this->g10a->level->academic_level_id);
        app(AcademicLevels::class)->retire($this->admin, $level);
        $spare = app(AcademicLevels::class)->add($this->admin, 'tvet', 'Spare TVET', 'numeric');
        app(AcademicLevels::class)->retire($this->admin, $spare);
        expect($level->fresh()?->retired_at)->not->toBeNull()
            ->and(AcademicLevel::query()->whereKey($spare->id)->exists())->toBeFalse();
    });
});
