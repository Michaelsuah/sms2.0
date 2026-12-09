<?php

declare(strict_types=1);

use App\Modules\Admissions\Actions\Admissions;
use App\Modules\Admissions\Livewire\AdmissionsPage;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\LearnerIdentity\Changes\IdentityChanges;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Jobs\RelinkLearnerReference;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityMatchRequest;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerExternalId;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\LearnerIdentity\Service\ReuseDecision;
use App\Modules\LearnerIdentity\Service\VerificationMethod;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\CustomFields\CustomFieldDefinition;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Livewire\RegisterPage;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Livewire\StudentsPage;
use App\Modules\Students\Models\Student;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 §11 (TEN-03, TEN-05, TEN-06; LID-02, STU-01–STU-04; ADR 0021 §3, §12): school A vs school B for every new
// path. Students, guardians, form fields and applications live only in the school's own database; ids from another
// school answer "not found"; the central identity service reads central data plus the CALLING school only, and a match
// from B never reveals A's record beyond the masked candidate (§10.2.2 C).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Learners::school('p16-iso-a');
    $this->b = Learners::school('p16-iso-b');
    $this->registrarA = Learners::registrar($this->a);
    $this->registrarB = Learners::registrar($this->b);
    $this->adminA = Learners::admin($this->a);
    Identities::in($this->a, fn () => app(CustomFields::class)->define($this->adminA, 'student', 'Bus stop', 'text', false));
    $this->studentA = Learners::register($this->a, $this->registrarA, Learners::input(['custom' => ['bus_stop' => 'Red Light']]));
    $this->applicantA = Identities::in($this->a, fn () => app(Admissions::class)->receive($this->registrarA,
        ['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14', 'guardian_name' => 'Korto Flomo', 'guardian_phone' => '0777222333']));
});

test('isolation: the student tables live only in school databases; the identity registry only in the central one', function () {
    foreach (['students', 'student_identifiers', 'student_status_history', 'previous_school_references', 'guardians', 'student_guardians',
        'custom_field_definitions', 'custom_field_values', 'applicants', 'applicant_reviews'] as $table) {
        expect(Schema::connection('central')->hasTable($table))->toBeFalse();
    }
    Identities::in($this->b, function () {
        foreach (['learners', 'learner_registrations', 'identity_match_requests', 'identity_review_queue', 'identity_corrections', 'identity_merge_events'] as $table) {
            expect(Schema::connection('tenant')->hasTable($table))->toBeFalse();
        }
    });
});

test('isolation: school B sees none of A\'s students, guardians, form fields, values or applications', function () {
    Identities::in($this->b, function () {
        expect(Student::query()->count())->toBe(0)
            ->and(Student::query()->find($this->studentA->id))->toBeNull()
            ->and(Guardian::query()->count())->toBe(0)
            ->and(CustomFieldDefinition::query()->count())->toBe(0)
            ->and(app(CustomFields::class)->valuesOf('student', $this->studentA->id))->toBe([])
            ->and(Applicant::query()->count())->toBe(0)
            ->and(app(LearnerIdentityService::class)->registeredHere($this->studentA->learner_id))->toBeFalse();
    });
});

test('isolation: A\'s registrar is refused while B is resolved, and nothing is written in B', function () {
    Identities::in($this->b, function () {
        expect(fn () => app(Registration::class)->check($this->registrarA, Learners::input(['first_name' => 'Jallah'])))->toThrow(AuthorizationException::class)
            ->and(fn () => app(Admissions::class)->receive($this->registrarA, ['first_name' => 'Jallah', 'last_name' => 'Sumo', 'date_of_birth' => '2012-01-20']))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CustomFields::class)->define($this->adminA, 'student', 'Religion', 'text', false))->toThrow(AuthorizationException::class)
            ->and(Student::query()->count())->toBe(0)
            ->and(Applicant::query()->count())->toBe(0);
    });
});

test('isolation: A\'s student and applicant ids are not found in B, on the pages and over HTTP', function () {
    $adminB = Learners::admin($this->b);
    Identities::in($this->b, function () use ($adminB) {
        Livewire::actingAs($adminB, 'school');
        Livewire::test(StudentPage::class, ['student' => $this->studentA->id])->assertStatus(404);
        Livewire::test(RegisterPage::class, ['applicant' => $this->applicantA->id])->assertStatus(404);
        Livewire::test(StudentsPage::class)->assertDontSee($this->studentA->student_id)->assertDontSee('Kollie');
    });

    Identities::fullySignedIn($adminB, $this->b);
    $this->get(route('school.students.show', $this->studentA->id))->assertNotFound();
    $this->get(route('school.students.register_applicant', $this->applicantA->id))->assertNotFound();
});

test('isolation: B\'s identity check shows A\'s learner only as a masked candidate, never A\'s record, guardian or custom values', function () {
    $check = Learners::check($this->b, $this->registrarB, Learners::input());
    $shown = json_encode($check);

    expect($check->candidates)->toHaveCount(1)
        ->and($check->ownRecords)->toBe([])
        ->and($shown)->not->toContain('Comfort')->not->toContain($this->studentA->learner_id)->not->toContain($this->studentA->student_id)
        ->not->toContain($this->studentA->id)->not->toContain('0777000111')->not->toContain('Red Light')->not->toContain('2014-03-11');
});

