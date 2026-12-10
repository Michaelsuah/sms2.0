<?php

declare(strict_types=1);

use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Livewire\StudentsPage;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

// D17-1 (Q-151 follow-up P16-F21; STU-01 "teachers view assigned students", §16.2, §29.A.3 "guardian contact data
// restricted"): a Teacher sees the learners of the classes they teach or sponsor, and nobody else; for those learners
// the record is limited: no guardian contacts, previous schools, custom fields or status history.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->school = Records::school('p17-d171');
    $this->admin = Records::admin($this->school);
    [$this->teacherUser, $this->teacher] = Records::teacher($this->school, $this->admin, 'Comfort', 'Kollie');
    $registrar = Learners::registrar($this->school);
    $this->mine = Learners::register($this->school, $registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo',
        'guardians' => [['first_name' => 'Korto', 'last_name' => 'Flomo', 'relationship' => 'mother', 'phone' => '0777222333', 'primary' => '1']]]));
    $this->other = Learners::register($this->school, $registrar, Learners::input(['first_name' => 'Satta', 'last_name' => 'Kamara', 'date_of_birth' => '2013-07-02']));
    Identities::in($this->school, function () {
        $this->g10a = Records::section($this->admin, 'Grade 10A', 'Grade 10');
        $this->g10b = Records::section($this->admin, 'Grade 10B', 'Grade 10');
        $this->math = Records::subject($this->admin);
        $this->enrolment = app(Enrollments::class)->enroll($this->admin, $this->mine, $this->g10a, '2026-09-01');
        app(Enrollments::class)->enroll($this->admin, $this->other, $this->g10b, '2026-09-01');
    });
});

test('D17-1: without an assignment a teacher sees no learner; with one, only the learners of that class', function () {
    Identities::in($this->school, function () {
        $authority = app(StudentAuthority::class);
        expect($authority->allows($this->teacherUser, StudentAuthority::VIEW))->toBeFalse();

        $assignment = app(ClassSubjects::class)->assign($this->admin, $this->g10a, $this->math, $this->teacher, '2026-09-01', 'Mathematics 10A');
        expect($authority->allows($this->teacherUser, StudentAuthority::VIEW))->toBeTrue()
            ->and($authority->seesAll($this->teacherUser))->toBeFalse()
            ->and($authority->canSee($this->teacherUser, $this->mine))->toBeTrue()
            ->and($authority->canSee($this->teacherUser, $this->other))->toBeFalse();

        Livewire::actingAs($this->teacherUser, 'school');
        Livewire::test(StudentsPage::class)->assertOk()->assertSee('Flomo')->assertDontSee('Kamara')->assertDontSee($this->other->student_id);
        Livewire::test(StudentPage::class, ['student' => $this->other->id])->assertNotFound();
        expect(fn () => app(Students::class)->photoUrl($this->teacherUser, $this->other))->toThrow(AuthorizationException::class);

        // The assignment ends: the access goes with it.
        app(ClassSubjects::class)->end($this->admin, $assignment, '2026-12-08', 'Teacher moved to Grade 12');
        expect($authority->canSee($this->teacherUser, $this->mine))->toBeFalse();
    });
});

test('D17-1: an assigned teacher sees a limited record: no guardian contacts, previous schools, custom fields or history', function () {
    Identities::in($this->school, function () {
        app(Sponsors::class)->assign($this->admin, $this->g10a, $this->teacher, SponsorType::Primary, '2026-09-01', 'Class Sponsor 10A');

        Livewire::actingAs($this->teacherUser, 'school');
        Livewire::test(StudentPage::class, ['student' => $this->mine->id])->assertOk()
            ->assertSee($this->mine->student_id)->assertSee('Grade 10A')
            ->assertDontSee('0777222333')->assertDontSee('231777222333')->assertDontSee('Korto');

        // The registrar (school-wide) still sees the guardian.
        Livewire::actingAs(Learners::registrar($this->school), 'school');
        Livewire::test(StudentPage::class, ['student' => $this->mine->id])->assertOk()->assertSee('Korto');
    });
});

test('D17-1: a learner who moves out of the class leaves the teacher\'s view', function () {
    Identities::in($this->school, function () {
        app(ClassSubjects::class)->assign($this->admin, $this->g10a, $this->math, $this->teacher, '2026-09-01', 'Mathematics 10A');
        expect(app(StudentAuthority::class)->canSee($this->teacherUser, $this->mine))->toBeTrue();

        app(Enrollments::class)->move($this->admin, $this->enrolment, $this->g10b, '2026-12-01', 'Placed in the other stream');
        expect(app(StudentAuthority::class)->canSee($this->teacherUser, $this->mine))->toBeFalse();
    });
});
