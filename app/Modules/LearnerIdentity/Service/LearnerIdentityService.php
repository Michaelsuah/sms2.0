<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Matching\ExternalIdKey;
use App\Modules\LearnerIdentity\Matching\MaskedCandidate;
use App\Modules\LearnerIdentity\Matching\MatchFields;
use App\Modules\LearnerIdentity\Matching\MatchReason;
use App\Modules\LearnerIdentity\Matching\MatchResult;
use App\Modules\LearnerIdentity\Matching\MatchStrength;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\LearnerIdentity\Matching\RegistryMatcher;
use App\Modules\LearnerIdentity\Models\IdentityMatchRequest;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerExternalId;
use App\Modules\LearnerIdentity\Models\LearnerNameVariation;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Models\LearnerStatus;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\Registry\Models\School;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Security\AtomicLimit;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The central Learner Identity Service, cross-tenant service #2 (§9.2.1, §10.2.2 A–E; LID-01, LID-02, LID-04; ADR 0021).
 *
 * It reads the central registry and nothing of another school: the learner_identity cross-tenant read path stays empty
 * (ADR 0021 §2). Every call is made for the school resolved for the request (TEN-03) by one of its registrars, is
 * rate-limited per user and per school, and is audited in the platform log with counts and reason codes only.
 *
 *  - match(): "no likely match" or at most five masked candidates under one-time references (§10.2.2 C).
 *  - reserve(): reuses a Learner ID ONLY on positive verification confirmed by the registrar; otherwise creates a new
 *    one from the locked network sequence and flags every unconfirmed candidate for an identity reviewer.
 *  - reconcile(): the registration history (§10.2.2 A) follows the school's own record as it issues and closes its IDs.
 */
final class LearnerIdentityService
{
    public const REQUEST_TTL_MINUTES = 30;

    public function __construct(
        private readonly RegistryMatcher $matcher,
        private readonly LearnerIdAllocator $allocator,
        private readonly StudentAuthority $authority,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly IdentityReviewNotifier $notifier,
        private readonly SecurityAlerts $alerts,
    ) {}

    public function match(?Identity $actor, MatchFields $fields): MatchResult
    {
        $this->authority->requireRegistration($actor);
        $tenant = $this->tenant();
        $this->throttle($actor->identityId(), $tenant->id, $actor);

        $schoolNames = [];
        $candidates = [];
        $stored = [];
        foreach ($this->matcher->find($fields) as ['learner' => $learner, 'reasons' => $reasons]) {
            $reference = Str::random(40);
            $stored[$reference] = ['learner' => $learner->id, 'reasons' => array_map(fn (MatchReason $r) => $r->value, $reasons)];
            $recent = $learner->registrations()->where('status', '!=', LearnerRegistration::PENDING)->orderByDesc('admitted_on')->orderByDesc('created_at')->first();
            $schoolCode = $recent?->school_code;
            if ($schoolCode !== null && ! array_key_exists($schoolCode, $schoolNames)) {
                $schoolNames[$schoolCode] = School::query()->where('code', $schoolCode)->value('name');
            }
            $strength = $reasons[0]->strength();
            foreach ($reasons as $reason) {
                $strength = $reason->strength() === MatchStrength::Reference ? $reason->strength() : $strength;
            }
            $candidates[] = new MaskedCandidate(
                $reference,
                self::initials($learner),
                $learner->date_of_birth->year,
                $schoolCode === null ? null : (is_string($schoolNames[$schoolCode] ?? null) ? $schoolNames[$schoolCode] : null),
                $strength,
                $reasons,
                $learner->registrations()->where('tenant_id', $tenant->id)->where('status', '!=', LearnerRegistration::PENDING)->exists(),
            );
        }

        $request = new IdentityMatchRequest;
        $request->forceFill([
            'tenant_id' => $tenant->id, 'requested_by' => $actor->identityId(), 'fields_hash' => $fields->hash(), 'candidates' => $stored,
            'expires_at' => CarbonImmutable::now('UTC')->addMinutes(self::REQUEST_TTL_MINUTES), 'created_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $this->audit->record('learner_identity.match', AuditSubject::of('identity_match_request', $request->id), after: [
            'candidates' => count($candidates),
            'reference' => count(array_filter($candidates, fn (MaskedCandidate $c) => $c->strength->value === 'reference')),
            'reasons' => array_values(array_unique(array_merge([], ...array_map(fn (array $c) => $c['reasons'], array_values($stored))))),
            'uncorroborated_identifiers' => $this->matcher->uncorroborated,
        ], domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));
        $this->watchForProbing($actor, $tenant, $this->matcher->uncorroborated);