test('isolation: an identity check or candidate reference of school A cannot be used by school B', function () {
    $checkA = Learners::check($this->a, $this->registrarA, Learners::input(['first_name' => 'Comfort', 'middle_name' => null]));
    $checkB = Learners::check($this->b, $this->registrarB, Learners::input());
    $referenceFromA = array_key_first(IdentityMatchRequest::query()->findOrFail($checkA->requestId)->candidates ?? []) ?? str_repeat('a', 40);

    Identities::in($this->b, function () use ($checkA, $checkB, $referenceFromA) {
        // A's request id in B: not found.
        expect(fn () => app(Registration::class)->register($this->registrarB, Learners::input(['middle_name' => null]), $checkA->requestId, null))->toThrow(LearnerIdentityRefused::class, 'was not found')
            // A's candidate reference inside B's request: not one of B's candidates.
            ->and(fn () => app(Registration::class)->register($this->registrarB, Learners::input(), $checkB->requestId,
                new ReuseDecision($referenceFromA, VerificationMethod::VerifiableDocument, 'Report card seen', true)))->toThrow(LearnerIdentityRefused::class);
    });
});

test('isolation: B cannot attach an external identifier to a learner registered only at A', function () {
    Identities::in($this->b, function () {
        expect(fn () => app(LearnerIdentityService::class)->recordExternalId(Learners::registrar($this->b), $this->studentA->learner_id, 'Ministry of Education', 'MOE-2026-001', 'seen_document'))
            ->toThrow(LearnerIdentityRefused::class)
            ->and(LearnerExternalId::query()->count())->toBe(0);
    });
});

test('isolation: B cannot request a correction or duplicate review for a learner registered only at A', function () {
    Identities::in($this->b, function () {
        $changes = app(IdentityChanges::class);
        expect(fn () => $changes->requestCorrection($this->registrarB, $this->studentA->learner_id, ['date_of_birth' => '2014-03-12'], 'Probe of another school', 'None'))
            ->toThrow(StudentRefused::class)
            ->and(fn () => $changes->requestDuplicateReview($this->registrarB, $this->studentA->learner_id, null, 'Probe of another school', 'None'))
            ->toThrow(StudentRefused::class);
    });
    expect(IdentityCorrection::query()->count())->toBe(0);
});

test('isolation: the relink job carries its school and changes only that school\'s records', function () {
    // The job follows the central registry (review C16-8). Both schools' registrations are moved centrally to a third
    // identity; a job carrying A re-links A's reference only. If it ever ran against B, B's reference would change too,
    // so the B assertion can fail (review S16-11).
    $studentB = Learners::register($this->b, $this->registrarB, Learners::input(['first_name' => 'Jallah', 'last_name' => 'Sumo', 'date_of_birth' => '2012-01-20']));
    $third = Learners::register($this->a, $this->registrarA, Learners::input(['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2011-07-02']));
    $thirdId = Learner::query()->where('learner_id', $third->learner_id)->value('id');
    LearnerRegistration::query()->whereIn('student_id', [$this->studentA->student_id, $studentB->student_id])->update(['learner_id' => $thirdId]);

    dispatch((new RelinkLearnerReference([$this->studentA->student_id, $studentB->student_id], $third->learner_id, 'evt-test', 'merge'))->forTenant($this->a));

    expect(Identities::in($this->a, fn () => Student::query()->findOrFail($this->studentA->id)->learner_id))->toBe($third->learner_id)
        ->and(Identities::in($this->b, fn () => Student::query()->findOrFail($studentB->id)->learner_id))->toBe($studentB->learner_id)
        ->and($studentB->learner_id)->not->toBe($third->learner_id);
});

test('isolation: the admissions page of B lists none of A\'s applications', function () {
    Identities::in($this->b, function () {
        Livewire::actingAs(Learners::registrar($this->b), 'school');
        Livewire::test(AdmissionsPage::class)->assertDontSee('Flomo');
    });
});

test('isolation: B cannot probe A\'s learner with A\'s Learner ID, Student ID or external identifier alone (S16-1)', function () {
    Identities::in($this->a, fn () => app(LearnerIdentityService::class)->recordExternalId($this->registrarA, $this->studentA->learner_id, 'Ministry of Education', 'MOE-2026-001', 'seen_document'));
    $stranger = ['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2010-01-01'];

    foreach ([
        ['learner_id' => $this->studentA->learner_id],
        ['previous_school' => ['school_name' => 'Old school', 'student_id' => $this->studentA->student_id]],
        ['external_ids' => [['authority' => 'Ministry of Education', 'number' => 'MOE-2026-001']]],
    ] as $probe) {
        $check = Learners::check($this->b, $this->registrarB, Learners::input($probe + $stranger));
        expect($check->candidates)->toBe([]);
    }
});
