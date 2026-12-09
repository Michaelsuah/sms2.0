<?php

declare(strict_types=1);

use App\Modules\Admissions\Livewire\AdmissionsPage;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\LearnerIdentity\Livewire\IdentityReviewPage;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerStatus;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Livewire\FormFieldsPage;
use App\Modules\Students\Livewire\RegisterPage;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Livewire\StudentsPage;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 tasks 9–11 (§10.2–§10.2.3, §30.3): the registrar's screens and the platform review screen, driven like a
// person would. Every action is also refused on the server (AC tests); here the screens' own behaviour.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Learners::school('p16-ui');
    $this->registrar = Learners::registrar($this->school);
});

/** Fills the registration form of a RegisterPage test with the default learner. */
function p16Form($page, array $overrides = [])
{
    $values = $overrides + ['first_name' => 'Comfort', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-11', 'sex' => 'female', 'admitted_on' => '2026-09-01'];
    foreach ($values as $key => $value) {
        $page->set("form.{$key}", $value);
    }

    return $page->set('form.guardians.0.first_name', 'Musu')->set('form.guardians.0.last_name', 'Kollie')
        ->set('form.guardians.0.relationship', 'mother')->set('form.guardians.0.phone', '0777000111');
}

test('a registrar registers a new learner: details → identity check (no match) → both IDs shown', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->registrar, 'school');
        $page = p16Form(Livewire::test(RegisterPage::class))->call('check')->assertHasNoErrors()->assertSet('step', 'confirm')->assertSee('No likely match')
            ->call('register')->assertHasNoErrors()->assertSet('step', 'done');
        $student = Student::query()->sole();
        $page->assertSee($student->learner_id)->assertSee($student->student_id);
        expect($student->status)->toBe(StudentStatus::Registered);
    });
});

test('the form shows field errors beside the fields, and a required custom field is enforced', function () {
    Identities::in($this->school, function () {
        app(CustomFields::class)->define(Learners::admin($this->school), 'student', 'Religion', 'select', true, ['Christian', 'Muslim']);
        Livewire::actingAs($this->registrar, 'school');
        p16Form(Livewire::test(RegisterPage::class), ['date_of_birth' => '2099-01-01'])->call('check')
            ->assertHasErrors(['form.date_of_birth', 'form.custom.religion'])->assertSet('step', 'details');
    });
});

test('with a possible match the registrar must either confirm "new learner" or choose the match with a verification method', function () {
    $other = Learners::school('p16-ui-other');
    Learners::register($other, Learners::registrar($other));

    Identities::in($this->school, function () {
        Livewire::actingAs($this->registrar, 'school');
        $page = p16Form(Livewire::test(RegisterPage::class))->call('check')->assertSee('C. K.')->assertSee('2014')->assertDontSee('ALT-2026-00000001');
        $page->set('choice', 'new')->call('register')->assertHasErrors('confirmedNew')->assertSet('step', 'confirm');
        $page->set('choice', $page->get('candidates')[0]['reference'])->call('register')->assertHasErrors('choice');
        $page->set('method', 'verifiable_document')->set('note', 'Report card 2025, Grade 5')->set('confirmed', true)->call('register')
            ->assertHasNoErrors()->assertSet('step', 'done')->assertSee('ALT-2026-00000001');
    });
    expect(Learner::query()->count())->toBe(1);
});

test('the identity check result cannot be swapped from the browser', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->registrar, 'school');
        $page = p16Form(Livewire::test(RegisterPage::class))->call('check');
        expect(fn () => $page->set('requestId', '01JZZZZZZZZZZZZZZZZZZZZZZZ'))->toThrow(CannotUpdateLockedPropertyException::class)
            ->and(fn () => $page->set('candidates', [['reference' => 'x']]))->toThrow(CannotUpdateLockedPropertyException::class)
            ->and(fn () => $page->set('applicantId', '01JZZZZZZZZZZZZZZZZZZZZZZZ'))->toThrow(CannotUpdateLockedPropertyException::class);
    });
});

test('the student list searches by name and ID, and filters by status; a principal sees it read-only', function () {
    $student = Learners::register($this->school, $this->registrar);
    Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));

    Identities::in($this->school, function () use ($student) {
        Livewire::actingAs(Identities::schoolUser($this->school, [], ['principal' => null]), 'school');
        Livewire::test(StudentsPage::class)->assertSee('Kollie')->assertSee('Flomo')->assertDontSee('Register a learner')
            ->set('search', $student->student_id)->assertSee('Kollie')->assertDontSee('Flomo')
            ->set('search', '')->set('status', 'withdrawn')->assertDontSee('Kollie');
    });
});

test('the student page edits details, adds a guardian, changes the status with history, and becomes read-only after withdrawal', function () {
    $student = Learners::register($this->school, $this->registrar);

    Identities::in($this->school, function () use ($student) {
        Livewire::actingAs($this->registrar, 'school');
        $page = Livewire::test(StudentPage::class, ['student' => $student->id])->assertSee($student->student_id)->assertSee($student->learner_id)
            ->set('details.preferred_name', 'Comfy')->call('saveDetails')->assertHasNoErrors()
            ->set('guardian', ['first_name' => 'Joseph', 'last_name' => 'Kollie', 'phone' => '0886123456', 'relationship' => 'father', 'primary' => false])
            ->call('addGuardian')->assertHasNoErrors()->assertSee('Joseph')
            ->set('status_to', 'withdrawn')->set('status_reason', 'Family moved to Gbarnga')->call('changeStatus')->assertHasNoErrors()
            ->assertSee('read-only');
        expect(Student::query()->findOrFail($student->id)->status)->toBe(StudentStatus::Withdrawn)
            ->and(Student::query()->findOrFail($student->id)->preferred_name)->toBe('Comfy');
        $page->set('details.preferred_name', 'Changed')->call('saveDetails')->assertHasErrors();
        expect(Student::query()->findOrFail($student->id)->preferred_name)->toBe('Comfy');
    });
});

