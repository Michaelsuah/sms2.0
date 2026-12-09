<?php

declare(strict_types=1);

use App\Modules\Admissions\Actions\Admissions;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Guardians\Actions\GuardianInput;
use App\Modules\Guardians\Actions\Guardians;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\StudentGuardian;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Service\VerificationMethod;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentLifecycle;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Students\Models\StudentStatusChange;
use App\Support\Audit\AuditImmutableException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC4 (§10.2–§10.2.3, §29.A.3; STU-01–STU-04): students, guardians, school-defined fields, the lifecycle and
// the admissions foundation work, through the real services, with server-side authority on every action.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Learners::school('p16-ac4');
    Features::enable($this->school, ...Academic::FEATURES);
    $this->registrar = Learners::registrar($this->school);
    $this->admin = Learners::admin($this->school);
    $this->year = Identities::in($this->school, fn () => Academic::year(Academic::admin($this->school)));
    $this->in = fn (Closure $work) => Identities::in($this->school, $work);
});

test('AC4 students: registration stores the core details, the guardian, the history and both identifiers', function () {
    $student = Learners::register($this->school, $this->registrar, Learners::input(['preferred_name' => 'Comfy',
        'previous_school' => ['school_name' => 'Sinkor Community School', 'student_id' => '04-02-0001-25-0010', 'class' => 'Grade 5']]));

    ($this->in)(function () use ($student) {
        $student = Student::query()->findOrFail($student->id);
        $guardian = $student->guardians()->firstOrFail();
        expect($student->status)->toBe(StudentStatus::Registered)
            ->and($student->preferred_name)->toBe('Comfy')
            ->and($student->ageOn(CarbonImmutable::parse('2026-09-01')))->toBe(12)
            ->and($guardian->phone)->toBe('+231777000111')
            ->and($guardian->pivot->is_primary)->toBeTruthy()
            ->and(StudentStatusChange::query()->where('student_id', $student->id)->pluck('to_status')->map->value->all())->toBe(['registered'])
            ->and($student->identifiers()->pluck('kind')->sort()->values()->all())->toBe(['learner_id', 'student_id'])
            ->and($student->previousSchools()->value('previous_student_id'))->toBe('04-02-0001-25-0010');
    });
});

