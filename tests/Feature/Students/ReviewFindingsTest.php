<?php

declare(strict_types=1);

use App\Modules\Admissions\Actions\Admissions;
use App\Modules\Admissions\Livewire\AdmissionsPage;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\LearnerIdentity\Changes\IdentityChanges;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Jobs\RelinkLearnerReference;
use App\Modules\LearnerIdentity\Livewire\IdentityReviewPage;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Models\LearnerStatus;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\Students\Actions\CentralRegistrationSync;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentLifecycle;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\Jobs\SyncCentralRegistration;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Support\Issuance\IssuanceHold;
use App\Support\Security\SecurityAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 review findings (docs/evidence/PROMPT_16/REVIEW_RESOLUTION.md): one regression test per fixed finding of
// the code review (C16-*), the security review (S16-*) and the architecture review (F16-*).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Learners::school('p16-rf-a');
    $this->b = Learners::school('p16-rf-b');
    $this->registrarA = Learners::registrar($this->a);
    $this->registrarB = Learners::registrar($this->b);
    $this->original = Learners::register($this->a, $this->registrarA);
});

function p16rfAudit(): Builder
{
    return DB::connection('central')->table('audit_events');
}

/** A second identity for the same child at B, then a proposed merge of it into the original. */
function p16rfMerge(object $t, ?IdentityReviewItem &$item = null): array
{
    $check = Learners::check($t->b, $t->registrarB, Learners::input());
    $duplicate = Identities::in($t->b, fn () => app(Registration::class)->register($t->registrarB, Learners::input(), $check->requestId, null));
    $item = IdentityReviewItem::query()->where('status', IdentityReviewItem::OPEN)->firstOrFail();
    $maker = Learners::reviewer();
    $checker = Learners::reviewer();
    $merge = app(IdentityChanges::class)->proposeMerge($maker, $t->original->learner_id, $duplicate->learner_id, 'Same learner: transfer letter', 'Transfer letter TR-2026-114', $item);

    return [$merge, $maker, $checker, $duplicate];
}

test('F16-2 / S16-5: a retry of the same identity check with edited details is refused and gives the Learner ID to no one else', function () {
    $input = Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']);
    $check = Learners::check($this->a, $this->registrarA, $input);
    $first = Identities::in($this->a, fn () => app(LearnerIdentityService::class)->reserve($this->registrarA, $check->requestId, $input->matchFields(), null, 2026));

    $other = Learners::input(['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2013-08-30']);
    expect(fn () => Identities::in($this->a, fn () => app(LearnerIdentityService::class)->reserve($this->registrarA, $check->requestId, $other->matchFields(), null, 2026)))
        ->toThrow(LearnerIdentityRefused::class, 'The details changed');

    // The same details still return the same reservation (idempotent retry).
    $again = Identities::in($this->a, fn () => app(LearnerIdentityService::class)->reserve($this->registrarA, $check->requestId, $input->matchFields(), null, 2026));
    expect($again->learnerId)->toBe($first->learnerId)->and($again->registrationId)->toBe($first->registrationId);
});

test('C16-1 / S16-2: when executing fails after the approval step, nothing is kept and the change can still be decided', function () {
    [$merge, , $checker, $duplicate] = p16rfMerge($this);

    // The other identity stops being active between the proposal and the approval (a race).
    Learner::query()->where('learner_id', $duplicate->learner_id)->update(['status' => LearnerStatus::Retired->value]);
    expect(fn () => app(IdentityChanges::class)->approve($checker, $merge, 'Checked the letter'))->toThrow(LearnerIdentityRefused::class, 'still be active');

    $approval = CentralApprovalRequest::query()->findOrFail($merge->approval_request_id);
    expect($merge->refresh()->status)->toBe(IdentityCorrection::PROPOSED)
        ->and($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->decisions()->count())->toBe(0)
        ->and($approval->executed_at)->toBeNull();

    // Not stuck: it can be rejected, and the review item is open again.
    app(IdentityChanges::class)->reject($checker, $merge, 'The other record was retired');
    expect($merge->refresh()->status)->toBe(IdentityCorrection::REJECTED)
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Rejected)
        ->and(IdentityReviewItem::query()->where('status', IdentityReviewItem::OPEN)->count())->toBe(1);
});

