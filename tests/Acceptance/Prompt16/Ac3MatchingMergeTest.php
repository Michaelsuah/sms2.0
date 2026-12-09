<?php

declare(strict_types=1);

use App\Modules\LearnerIdentity\Changes\IdentityChanges;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Matching\MatchStrength;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityMergeEvent;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Models\LearnerStatus;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\LearnerIdentity\Service\ReuseDecision;
use App\Modules\LearnerIdentity\Service\VerificationMethod;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\Students;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentIdentifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC3 (§10.2.2 C/G, D-60 row 3; LID-02, LID-04): duplicate detection never merges automatically; an existing
// Learner ID is reused only after positive verification; merges and unmerges are maker-checker (a second holder of
// learner_identity.manage approves) and an unmerge restores exactly what the merge moved.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Learners::school('p16-ac3-a');
    $this->b = Learners::school('p16-ac3-b');
    $this->registrarA = Learners::registrar($this->a);
    $this->registrarB = Learners::registrar($this->b);
    $this->original = Learners::register($this->a, $this->registrarA);
});

test('AC3: the same name and date of birth at another school is shown as a POSSIBLE match, and saying "new learner" creates a new identity, flagged for review, never merged', function () {
    $check = Learners::check($this->b, $this->registrarB, Learners::input());

    expect($check->candidates)->toHaveCount(1)
        ->and($check->candidates[0]->strength)->toBe(MatchStrength::Possible);

    $student = Identities::in($this->b, fn () => app(Registration::class)->register($this->registrarB, Learners::input(), $check->requestId, null));

    expect($student->learner_id)->not->toBe($this->original->learner_id)
        ->and(Learner::query()->count())->toBe(2)
        ->and(Learner::query()->where('status', LearnerStatus::Active)->count())->toBe(2)
        ->and(IdentityMergeEvent::query()->count())->toBe(0)
        ->and(IdentityReviewItem::query()->where('status', IdentityReviewItem::OPEN)->count())->toBe(1);
});

test('AC3: similar details never auto-merge, even for a sounds-alike name or the same date of birth', function () {
    foreach ([['last_name' => 'Kolie'], ['first_name' => 'Komfort'], ['first_name' => 'Wleh', 'last_name' => 'Kollie']] as $i => $changes) {
        Learners::register($this->b, $this->registrarB, Learners::input($changes));
    }

    expect(Learner::query()->count())->toBe(4)
        ->and(Learner::query()->where('status', '!=', LearnerStatus::Active)->count())->toBe(0)
        ->and(IdentityMergeEvent::query()->count())->toBe(0)
        ->and(LearnerRegistration::query()->where('learner_id', Learner::query()->where('learner_id', $this->original->learner_id)->value('id'))->count())->toBe(1);
});

test('AC3: the candidate list is masked: first and family initials, birth year and recent school only, never full name, date or Learner ID', function () {
    $check = Learners::check($this->b, $this->registrarB, Learners::input());
    $shown = json_encode($check->candidates);

    expect($check->candidates[0]->initials)->toBe('C. K.')
        ->and($check->candidates[0]->birthYear)->toBe(2014)
        ->and($shown)->not->toContain('Comfort')->not->toContain('2014-03-11')->not->toContain($this->original->learner_id)
        ->not->toContain($this->original->student_id)->not->toContain('0777000111');
});

test('AC3: positive verification (the family presents the Learner ID) reuses the same Learner ID; no new number is used', function () {
    $input = Learners::input(['learner_id' => strtolower($this->original->learner_id)]);
    $check = Learners::check($this->b, $this->registrarB, $input);
    expect($check->candidates[0]->strength)->toBe(MatchStrength::Reference);

    $student = Learners::registerReusing($this->b, $this->registrarB, $input, $check, VerificationMethod::LearnerIdPresented);

    expect($student->learner_id)->toBe($this->original->learner_id)
        ->and(Learner::query()->count())->toBe(1)
        ->and(LearnerRegistration::query()->where('status', LearnerRegistration::ACTIVE)->count())->toBe(2)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->b->id)->value('verification_method'))->toBe('learner_id_presented')
        ->and(IdentityReviewItem::query()->count())->toBe(0);
});