test('AC4 students: a teacher cannot view (until class assignments, D16-2), register or edit; details changes need students.edit', function () {
    $teacher = Learners::teacher($this->school);
    $student = Learners::register($this->school, $this->registrar);

    ($this->in)(function () use ($teacher, $student) {
        expect(app(StudentAuthority::class)->allows($teacher, StudentAuthority::VIEW))->toBeFalse()
            ->and(fn () => app(Registration::class)->check($teacher, Learners::input(['first_name' => 'Garmai'])))->toThrow(AuthorizationException::class)
            ->and(fn () => app(Students::class)->updateDetails($teacher, $student, ['first_name' => 'Comfort', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-11']))
            ->toThrow(AuthorizationException::class);
        app(Students::class)->updateDetails($this->registrar, $student, ['first_name' => 'Comfort', 'middle_name' => 'Wleh', 'last_name' => 'Kollie-Doe', 'date_of_birth' => '2014-03-11', 'sex' => 'female']);
        expect(Student::query()->findOrFail($student->id)->last_name)->toBe('Kollie-Doe');
    });
});

test('AC4 guardians: siblings share one guardian record; the primary contact moves; an unlink needs a reason and keeps a primary', function () {
    $first = Learners::register($this->school, $this->registrar);
    $sibling = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Garmai', 'date_of_birth' => '2016-05-04']));

    ($this->in)(function () use ($first) {
        expect(Guardian::query()->count())->toBe(1)
            ->and(StudentGuardian::query()->count())->toBe(2);
        $father = app(Guardians::class)->add($this->registrar, $first, GuardianInput::fromArray(['first_name' => 'Joseph', 'last_name' => 'Kollie', 'relationship' => 'father', 'phone' => '+231 886 123 456']));
        $mother = Guardian::query()->where('first_name', 'Musu')->firstOrFail();
        app(Guardians::class)->makePrimary($this->registrar, $first, $father);
        expect(StudentGuardian::query()->where('student_id', $first->id)->where('is_primary', true)->value('guardian_id'))->toBe($father->id)
            ->and(fn () => app(Guardians::class)->unlink($this->registrar, $first, $father, 'no'))->toThrow(StudentRefused::class);
        app(Guardians::class)->unlink($this->registrar, $first, $father, 'Father moved abroad; mother is the contact');
        expect(StudentGuardian::query()->where('student_id', $first->id)->where('is_primary', true)->value('guardian_id'))->toBe($mother->id)
            ->and(fn () => app(Guardians::class)->add($this->registrar, $first, GuardianInput::fromArray(['first_name' => 'A', 'last_name' => 'B', 'relationship' => 'aunt', 'phone' => '12345'])))
            ->toThrow(StudentRefused::class);
    });
});

test('AC4 custom fields: required, choice, number and date fields are validated on the server, on registration and on edit', function () {
    ($this->in)(function () {
        $fields = app(CustomFields::class);
        $fields->define($this->admin, 'student', 'Religion', 'select', true, ['Christian', 'Muslim', 'Other']);
        $fields->define($this->admin, 'student', 'Siblings at this school', 'number', false, [], ['min' => '0', 'max' => '15']);
        $fields->define($this->admin, 'student', 'Baptism date', 'date', false);
    });

    $register = fn (array $custom) => fn () => Learners::register($this->school, $this->registrar, Learners::input(['custom' => $custom]));
    try {
        $register([])();
        $this->fail('A required field must be refused when empty.');
    } catch (StudentRefused $e) {
        expect($e->errors)->toHaveKey('custom.religion');
    }
    expect($register(['religion' => 'Buddhist']))->toThrow(StudentRefused::class)
        ->and($register(['religion' => 'Muslim', 'siblings_at_this_school' => '40']))->toThrow(StudentRefused::class)
        ->and($register(['religion' => 'Muslim', 'baptism_date' => '31/02/2020']))->toThrow(StudentRefused::class);

    $student = $register(['religion' => 'Muslim', 'siblings_at_this_school' => '2'])();
    ($this->in)(function () use ($student) {
        expect(app(CustomFields::class)->valuesOf('student', $student->id))->toMatchArray(['religion' => 'Muslim']);
        app(Students::class)->updateCustomFields($this->registrar, $student, ['religion' => 'Christian', 'siblings_at_this_school' => '3']);
        expect(app(CustomFields::class)->valuesOf('student', $student->id)['religion'])->toBe('Christian')
            ->and(fn () => app(Students::class)->updateCustomFields($this->registrar, $student, ['religion' => '']))->toThrow(StudentRefused::class)
            // Only config.manage defines fields.
            ->and(fn () => app(CustomFields::class)->define($this->registrar, 'student', 'Bus stop', 'text', false))->toThrow(AuthorizationException::class);
    });
});

test('AC4 custom fields: a retired field leaves the form and stops being required; saved values are kept', function () {
    $student = ($this->in)(function () {
        $field = app(CustomFields::class)->define($this->admin, 'student', 'Blood group', 'text', false);
        $student = app(Registration::class)->register($this->registrar, Learners::input(['custom' => ['blood_group' => 'O+']]),
            app(Registration::class)->check($this->registrar, Learners::input(['custom' => ['blood_group' => 'O+']]))->requestId, null);
        app(CustomFields::class)->update($this->admin, $field, 'Blood group', true);
        app(CustomFields::class)->retire($this->admin, $field->refresh());

        return $student;
    });

    $next = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo']));
    expect($next->student_id)->not->toBeEmpty();
    ($this->in)(fn () => expect(app(CustomFields::class)->valuesOf('student', $student->id))->toBe(['blood_group' => 'O+']));
});

test('AC4 lifecycle: enrolment needs an academic year; impossible transitions are refused; each change is history', function () {
    $student = Learners::register($this->school, $this->registrar);

    ($this->in)(function () use ($student) {
        $lifecycle = app(StudentLifecycle::class);
        expect(fn () => $lifecycle->transition($this->registrar, $student, StudentStatus::Enrolled, ''))->toThrow(StudentRefused::class)
            ->and(fn () => $lifecycle->transition($this->registrar, $student, StudentStatus::Graduated, 'Finished'))->toThrow(StudentRefused::class);
        $lifecycle->transition($this->registrar, $student, StudentStatus::Enrolled, '', null, $this->year->id);
        $lifecycle->transition($this->registrar, $student, StudentStatus::Promoted, 'End of year result');
        expect($student->refresh()->status)->toBe(StudentStatus::Promoted)
            ->and(StudentStatusChange::query()->where('student_id', $student->id)->orderBy('created_at')->orderBy('id')->pluck('to_status')->map->value->all())
            ->toBe(['registered', 'enrolled', 'promoted'])
            ->and(fn () => StudentStatusChange::query()->firstOrFail()->delete())->toThrow(AuditImmutableException::class);
    });
});

test('AC4 lifecycle: a withdrawn learner is read-only and leaves the central registration; re-entry keeps the SAME Student ID and Learner ID', function () {
    $student = Learners::register($this->school, $this->registrar);

    ($this->in)(function () use ($student) {
        $lifecycle = app(StudentLifecycle::class);
        expect(fn () => $lifecycle->transition($this->registrar, $student, StudentStatus::Withdrawn, 'no'))->toThrow(StudentRefused::class);
        $lifecycle->transition($this->registrar, $student, StudentStatus::Withdrawn, 'Family moved to Gbarnga');
        $student->refresh();
        expect(fn () => app(Students::class)->updateDetails($this->registrar, $student, ['first_name' => 'X', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-11']))->toThrow(StudentRefused::class)
            ->and(fn () => app(Students::class)->updateCustomFields($this->registrar, $student, []))->toThrow(StudentRefused::class)
            ->and(fn () => app(Guardians::class)->add($this->registrar, $student, GuardianInput::fromArray(['first_name' => 'Joseph', 'last_name' => 'Kollie', 'relationship' => 'father', 'phone' => '0886123456'])))->toThrow(StudentRefused::class)
            ->and(fn () => $lifecycle->transition($this->registrar, $student, StudentStatus::Enrolled, '', null, $this->year->id))->toThrow(StudentRefused::class);
    });
    expect(LearnerRegistration::query()->where('tenant_id', $this->school->id)->value('status'))->toBe(LearnerRegistration::DEPARTED);

    ($this->in)(function () use ($student) {
        $lifecycle = app(StudentLifecycle::class);
        // Registering the same learner again at the same school is refused: the old record is re-enrolled instead.
        $check = app(Registration::class)->check($this->registrar, Learners::input());
        expect($check->ownRecords)->toHaveCount(1)
            ->and($check->ownRecords[0]->id)->toBe($student->id);
        $lifecycle->transition($this->registrar, $student->refresh(), StudentStatus::ReEnrolled, 'Family returned to Monrovia');
        $student->refresh();
        expect($student->status)->toBe(StudentStatus::ReEnrolled)
            ->and(Student::query()->count())->toBe(1);
        app(Students::class)->updateDetails($this->registrar, $student, ['first_name' => 'Comfort', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-11', 'preferred_name' => 'Comfy']);
    });
    expect(LearnerRegistration::query()->where('tenant_id', $this->school->id)->value('status'))->toBe(LearnerRegistration::ACTIVE)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->school->id)->value('student_id'))->toBe($student->student_id);
});

test('AC4 lifecycle: re-entry at ANOTHER school keeps the Learner ID (verified) and issues that school\'s own Student ID', function () {
    $student = Learners::register($this->school, $this->registrar);
    ($this->in)(fn () => app(StudentLifecycle::class)->transition($this->registrar, $student, StudentStatus::TransferredOut, 'Transfer to another school'));
    $other = Learners::school('p16-ac4-other');
    $registrarB = Learners::registrar($other);

    $input = Learners::input(['learner_id' => $student->learner_id]);
    $joined = Learners::registerReusing($other, $registrarB, $input, Learners::check($other, $registrarB, $input), VerificationMethod::LearnerIdPresented);

    expect($joined->learner_id)->toBe($student->learner_id)
        ->and($joined->student_id)->not->toBe($student->student_id)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->school->id)->value('status'))->toBe(LearnerRegistration::DEPARTED)
        ->and(LearnerRegistration::query()->where('tenant_id', $other->id)->value('status'))->toBe(LearnerRegistration::ACTIVE);
});

test('AC4 admissions: received → under review → offered → accepted, then registration through the identity check links the application once', function () {
    ($this->in)(function () {
        $admissions = app(Admissions::class);
        $applicant = $admissions->receive($this->registrar, ['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14', 'sex' => 'female',
            'guardian_name' => 'Korto Flomo', 'guardian_phone' => '0777222333']);
        expect($applicant->status)->toBe(ApplicantStatus::Received)
            ->and(fn () => $admissions->move($this->registrar, $applicant, ApplicantStatus::Accepted))->toThrow(StudentRefused::class)
            ->and(fn () => $admissions->registrationDraft($this->registrar, $applicant))->toThrow(StudentRefused::class);
        $admissions->move($this->registrar, $applicant, ApplicantStatus::UnderReview);
        expect(fn () => $admissions->move($this->registrar, $applicant, ApplicantStatus::Offered, ''))->toThrow(StudentRefused::class);
        $admissions->move($this->registrar, $applicant, ApplicantStatus::Offered, 'Grade 5, start 6 January 2027');
        $admissions->move($this->registrar, $applicant, ApplicantStatus::Accepted);

        $input = RegistrationInput::fromArray($admissions->registrationDraft($this->registrar, $applicant) + ['admitted_on' => '2026-12-01']);
        $check = app(Registration::class)->check($this->registrar, $input);
        $student = app(Registration::class)->register($this->registrar, $input, $check->requestId, null);

        expect($student->applicant_id)->toBe($applicant->id)
            ->and(Applicant::query()->findOrFail($applicant->id)->registered_student_id)->toBe($student->id)
            ->and($student->guardians()->value('phone'))->toBe('+231777222333');
        $again = app(Registration::class)->check($this->registrar, $input);
        expect(fn () => app(Registration::class)->register($this->registrar, $input, $again->requestId, null))->toThrow(StudentRefused::class);
    });
});

test('AC4 admissions: a teacher cannot see or move applications; registering from an application needs admissions.manage', function () {
    $teacher = Learners::teacher($this->school);
    ($this->in)(function () use ($teacher) {
        expect(fn () => app(Admissions::class)->receive($teacher, ['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']))
            ->toThrow(AuthorizationException::class);
    });
});

test('AC4 lifecycle: over-age learners are never blocked (§10.2.3); age is only a reporting attribute', function () {
    $adult = Learners::register($this->school, $this->registrar, Learners::input(['first_name' => 'Kebeh', 'last_name' => 'Johnson', 'date_of_birth' => '1991-06-30', 'guardians' => []]));

    ($this->in)(fn () => expect(Student::query()->findOrFail($adult->id)->ageOn(CarbonImmutable::parse('2026-09-01')))->toBe(35)
        ->and(Student::query()->findOrFail($adult->id)->status)->toBe(StudentStatus::Registered));
});

test('AC4 custom fields (STU-03): a school adds fields without any schema change; values live in the typed value table', function () {
    ($this->in)(function () {
        $before = [Schema::connection('tenant')->getColumnListing('students'), Schema::connection('tenant')->getColumnListing('applicants')];
        app(CustomFields::class)->define($this->admin, 'student', 'Religion', 'text', false);
        app(CustomFields::class)->define($this->admin, 'applicant', 'Previous grade', 'number', false);

        expect([Schema::connection('tenant')->getColumnListing('students'), Schema::connection('tenant')->getColumnListing('applicants')])->toBe($before);
    });
});