        return new MatchResult($request->id, $candidates, []);
    }

    /**
     * Gives the registration its Learner ID: the confirmed candidate's (positive verification) or a new one. Idempotent
     * per match request: a retry returns the same Learner ID and registration.
     */
    public function reserve(?Identity $actor, string $requestId, MatchFields $fields, ?ReuseDecision $reuse, int $joinYear): Reservation
    {
        $this->authority->requireRegistration($actor);
        $tenant = $this->tenant();
        $flagged = [];

        $reservation = DB::connection('central')->transaction(function () use ($actor, $tenant, $requestId, $fields, $reuse, $joinYear, &$flagged) {
            /** @var list<string> $candidateIds learner ids to flag for review */
            $candidateIds = [];
            // Lock order (Prompt 16 concurrency test): the match request row FIRST. It always exists, so this is a
            // record lock that serialises retries of the same check. The registration is then read WITHOUT a lock: a
            // locking read of a registration that does not exist yet takes a gap lock, and the later insert into that
            // gap deadlocked against parallel registrations waiting on the network counter.
            $request = IdentityMatchRequest::query()->whereKey($requestId)->lockForUpdate()->first();
            if ($request === null || $request->tenant_id !== $tenant->id) {
                throw new LearnerIdentityRefused('This identity check was not found. Check the learner again.');
            }
            // A retry of the same check must carry the SAME details (review F16-2 / S16-5): otherwise a retry with edited
            // details would hand the first learner's Learner ID to a different child without any verification.
            if (! hash_equals($request->fields_hash, $fields->hash())) {
                throw new LearnerIdentityRefused('The details changed after the identity check. Check the learner again.');
            }
            $existing = LearnerRegistration::query()->where('tenant_id', $tenant->id)->where('registration_key', $requestId)->first();
            if ($existing !== null) {
                if (($existing->verification_method ?? null) !== ($reuse?->method->value)) {
                    throw new LearnerIdentityRefused('This identity check was already used for a different choice. Check the learner again.');
                }
                $learner = Learner::query()->findOrFail($existing->learner_id);

                return new Reservation($existing->id, $learner->learner_id, $existing->verification_method !== null, true, 0);
            }

            if ($request->consumed_at !== null || $request->expires_at->isPast()) {
                throw new LearnerIdentityRefused('This identity check has expired. Check the learner again.');
            }
            if ($reuse !== null) {
                $learner = $this->verifiedCandidate($request, $reuse, $tenant);
                $this->addVariation($learner, $fields, 'registration');
                $this->addExternalIds($learner, $fields, $tenant->id, $candidateIds);
                $action = 'learner_identity.reused';
            } else {
                [$learnerId, $sequence] = $this->allocator->next($joinYear);
                $learner = new Learner;
                $learner->forceFill([
                    'learner_id' => $learnerId, 'sequence' => $sequence, 'join_year' => $joinYear,
                    'first_name' => self::clean($fields->firstName), 'middle_name' => $fields->middleName === null ? null : self::clean($fields->middleName),
                    'last_name' => self::clean($fields->lastName), 'name_key' => $fields->nameKey(), 'surname_key' => $fields->surnameKey(),
                    'date_of_birth' => $fields->dateOfBirth->toDateString(), 'sex' => $fields->sex, 'status' => LearnerStatus::Active,
                ])->save();
                foreach ($fields->variations as $variation) {
                    $this->storeVariation($learner, $variation, 'registration');
                }
                $this->addExternalIds($learner, $fields, $tenant->id, $candidateIds);
                foreach ($request->candidates as $candidate) {
                    $candidateIds[] = $candidate['learner'];
                }
                $action = 'learner_identity.created';
            }

            $registration = new LearnerRegistration;
            $registration->forceFill([
                'learner_id' => $learner->id, 'tenant_id' => $tenant->id, 'school_code' => (string) $tenant->school_code,
                'status' => LearnerRegistration::PENDING, 'registration_key' => $requestId,
                'verification_method' => $reuse?->method->value, 'verification_note' => $reuse === null ? null : mb_substr(trim($reuse->note), 0, 191),
            ])->save();
            $request->forceFill(['consumed_at' => CarbonImmutable::now('UTC')])->save();

            $items = [];
            foreach (array_unique($candidateIds) as $candidateId) {
                if ($candidateId === $learner->id) {
                    continue;
                }
                $reasons = [];
                foreach ($request->candidates as $candidate) {
                    if ($candidate['learner'] === $candidateId) {
                        $reasons = $candidate['reasons'];
                    }
                }
                $item = IdentityReviewItem::query()->firstOrNew(['learner_id' => $learner->id, 'candidate_learner_id' => $candidateId]);
                if (! $item->exists) {
                    $item->forceFill(['reasons' => $reasons === [] ? [MatchReason::ExternalId->value] : $reasons, 'tenant_id' => $tenant->id,
                        'match_request_id' => $request->id, 'status' => IdentityReviewItem::OPEN])->save();
                    $items[] = $item;
                }
            }
            $flagged = $items;

            $this->audit->record($action, $learner, after: ['learner_id' => $learner->learner_id, 'verification' => $reuse?->method->value,
                'flagged_for_review' => count($items)], domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));

            return new Reservation($registration->id, $learner->learner_id, $reuse !== null, false, count($items));
        }, 3); // A deadlock victim is retried whole (nothing is kept from a rolled-back attempt; the number is not spent).

        // Notices go out after the commit and never undo the registration (NOT-01).
        foreach ($flagged as $item) {
            try {
                $this->notifier->possibleDuplicate($item);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $reservation;
    }

    /** Step 3 of ADR 0021 §7: the school has issued its Student ID; the registration becomes active. */
    /**
     * Brings this school's central registration in line with the school's own record (§10.2.2 A; reviews C16-4,
     * C16-9). State-based and idempotent, so a retry, a late queue run or a run out of order converges on the school's
     * CURRENT state: a pending registration becomes active with the issued Student ID; a learner who has left closes
     * it with the departure date; a learner who is back (re-entry keeps the Student ID, §10.2.3) opens it again.
     *
     * Internal: called by the Students module after its own commit and by SyncCentralRegistration. It reads and writes
     * only the RESOLVED school's registration row, found by that school's own registration key; no route or Livewire
     * action reaches it, and it changes no identity data. Returns the registration's current Learner ID.
     */
    public function reconcile(string $registrationKey, string $studentId, int $admissionYear, CarbonImmutable $admittedOn, ?CarbonImmutable $departedOn): string
    {
        $tenant = $this->tenant();

        return DB::connection('central')->transaction(function () use ($tenant, $registrationKey, $studentId, $admissionYear, $admittedOn, $departedOn) {
            $registration = LearnerRegistration::query()->where('tenant_id', $tenant->id)->where('registration_key', $registrationKey)->lockForUpdate()->first()
                ?? throw new LearnerIdentityRefused('The registration was not found.');
            $changes = [];
            if ($registration->status === LearnerRegistration::PENDING) {
                $changes = ['student_id' => $studentId, 'admission_year' => $admissionYear, 'admitted_on' => $admittedOn->toDateString(), 'status' => LearnerRegistration::ACTIVE];
            }
            $status = $changes['status'] ?? $registration->status;
            if ($departedOn !== null && $status === LearnerRegistration::ACTIVE) {
                $changes['status'] = LearnerRegistration::DEPARTED;
                $changes['departed_on'] = $departedOn->toDateString();
            } elseif ($departedOn === null && $status === LearnerRegistration::DEPARTED) {
                $changes['status'] = LearnerRegistration::ACTIVE;
                $changes['departed_on'] = null;
            }
            if ($changes !== []) {
                $registration->forceFill($changes)->save();
            }

            // The Learner ID the registry links this registration to NOW (a merge may have moved it while it was pending).
            return (string) Learner::query()->whereKey($registration->learner_id)->value('learner_id');
        });
    }

    /** Records an external identifier for a learner registered at THIS school (§10.2.2 E). Optional, never required. */
    public function recordExternalId(?Identity $actor, string $learnerId, string $authority, string $number, string $method): void
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        $tenant = $this->tenant();
        if (! array_key_exists($method, LearnerExternalId::METHODS)) {
            throw new LearnerIdentityRefused('Choose how the identifier was checked.');
        }
        SchoolRequestLimit::hit($actor, $tenant->id, $this->audit);
        $learner = Learner::query()->where('learner_id', $learnerId)->first();
        if ($learner === null || ! $learner->registrations()->where('tenant_id', $tenant->id)->where('status', '!=', LearnerRegistration::PENDING)->exists()) {
            throw new LearnerIdentityRefused('This learner is not registered at your school.');
        }
        $authorityKey = ExternalIdKey::authority($authority);
        $numberKey = ExternalIdKey::number($number);
        if ($authorityKey === '' || $numberKey === '') {
            throw new LearnerIdentityRefused('Enter the issuing authority and the number.');
        }
        $owner = LearnerExternalId::query()->where('authority_key', $authorityKey)->where('number_key', $numberKey)->value('learner_id');
        if ($owner !== null && $owner !== $learner->id) {
            $this->audit->record('learner_identity.external_id_refused', $learner, after: ['reason' => 'recorded_for_another_learner'], domain: AuditDomain::Platform,
                tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));

            throw new LearnerIdentityRefused('This identifier is already recorded for another learner. Ask AfroLandTech to review the identity.');
        }
        if ($owner === null) {
            (new LearnerExternalId)->forceFill(['learner_id' => $learner->id, 'authority' => self::clean($authority), 'authority_key' => $authorityKey,
                'number' => trim($number), 'number_key' => $numberKey, 'verification_method' => $method, 'recorded_by_tenant_id' => $tenant->id])->save();
        }
        $this->audit->record('learner_identity.external_id_recorded', $learner, after: ['method' => $method], domain: AuditDomain::Platform,
            tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));
    }

    /** The current Learner ID for a stored reference (follows merges), or null for an unknown or retired one. */
    public function current(string $learnerId): ?string
    {
        $learner = Learner::query()->where('learner_id', $learnerId)->first();

        return $learner === null ? null : $this->matcher->current($learner)?->learner_id;
    }

    /** True when an active or departed registration of this learner exists at the resolved school. */
    public function registeredHere(string $learnerId): bool
    {
        $tenant = $this->tenant();
        $learner = Learner::query()->where('learner_id', $learnerId)->first();

        return $learner !== null && $learner->registrations()->where('tenant_id', $tenant->id)->where('status', '!=', LearnerRegistration::PENDING)->exists();
    }

    private function verifiedCandidate(IdentityMatchRequest $request, ReuseDecision $reuse, Tenant $tenant): Learner
    {
        $candidate = $request->candidates[$reuse->reference] ?? null;
        if ($candidate === null) {
            throw new LearnerIdentityRefused('Choose one of the learners found by the identity check.');
        }
        if (! $reuse->confirmed) {
            throw new LearnerIdentityRefused('Confirm that you have verified this is the same learner.');
        }
        if (mb_strlen(trim($reuse->note)) < 3) {
            throw new LearnerIdentityRefused('Say what you checked (for example the document and its number).');
        }
        $original = Learner::query()->find($candidate['learner']);
        $learner = $original === null ? null : $this->matcher->current($original);
        if ($learner === null) {
            throw new LearnerIdentityRefused('This learner identity can no longer be used. Ask AfroLandTech to review it.');
        }
        if ($reuse->method === VerificationMethod::LearnerIdPresented) {
            $presented = $reuse->presentedLearnerId === null ? null : LearnerIdAllocator::normalize($reuse->presentedLearnerId);
            $resolved = $presented === null ? null : Learner::query()->where('learner_id', $presented)->first();
            if ($resolved === null || $this->matcher->current($resolved)?->id !== $learner->id) {
                throw new LearnerIdentityRefused('The Learner ID shown does not belong to this learner. Check it, or choose another method.');
            }
        }
        if ($learner->registrations()->where('tenant_id', $tenant->id)->where('status', '!=', LearnerRegistration::PENDING)->exists()) {
            throw new LearnerIdentityRefused('This learner already has a record at your school. Open it and re-enroll the learner instead.');
        }

        return $learner;
    }

    private function addVariation(Learner $learner, MatchFields $fields, string $source): void
    {
        foreach ([trim($fields->firstName.' '.$fields->lastName), ...$fields->variations] as $name) {
            if (NameKey::ofFull($name) !== $learner->name_key) {
                $this->storeVariation($learner, $name, $source);
            }
        }
    }

    private function storeVariation(Learner $learner, string $name, string $source, ?string $mergeEventId = null): void
    {
        $key = NameKey::ofFull($name);
        if ($key === '' || $key === $learner->name_key || LearnerNameVariation::query()->where('learner_id', $learner->id)->where('name_key', $key)->exists()) {
            return;
        }
        (new LearnerNameVariation)->forceFill(['learner_id' => $learner->id, 'full_name' => mb_substr(self::clean($name), 0, 191), 'name_key' => $key,
            'source' => $source, 'merge_event_id' => $mergeEventId])->save();
    }

    /** @param list<string> $flagged learner ids to flag: an identifier already held by another learner is a review item */
    private function addExternalIds(Learner $learner, MatchFields $fields, string $tenantId, array &$flagged): void
    {
        foreach ($fields->externalIds as $external) {
            $authorityKey = ExternalIdKey::authority($external['authority']);
            $numberKey = ExternalIdKey::number($external['number']);
            if ($authorityKey === '' || $numberKey === '') {
                continue;
            }
            $owner = LearnerExternalId::query()->where('authority_key', $authorityKey)->where('number_key', $numberKey)->value('learner_id');
            if ($owner === null) {
                (new LearnerExternalId)->forceFill(['learner_id' => $learner->id, 'authority' => self::clean($external['authority']), 'authority_key' => $authorityKey,
                    'number' => trim($external['number']), 'number_key' => $numberKey, 'verification_method' => 'declared', 'recorded_by_tenant_id' => $tenantId])->save();
            } elseif ($owner !== $learner->id) {
                $flagged[] = (string) $owner;
            }
        }
    }

    /**
     * Identifiers that matched a learner whose details did not agree are a sign of someone stepping through IDs (review
     * S16-1). Each is audited with the check; past a threshold per user per day (IMPL-REC, config) a security alert is
     * raised once for the platform team.
     */
    private function watchForProbing(Identity $actor, Tenant $tenant, int $uncorroborated): void
    {
        if ($uncorroborated === 0) {
            return;
        }
        $key = 'lid-probe:'.$tenant->id.':'.$actor->identityId();
        $limit = (int) config('alt.learner_identity.uncorroborated_identifiers_per_user_per_day', 10);
        $count = RateLimiter::increment($key, 86400, $uncorroborated);
        if ($count >= $limit && $count - $uncorroborated < $limit) {
            $this->alerts->raise('security.learner_identity_probe', ['tenant' => $tenant->id, 'user' => $actor->identityId()]);
        }
    }

    private function throttle(string $userId, string $tenantId, ?Identity $actor = null): void
    {
        $perMinute = (int) config('alt.learner_identity.match_per_user_per_minute', 20);
        $perHour = (int) config('alt.learner_identity.match_per_school_per_hour', 600);
        $userKey = 'lid-match:user:'.$tenantId.':'.$userId;
        $schoolKey = 'lid-match:school:'.$tenantId;
        // Counted and checked in one step (P16-F16). The school's count is touched only once the user's own limit
        // passes, so one user refused again and again does not use up the whole school's allowance.
        if (AtomicLimit::exceeded($userKey, $perMinute, 60) || AtomicLimit::exceeded($schoolKey, $perHour, 3600)) {
            $this->audit->record('learner_identity.match_rate_limited', AuditSubject::of('tenant', $tenantId), domain: AuditDomain::Platform,
                actor: $actor === null ? null : AuditActor::fromUser($actor));

            throw new LearnerIdentityRefused('Too many identity checks in a short time. Wait a minute and try again.');
        }
    }

    private function tenant(): Tenant
    {
        $tenant = Tenant::query()->find($this->context->requireTenantId());
        if ($tenant === null || $tenant->school_code === null) {
            throw new LearnerIdentityRefused('Your school is not fully set up yet.');
        }

        return $tenant;
    }

    private static function initials(Learner $learner): string
    {
        $parts = array_filter([NameKey::initial($learner->first_name), NameKey::initial($learner->last_name)]);

        return strtoupper(implode('. ', $parts)).($parts === [] ? '' : '.');
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