test('AC3: reuse is refused without the confirmation, without saying what was checked, or for a reference not offered by this check', function () {
    $check = Learners::check($this->b, $this->registrarB, Learners::input());
    $reuse = fn (string $reference, bool $confirmed, string $note) => fn () => Identities::in($this->b, fn () => app(Registration::class)->register($this->registrarB, Learners::input(), $check->requestId,
        new ReuseDecision($reference, VerificationMethod::VerifiableDocument, $note, $confirmed)));

    expect($reuse($check->candidates[0]->reference, false, 'Report card 2025 seen'))->toThrow(LearnerIdentityRefused::class)
        ->and($reuse($check->candidates[0]->reference, true, ''))->toThrow(LearnerIdentityRefused::class)
        ->and($reuse(str_repeat('x', 40), true, 'Report card 2025 seen'))->toThrow(LearnerIdentityRefused::class)
        ->and(Learner::query()->count())->toBe(1);
});

test('AC3: a presented Learner ID that does not belong to the candidate is refused', function () {
    $other = Learners::register($this->a, $this->registrarA, Learners::input(['first_name' => 'Garmai', 'last_name' => 'Flomo', 'date_of_birth' => '2013-07-02']));
    // The family shows Garmai's Learner ID, but the details are Comfort's: the candidate list has both, and choosing
    // Comfort's record with "Learner ID presented" is refused because the shown ID is not hers.
    $input = Learners::input(['learner_id' => $other->learner_id]);
    $check = Learners::check($this->b, $this->registrarB, $input);
    $comfort = collect($check->candidates)->first(fn ($c) => $c->strength === MatchStrength::Possible);

    expect($comfort)->not->toBeNull()
        ->and(fn () => Identities::in($this->b, fn () => app(Registration::class)->register($this->registrarB, $input, $check->requestId,
            new ReuseDecision($comfort->reference, VerificationMethod::LearnerIdPresented, 'Card shown', true, $other->learner_id))))->toThrow(LearnerIdentityRefused::class);
});

test('AC3 merge/unmerge round trip: maker proposes, checker approves; the school record follows; the unmerge restores both identities', function () {
    $duplicate = Identities::in($this->b, function () {
        $check = app(Registration::class)->check($this->registrarB, Learners::input());

        return app(Registration::class)->register($this->registrarB, Learners::input(), $check->requestId, null);
    });
    $maker = Learners::reviewer();
    $checker = Learners::reviewer();
    $changes = app(IdentityChanges::class);
    $item = IdentityReviewItem::query()->firstOrFail();

    $merge = $changes->proposeMerge($maker, $this->original->learner_id, $duplicate->learner_id, 'Same learner: transfer letter from school A', 'Transfer letter TR-2026-114', $item);
    expect($merge->status)->toBe(IdentityCorrection::PROPOSED)
        ->and(Learner::query()->where('learner_id', $duplicate->learner_id)->value('status'))->toBe(LearnerStatus::Active);

    $changes->approve($checker, $merge, 'Checked the letter');

    $mergedLearner = Learner::query()->where('learner_id', $duplicate->learner_id)->firstOrFail();
    expect($merge->refresh()->status)->toBe(IdentityCorrection::EXECUTED)
        ->and($mergedLearner->status)->toBe(LearnerStatus::Merged)
        // The merged number is kept (never reused) and still resolves, to the survivor.
        ->and(app(LearnerIdentityService::class)->current($duplicate->learner_id))->toBe($this->original->learner_id)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->b->id)->value('learner_id'))->toBe(Learner::query()->where('learner_id', $this->original->learner_id)->value('id'))
        ->and($item->refresh()->status)->toBe(IdentityReviewItem::MERGED);
    // School B's stored reference is relinked by the tenant-aware job (queue is sync in tests); its Student ID is unchanged.
    Identities::in($this->b, function () use ($duplicate) {
        $student = Student::query()->findOrFail($duplicate->id);
        expect($student->learner_id)->toBe($this->original->learner_id)
            ->and($student->student_id)->toBe($duplicate->student_id)
            ->and(StudentIdentifier::query()->where('student_id', $student->id)->where('kind', 'learner_id')->count())->toBe(2);
    });

    $event = IdentityMergeEvent::query()->where('kind', 'merge')->firstOrFail();
    $unmerge = $changes->proposeUnmerge($checker, $event, 'The letter was for a different learner', 'Call with school A head teacher');
    $changes->approve($maker, $unmerge, 'Agreed after the call');

    expect(Learner::query()->where('learner_id', $duplicate->learner_id)->value('status'))->toBe(LearnerStatus::Active)
        ->and(app(LearnerIdentityService::class)->current($duplicate->learner_id))->toBe($duplicate->learner_id)
        ->and(LearnerRegistration::query()->where('tenant_id', $this->b->id)->value('learner_id'))->toBe($mergedLearner->id)
        ->and(IdentityMergeEvent::query()->pluck('kind')->sort()->values()->all())->toBe(['merge', 'unmerge'])
        ->and(fn () => $changes->proposeUnmerge($checker, $event, 'Again', 'Again'))->toThrow(LearnerIdentityRefused::class);
    Identities::in($this->b, fn () => expect(Student::query()->findOrFail($duplicate->id)->learner_id)->toBe($duplicate->learner_id));
});