test('the student page sends an identity correction request to AfroLandTech without changing the identity', function () {
    $student = Learners::register($this->school, $this->registrar);

    Identities::in($this->school, function () use ($student) {
        Livewire::actingAs($this->registrar, 'school');
        Livewire::test(StudentPage::class, ['student' => $student->id])
            ->set('id_kind', 'correction')->set('id_after.date_of_birth', '2014-03-12')->set('id_reason', 'Birth date typed wrongly')
            ->set('id_evidence', 'Birth certificate BC-2014-5531')->call('requestIdentityChange')->assertHasNoErrors();
    });
    expect(IdentityCorrection::query()->sole()->status)->toBe(IdentityCorrection::REQUESTED)
        ->and(Learner::query()->sole()->date_of_birth->toDateString())->toBe('2014-03-11');
});

test('the form-fields page adds a field and widens Student ID numbers (never narrower)', function () {
    $admin = Learners::admin($this->school);
    Identities::in($this->school, function () use ($admin) {
        Livewire::actingAs($admin, 'school');
        Livewire::test(FormFieldsPage::class)->set('label', 'Bus stop')->set('type', 'text')->call('add')->assertHasNoErrors()->assertSee('Bus stop')
            ->assertSet('student_id_width', 4)->set('student_id_width', 5)->call('widenStudentIds')->assertHasNoErrors()->assertSee('5 digits')
            ->set('student_id_width', 4)->call('widenStudentIds')->assertHasErrors('student_id_width')->assertSet('student_id_width', 5);
        expect(app(SchoolSettings::class)->studentIdWidth())->toBe(5);
    });
});

test('the admissions page receives an application and moves it to accepted; the register link carries it', function () {
    Identities::in($this->school, function () {
        Livewire::actingAs($this->registrar, 'school');
        $page = Livewire::test(AdmissionsPage::class)->set('form.first_name', 'Garmai')->set('form.last_name', 'Flomo')->set('form.date_of_birth', '2015-02-14')
            ->call('receive')->assertHasNoErrors()->assertSee('Flomo');
        $applicant = Applicant::query()->sole();
        $page->call('move', $applicant->id, 'under_review')->set("notes.{$applicant->id}", 'Grade 5 from January')->call('move', $applicant->id, 'offered')
            ->call('move', $applicant->id, 'accepted')->assertHasNoErrors()->assertDontSee('Register this learner')
            ->set('filter', 'accepted')->assertSee('Register this learner')->assertSeeHtml('/school/students/register/applicant/'.$applicant->id);
        expect($applicant->refresh()->status)->toBe(ApplicantStatus::Accepted);
        Livewire::test(RegisterPage::class, ['applicant' => $applicant->id])->assertSet('form.first_name', 'Garmai')->assertSet('applicantId', $applicant->id);
    });
});

test('the platform review page: one reviewer proposes a merge, a second re-confirms and approves it', function () {
    $other = Learners::school('p16-ui-other');
    Learners::register($other, Learners::registrar($other));
    Learners::register($this->school, $this->registrar);
    $item = IdentityReviewItem::query()->sole();
    $maker = Learners::reviewer();
    $checker = Learners::reviewer();

    Livewire::actingAs($maker, 'platform');
    Livewire::test(IdentityReviewPage::class)->assertSee('Comfort Wleh Kollie')
        ->set('reason', 'Same learner: transfer letter')->set('evidence', 'Transfer letter TR-2026-114')->call('proposeFromItem', $item->id)
        ->assertHasNoErrors()->assertSee('A second person must approve it');
    $change = IdentityCorrection::query()->sole();
    Livewire::test(IdentityReviewPage::class)->set('reason', 'My own')->call('approve', $change->id);
    expect($change->refresh()->status)->toBe(IdentityCorrection::PROPOSED);

    Livewire::actingAs($checker, 'platform');
    $auth = AuthSession::for(session()->driver());
    $auth->begin(AuthGuard::Platform, ['privileged' => true, 'session_ref' => 'p16-test', 'device_id' => null]);
    $auth->markConfirmed(AuthGuard::Platform);
    Livewire::test(IdentityReviewPage::class)->set('reason', 'Letter checked')->call('approve', $change->id)->assertHasNoErrors()->assertSee('Approved and done');
    expect($change->refresh()->status)->toBe(IdentityCorrection::EXECUTED)
        ->and(Learner::query()->where('status', LearnerStatus::Merged)->count())->toBe(1);
});

test('C16-3 (interim, Q-151): a teacher holding students.view alone sees no student list, page, photo or guardian until class assignments exist', function () {
    $student = Learners::register($this->school, $this->registrar);

    Identities::in($this->school, function () use ($student) {
        $teacher = Learners::teacher($this->school);
        expect(app(StudentAuthority::class)->allows($teacher, StudentAuthority::VIEW))->toBeFalse();
        Livewire::actingAs($teacher, 'school');
        Livewire::test(StudentsPage::class)->assertForbidden();
        Livewire::test(StudentPage::class, ['student' => $student->id])->assertForbidden();
        expect(fn () => app(Students::class)->photoUrl($teacher, $student))->toThrow(AuthorizationException::class);
    });
});