test('C16-1: the proposer is still refused, and the refusal stays in the audit log', function () {
    $alerts = new class implements SecurityAlerts
    {
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $alerts);
    [$merge, $maker] = p16rfMerge($this);

    expect(fn () => app(IdentityChanges::class)->approve($maker, $merge, 'Approving my own'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(IdentityChanges::class)->reject($maker, $merge, 'Rejecting my own'))->toThrow(AuthorizationException::class)
        ->and(p16rfAudit()->where('action', 'approval.self_approval_refused')->count())->toBe(2)
        ->and($alerts->raised)->toContain('security.self_approval_attempt')
        ->and($merge->refresh()->status)->toBe(IdentityCorrection::PROPOSED);
});

test('C16-2: an expired change is closed, its review item reopens, and the identities can be changed again', function () {
    [$merge, $maker, $checker, $duplicate] = p16rfMerge($this, $item);
    $this->travel((int) config('alt.authorization.approval_ttl_hours') + 1)->hours();

    expect(fn () => app(IdentityChanges::class)->approve($checker, $merge, 'Late approval'))->toThrow(LearnerIdentityRefused::class);
    expect($merge->refresh()->status)->toBe(IdentityCorrection::EXPIRED)
        ->and(CentralApprovalRequest::query()->findOrFail($merge->approval_request_id)->status)->toBe(ApprovalStatus::Expired)
        ->and($item->refresh()->status)->toBe(IdentityReviewItem::OPEN)
        ->and(p16rfAudit()->where('action', 'learner_identity.change_expired')->count())->toBe(1);

    $again = app(IdentityChanges::class)->proposeMerge($maker, $this->original->learner_id, $duplicate->learner_id, 'Proposed again', 'Transfer letter TR-2026-114', $item->refresh());
    app(IdentityChanges::class)->approve($checker, $again, 'Checked the letter');
    expect($again->refresh()->status)->toBe(IdentityCorrection::EXECUTED);
});

test('C16-2: the proposer can withdraw a change; nobody else can', function () {
    [$merge, $maker, $checker] = p16rfMerge($this, $item);

    expect(fn () => app(IdentityChanges::class)->withdraw($checker, $merge, 'Not mine'))->toThrow(AuthorizationException::class);
    app(IdentityChanges::class)->withdraw($maker, $merge, 'Wrong survivor chosen');

    expect($merge->refresh()->status)->toBe(IdentityCorrection::WITHDRAWN)
        ->and(CentralApprovalRequest::query()->findOrFail($merge->approval_request_id)->status)->toBe(ApprovalStatus::Cancelled)
        ->and($item->refresh()->status)->toBe(IdentityReviewItem::OPEN);
});

test('C16-4: a retry completes a central registration left pending by an earlier failure', function () {
    $input = Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']);
    $check = Learners::check($this->a, $this->registrarA, $input);
    $student = Identities::in($this->a, fn () => app(Registration::class)->register($this->registrarA, $input, $check->requestId, null));
    // As if the central step had failed after the school commit.
    LearnerRegistration::query()->where('registration_key', $check->requestId)->update(['status' => LearnerRegistration::PENDING, 'student_id' => null]);

    $again = Identities::in($this->a, fn () => app(Registration::class)->register($this->registrarA, $input, $check->requestId, null));

    $registration = LearnerRegistration::query()->where('registration_key', $check->requestId)->firstOrFail();
    expect($again->id)->toBe($student->id)
        ->and($registration->status)->toBe(LearnerRegistration::ACTIVE)
        ->and($registration->student_id)->toBe($student->student_id);
});

test('C16-9: the central registration follows withdrawal and return, and a central failure queues a retry that converges', function () {
    $lifecycle = fn () => app(StudentLifecycle::class);
    $registration = fn () => LearnerRegistration::query()->where('student_id', $this->original->student_id)->firstOrFail();

    Identities::in($this->a, fn () => $lifecycle()->manual($this->registrarA, $this->original, StudentStatus::Withdrawn, 'Family moved to Gbarnga', '2026-11-02'));
    expect($registration()->status)->toBe(LearnerRegistration::DEPARTED)
        ->and($registration()->departed_on->toDateString())->toBe('2026-11-02');

    // The central database "fails": the registration cannot be found. The school's change stands; a retry is queued.
    Queue::fake();
    $key = $registration()->registration_key;
    LearnerRegistration::query()->whereKey($registration()->id)->update(['registration_key' => '01JZZZZZZZZZZZZZZZZZZZZZZZ']);
    Identities::in($this->a, fn () => $lifecycle()->manual($this->registrarA, $this->original->refresh(), StudentStatus::ReEnrolled, 'Family is back in Monrovia'));
    expect(Identities::in($this->a, fn () => Student::query()->findOrFail($this->original->id)->status))->toBe(StudentStatus::ReEnrolled);
    Queue::assertPushed(SyncCentralRegistration::class, fn (SyncCentralRegistration $job) => $job->studentId === $this->original->id);

    // The retry runs once the central database is back, and converges on the school's CURRENT state.
    LearnerRegistration::query()->where('student_id', $this->original->student_id)->update(['registration_key' => $key]);
    Identities::in($this->a, fn () => (new SyncCentralRegistration($this->original->id))->handle(app(CentralRegistrationSync::class)));
    expect($registration()->status)->toBe(LearnerRegistration::ACTIVE)->and($registration()->departed_on)->toBeNull();
});

test('C16-5: one accepted application gives one student, even if the earlier check read stale data', function () {
    Features::enable($this->a, ...Academic::FEATURES);
    Identities::in($this->a, function () {
        $admissions = app(Admissions::class);
        $applicant = $admissions->receive($this->registrarA, ['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14', 'sex' => 'female']);
        $admissions->move($this->registrarA, $applicant, ApplicantStatus::UnderReview);
        $admissions->move($this->registrarA, $applicant, ApplicantStatus::Offered, 'Grade 5, start 6 January 2027');
        $admissions->move($this->registrarA, $applicant, ApplicantStatus::Accepted);
        $input = RegistrationInput::fromArray($admissions->registrationDraft($this->registrarA, $applicant) + ['admitted_on' => '2026-12-01']);
        $first = app(Registration::class)->register($this->registrarA, $input, app(Registration::class)->check($this->registrarA, $input)->requestId, null);

        // A second registration whose check ran before the first committed: the stored link is not visible to it.
        Applicant::query()->whereKey($applicant->id)->update(['registered_student_id' => null]);
        $again = app(Registration::class)->check($this->registrarA, $input);
        expect(fn () => app(Registration::class)->register($this->registrarA, $input, $again->requestId, null))->toThrow(QueryException::class)
            ->and(Student::query()->where('applicant_id', $applicant->id)->pluck('id')->all())->toBe([$first->id]);
    });
});

test('C16-6: the student page offers and accepts only the manual status changes; workflow statuses are refused', function () {
    Identities::in($this->a, function () {
        expect(fn () => app(StudentLifecycle::class)->manual($this->registrarA, $this->original, StudentStatus::Promoted, 'End of year'))
            ->toThrow(StudentRefused::class, 'its own workflow')
            ->and(fn () => app(StudentLifecycle::class)->manual($this->registrarA, $this->original, StudentStatus::TransferredOut, 'Transfer'))
            ->toThrow(StudentRefused::class, 'its own workflow');
        Livewire::actingAs($this->registrarA, 'school');
        Livewire::test(StudentPage::class, ['student' => $this->original->id])
            // Enrolled comes with a class placement on the Enrolment page since Prompt 17 (code review C17-3).
            ->assertViewHas('nextStatuses', fn (array $s) => array_keys($s) === ['withdrawn'])
            ->set('status_to', 'enrolled')->set('status_reason', 'Placed by hand')->call('changeStatus')
            ->assertHasErrors()
            ->set('status_to', 'transferred_out')->set('status_reason', 'Moving away')->call('changeStatus')
            ->assertHasErrors();
        expect(Student::query()->findOrFail($this->original->id)->status)->toBe(StudentStatus::Registered);
    });
});

test('C16-8 / S16-7: a registration still pending when its identity is merged is re-linked when the school record completes', function () {
    Queue::fake();
    [$merge, , $checker, $duplicate] = p16rfMerge($this);
    // B's registration is moved to the survivor by the merge; the school still holds the merged Learner ID.
    app(IdentityChanges::class)->approve($checker, $merge, 'Checked the letter');
    Queue::assertPushed(RelinkLearnerReference::class);

    Queue::fake();
    Identities::in($this->b, fn () => app(CentralRegistrationSync::class)->now($duplicate->refresh()));
    Queue::assertPushed(RelinkLearnerReference::class,
        fn ($job) => $job->studentIds === [$duplicate->student_id] && $job->toLearnerId === $this->original->learner_id);
});

test('S16-1 / F16-6: an identifier alone reveals no learner; a matching birth date or family name is needed, and probing raises an alert', function () {
    $alerts = new class implements SecurityAlerts
    {
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $alerts);
    config(['alt.learner_identity.uncorroborated_identifiers_per_user_per_day' => 2]);

    $probe = fn (string $learnerId) => Learners::check($this->b, $this->registrarB,
        Learners::input(['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2010-01-01', 'learner_id' => $learnerId]));

    expect($probe($this->original->learner_id)->candidates)->toBe([])
        ->and(json_decode((string) p16rfAudit()->where('action', 'learner_identity.match')->orderByDesc('occurred_at')->orderByDesc('id')->value('after'), true)['uncorroborated_identifiers'])->toBe(1)
        ->and($alerts->raised)->toBe([]);
    $probe($this->original->learner_id);
    expect($alerts->raised)->toBe(['security.learner_identity_probe']);

    // The real learner with the Learner ID and a matching birth date is still found.
    $real = Learners::check($this->b, $this->registrarB, Learners::input(['first_name' => 'Comfort', 'last_name' => 'Kollie-Doe', 'learner_id' => $this->original->learner_id]));
    expect($real->candidates)->toHaveCount(1);
});

test('S16-3: a registration still pending gives the school no standing for requests or external identifiers', function () {
    $input = Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']);
    $check = Learners::check($this->b, $this->registrarB, $input);
    $pending = Identities::in($this->b, fn () => app(LearnerIdentityService::class)->reserve($this->registrarB, $check->requestId, $input->matchFields(), null, 2026));

    Identities::in($this->b, function () use ($pending) {
        expect(fn () => app(IdentityChanges::class)->requestCorrection($this->registrarB, $pending->learnerId, ['date_of_birth' => '2015-02-15'], 'Wrong birth date', 'Birth certificate'))
            ->toThrow(StudentRefused::class)
            ->and(fn () => app(LearnerIdentityService::class)->recordExternalId($this->registrarB, $pending->learnerId, 'Ministry of Education', 'MOE-2026-777', 'seen_document'))
            ->toThrow(LearnerIdentityRefused::class);
    });
});

test('S16-4: requests to AfroLandTech are rate-limited per user, and an external identifier owned by another learner is refused with an audit record', function () {
    config(['alt.learner_identity.school_requests_per_user_per_hour' => 2]);
    Identities::in($this->a, function () {
        $service = app(LearnerIdentityService::class);
        $service->recordExternalId($this->registrarA, $this->original->learner_id, 'Ministry of Education', 'MOE-2026-001', 'seen_document');
        $other = Learners::register($this->a, $this->registrarA, Learners::input(['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2013-08-30']));
        expect(fn () => $service->recordExternalId($this->registrarA, $other->learner_id, 'Ministry of Education', 'MOE-2026-001', 'seen_document'))
            ->toThrow(LearnerIdentityRefused::class, 'another learner')
            ->and(p16rfAudit()->where('action', 'learner_identity.external_id_refused')->count())->toBe(1)
            ->and(fn () => $service->recordExternalId($this->registrarA, $other->learner_id, 'Ministry of Education', 'MOE-2026-002', 'seen_document'))
            ->toThrow(LearnerIdentityRefused::class, 'Too many')
            ->and(p16rfAudit()->where('action', 'learner_identity.school_request_rate_limited')->whereNotNull('actor_id')->count())->toBe(1);
    });
});

test('F16-5: a registration refused by an issuance hold spends no Learner ID and leaves no pending registration', function () {
    $hold = new IssuanceHold;
    $hold->forceFill(['reason' => 'Restored from central backup (test)', 'placed_at' => now('UTC')])->save();
    $before = (int) DB::connection('central')->table('code_counters')->where('scope_type', 'learner_network')->value('next_value');
    $input = Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']);
    $check = Learners::check($this->a, $this->registrarA, $input);

    expect(fn () => Identities::in($this->a, fn () => app(Registration::class)->register($this->registrarA, $input, $check->requestId, null)))
        ->toThrow(StudentRefused::class, 'paused after a restore')
        ->and((int) DB::connection('central')->table('code_counters')->where('scope_type', 'learner_network')->value('next_value'))->toBe($before)
        ->and(LearnerRegistration::query()->where('registration_key', $check->requestId)->exists())->toBeFalse();
});

test('F16-10: a school change to the legal name or date of birth files a correction request for AfroLandTech; a preferred name does not', function () {
    Identities::in($this->a, function () {
        app(Students::class)->updateDetails($this->registrarA, $this->original, ['first_name' => 'Comfort', 'middle_name' => 'Wleh', 'last_name' => 'Kollie', 'preferred_name' => 'Comfy', 'date_of_birth' => '2014-03-11', 'sex' => 'female']);
    });
    expect(IdentityCorrection::query()->count())->toBe(0);

    Identities::in($this->a, function () {
        app(Students::class)->updateDetails($this->registrarA, $this->original->refresh(), ['first_name' => 'Comfort', 'middle_name' => 'Wleh', 'last_name' => 'Kollie', 'date_of_birth' => '2014-03-12', 'sex' => 'female']);
    });
    $request = IdentityCorrection::query()->sole();
    expect($request->status)->toBe(IdentityCorrection::REQUESTED)
        ->and($request->after)->toBe(['date_of_birth' => '2014-03-12'])
        ->and(Learner::query()->where('learner_id', $this->original->learner_id)->value('date_of_birth')->toDateString())->toBe('2014-03-11');
});

test('S16-6: a photo declaring more than 4,000 pixels on a side is refused before it is decoded', function () {
    $image = imagecreatetruecolor(4001, 1);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    Identities::in($this->a, function () use ($png) {
        expect(fn () => app(Students::class)->setPhoto($this->registrarA, $this->original, $png, 'png'))->toThrow(StudentRefused::class)
            ->and(Student::query()->findOrFail($this->original->id)->photo_file_id)->toBeNull();
    });
});

test('S16-9: opening the platform review page records a sensitive-read audit with identity ids only', function () {
    p16rfMerge($this);
    Livewire::actingAs(Learners::reviewer(), 'platform');
    Livewire::test(IdentityReviewPage::class)->assertOk();

    $row = p16rfAudit()->where('action', 'learner_identity.review_viewed')->orderByDesc('occurred_at')->first();
    expect($row)->not->toBeNull()
        ->and(json_encode($row))->not->toContain('Comfort')->not->toContain('Kollie')
        ->and(json_decode((string) $row->after, true)['learners'])->toContain(Learner::query()->where('learner_id', $this->original->learner_id)->value('id'));
});

test('F16-9: Admissions follows its feature state: read-only allows reading but refuses writes; inactive refuses both', function () {
    Features::enable($this->a, ...Academic::FEATURES);
    $applicant = Identities::in($this->a, fn () => app(Admissions::class)->receive($this->registrarA, ['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2015-02-14']));
    $set = function (FeatureState $state) {
        TenantFeatureState::query()->where('tenant_id', $this->a->id)->where('feature_key', 'admissions')->update(['state' => $state->value]);
        Features::changed();
    };

    $set(FeatureState::ReadOnly);
    Identities::in($this->a, function () use ($applicant) {
        expect(app(StudentAuthority::class)->allows($this->registrarA, StudentAuthority::ADMISSIONS))->toBeTrue()
            ->and(fn () => app(Admissions::class)->receive($this->registrarA, ['first_name' => 'Musu', 'last_name' => 'Kpoto', 'date_of_birth' => '2013-08-30']))->toThrow(AuthorizationException::class)
            ->and(fn () => app(Admissions::class)->move($this->registrarA, $applicant, ApplicantStatus::UnderReview))->toThrow(AuthorizationException::class);
    });

    $set(FeatureState::Inactive);
    Identities::in($this->a, function () {
        expect(app(StudentAuthority::class)->allows($this->registrarA, StudentAuthority::ADMISSIONS))->toBeFalse();
        Livewire::actingAs($this->registrarA, 'school');
        Livewire::test(AdmissionsPage::class)->assertForbidden();
    });
    expect(Identities::in($this->a, fn () => Applicant::query()->count()))->toBe(1);
});

test('F16-9 / Q-148: under the current catalog, Admissions cannot be activated before Website through the real activation service', function () {
    Features::catalog();
    Features::release(ReleaseStatus::Pilot, 'admissions');
    $admin = Features::platformUser(['features.activate', 'plans.manage']);

    $school = Features::sampleSchool('p16-rf-q148');
    $refusal = null;
    try {
        Features::activate($admin, $school, 'admissions');
    } catch (Throwable $e) {
        $refusal = $e;
    }

    expect($refusal?->getMessage())->toContain('Activate these first')
        ->and(TenantFeatureState::query()->where('tenant_id', $school->id)->where('feature_key', 'admissions')->value('state'))->not->toBe(FeatureState::Active->value);
});