test('AC3 maker-checker: the proposer can never approve; a reviewer-only account, a school account and a governance account cannot propose or approve', function () {
    $duplicate = Learners::register($this->b, $this->registrarB, Learners::input(['first_name' => 'Komfort']));
    $maker = Learners::reviewer();
    $changes = app(IdentityChanges::class);
    $merge = $changes->proposeMerge($maker, $this->original->learner_id, $duplicate->learner_id, 'Looks like the same learner', 'Birth certificate BC-2014-5531');

    $reviewOnly = Features::platformUser(['learner_identity.review']);
    $governance = Identities::central('governance');

    expect(fn () => $changes->approve($maker, $merge, 'Approving my own'))->toThrow(AuthorizationException::class)
        ->and(fn () => $changes->approve($reviewOnly, $merge, 'Not mine to approve'))->toThrow(AuthorizationException::class)
        ->and(fn () => $changes->approve($governance, $merge, 'Governance'))->toThrow(AuthorizationException::class)
        ->and(fn () => $changes->approve($this->registrarA, $merge, 'School'))->toThrow(AuthorizationException::class)
        ->and(fn () => $changes->proposeMerge($this->registrarA, $this->original->learner_id, $duplicate->learner_id, 'School merge', 'x'))->toThrow(AuthorizationException::class)
        ->and(Learner::query()->where('status', LearnerStatus::Merged)->count())->toBe(0)
        ->and($merge->refresh()->status)->toBe(IdentityCorrection::PROPOSED);
});

test('AC3 maker-checker: a rejected merge changes nothing and the review item opens again', function () {
    Learners::register($this->b, $this->registrarB);
    $duplicate = Learner::query()->where('learner_id', '!=', $this->original->learner_id)->firstOrFail();
    $item = IdentityReviewItem::query()->firstOrFail();
    $maker = Learners::reviewer();
    $checker = Learners::reviewer();
    $changes = app(IdentityChanges::class);

    $merge = $changes->proposeMerge($maker, $this->original->learner_id, $duplicate->learner_id, 'Same learner?', 'Report card RC-2025-07', $item);
    $changes->reject($checker, $merge, 'Different mothers on the documents');

    expect($merge->refresh()->status)->toBe(IdentityCorrection::REJECTED)
        ->and($item->refresh()->status)->toBe(IdentityReviewItem::OPEN)
        ->and(Learner::query()->where('status', LearnerStatus::Active)->count())->toBe(2)
        ->and(IdentityMergeEvent::query()->count())->toBe(0);
});

test('AC3: a school can only REQUEST a correction; the change happens after a reviewer proposes and a second reviewer approves', function () {
    $requestId = Identities::in($this->a, fn () => app(Students::class)->requestIdentityChange($this->registrarA,
        Student::query()->findOrFail($this->original->id), 'correction', ['date_of_birth' => '2014-03-12'], null, 'Birth date typed wrongly', 'Birth certificate BC-2014-5531'));
    $request = IdentityCorrection::query()->findOrFail($requestId);
    expect($request->status)->toBe(IdentityCorrection::REQUESTED)
        ->and(Learner::query()->value('date_of_birth')->toDateString())->toBe('2014-03-11');

    $maker = Learners::reviewer();
    $checker = Learners::reviewer();
    $proposed = app(IdentityChanges::class)->proposeCorrection($maker, $request);
    app(IdentityChanges::class)->approve($checker, $proposed, 'Certificate checked');

    expect(Learner::query()->value('date_of_birth')->toDateString())->toBe('2014-03-12')
        ->and(Learner::query()->value('learner_id'))->toBe($this->original->learner_id);
});
