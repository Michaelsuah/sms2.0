<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Changes;

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Jobs\RelinkLearnerReference;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityMergeEvent;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Models\LearnerExternalId;
use App\Modules\LearnerIdentity\Models\LearnerNameVariation;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\LearnerIdentity\Models\LearnerStatus;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\LearnerIdentity\Service\IdentityAuthority;
use App\Modules\LearnerIdentity\Service\SchoolRequestLimit;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Controlled identity correction and merging (§10.2.2 G, §18.5, D-60 row 3; LID-04; ADR 0021 §8).
 *
 *  1. A school asks (requestCorrection / requestDuplicateReview), or the review queue raises a possible duplicate.
 *  2. A holder of learner_identity.manage PROPOSES the change: the maker. A D-60 approval request is opened, bound to the
 *     exact payload (survivor and merged identity, or the corrected values).
 *  3. A SECOND holder of learner_identity.manage approves: the checker (ApprovalService refuses self-approval). The
 *     change runs in the approver's action, consuming the approval with the same payload, in one central transaction.
 *
 * A merge keeps one surviving Learner ID; the other is marked merged and never reissued. Registrations, external
 * identifiers and name variations are re-linked; everything moved is recorded in an append-only merge event, so an
 * unmerge (also two-person) restores exactly that. Each school's stored reference is re-linked by its own job; school
 * academic records never move. A correction keeps the before and after values and the old name as a variation.
 */
final class IdentityChanges
{
    public const SUBJECT = 'identity_correction';

    public const CORRECTABLE = ['first_name', 'middle_name', 'last_name', 'date_of_birth', 'sex'];

    public function __construct(
        private readonly IdentityAuthority $authority,
        private readonly StudentAuthority $schoolAuthority,
        private readonly ApprovalService $approvals,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly IdentityReviewNotifier $notifier,
    ) {}

    // ── School requests ──────────────────────────────────────────────────────────────────────────────────────────

    /** @param array<string, string> $after */
    public function requestCorrection(?Identity $actor, string $learnerId, array $after, string $reason, string $evidence): string
    {
        $this->schoolAuthority->require($actor, StudentAuthority::EDIT);
        $learner = $this->learnerOfThisSchool($learnerId);
        $after = $this->correctedValues($learner, $after);
        [$reason, $evidence] = $this->reasonAndEvidence($reason, $evidence);

        return $this->schoolRequest($actor, IdentityCorrection::CORRECTION, $learner, null, $this->currentValues($learner), $after, $reason, $evidence);
    }

    public function requestDuplicateReview(?Identity $actor, string $learnerId, ?string $otherLearnerId, string $reason, string $evidence): string
    {
        $this->schoolAuthority->require($actor, StudentAuthority::EDIT);
        $learner = $this->learnerOfThisSchool($learnerId);
        [$reason, $evidence] = $this->reasonAndEvidence($reason, $evidence);
        // The other Learner ID is only recorded for the reviewer. The school is never told whether it exists, so this
        // cannot be used to probe the registry (§10.2.2 C "never returns another school's records").
        $other = $otherLearnerId === null ? null : LearnerIdAllocator::normalize($otherLearnerId);
        $otherRow = $other === null ? null : Learner::query()->where('learner_id', $other)->where('id', '!=', $learner->id)->first();

        return $this->schoolRequest($actor, IdentityCorrection::MERGE, $learner, $otherRow?->id, null, ['other_learner_id_given' => $other], $reason, $evidence);
    }

    // ── Reviewer actions (learner_identity.review) ───────────────────────────────────────────────────────────────

    public function dismissReview(?Identity $actor, IdentityReviewItem $item, string $reason): void
    {
        $this->authority->require($actor, IdentityAuthority::REVIEW);
        $reason = $this->reason($reason);
        DB::connection('central')->transaction(function () use ($actor, $item, $reason) {
            $locked = IdentityReviewItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityReviewItem::OPEN) {
                throw new LearnerIdentityRefused('This review is already decided.');
            }
            $locked->forceFill(['status' => IdentityReviewItem::DISMISSED, 'outcome_reason' => $reason, 'decided_by' => $actor->identityId(), 'decided_at' => CarbonImmutable::now('UTC')])->save();
            $this->audit->record('learner_identity.review_dismissed', $locked, reason: $reason, actor: AuditActor::fromUser($actor));
        });
    }

    public function dismissRequest(?Identity $actor, IdentityCorrection $correction, string $reason): void
    {
        $this->authority->require($actor, IdentityAuthority::REVIEW);
        $reason = $this->reason($reason);
        DB::connection('central')->transaction(function () use ($actor, $correction, $reason) {
            $locked = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityCorrection::REQUESTED) {
                throw new LearnerIdentityRefused('Only a request that is still waiting can be dismissed.');
            }
            $locked->forceFill(['status' => IdentityCorrection::DISMISSED, 'decision_reason' => $reason])->save();
            $this->audit->record('learner_identity.request_dismissed', $locked, reason: $reason, actor: AuditActor::fromUser($actor));
        });
    }

    // ── Maker: propose (learner_identity.manage) ─────────────────────────────────────────────────────────────────

    /**
     * Proposes merging $mergedLearnerId INTO $survivorLearnerId (both ALT-… ids). Optionally answers a review item or a
     * school request.
     */
    public function proposeMerge(?Identity $actor, string $survivorLearnerId, string $mergedLearnerId, string $reason, string $evidence, ?IdentityReviewItem $item = null, ?IdentityCorrection $request = null): IdentityCorrection
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        [$reason, $evidence] = $this->reasonAndEvidence($reason, $evidence);
        $survivor = Learner::query()->where('learner_id', $survivorLearnerId)->first();
        $merged = Learner::query()->where('learner_id', $mergedLearnerId)->first();
        if ($survivor === null || $merged === null || $survivor->id === $merged->id) {
            throw new LearnerIdentityRefused('Choose two different learner identities.');
        }
        if ($survivor->status !== LearnerStatus::Active || $merged->status !== LearnerStatus::Active) {
            throw new LearnerIdentityRefused('Only two active identities can be merged.');
        }
        if ($request !== null && ($request->kind !== IdentityCorrection::MERGE || $request->status !== IdentityCorrection::REQUESTED)) {
            throw new LearnerIdentityRefused('This school request is not a waiting duplicate request.');
        }
        $this->noOpenChange([$survivor->id, $merged->id]);

        $payload = ['kind' => IdentityCorrection::MERGE, 'survivor' => $survivor->id, 'merged' => $merged->id];

        return $this->propose($actor, $request ?? new IdentityCorrection, $payload, [
            'kind' => IdentityCorrection::MERGE, 'learner_id' => $survivor->id, 'other_learner_id' => $merged->id, 'review_item_id' => $item?->id,
            'before' => ['survivor' => $survivor->learner_id, 'merged' => $merged->learner_id], 'after' => $request?->after,
        ], $reason, $evidence, function () use ($item) {
            if ($item !== null) {
                $locked = IdentityReviewItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== IdentityReviewItem::OPEN) {
                    throw new LearnerIdentityRefused('This review is already decided.');
                }
                $locked->forceFill(['status' => IdentityReviewItem::MERGE_PROPOSED])->save();
            }
        });
    }

    /** Proposes a correction a school requested; the reviewer may adjust the values before proposing. */
    public function proposeCorrection(?Identity $actor, IdentityCorrection $request, ?array $after = null): IdentityCorrection
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        if ($request->kind !== IdentityCorrection::CORRECTION || $request->status !== IdentityCorrection::REQUESTED) {
            throw new LearnerIdentityRefused('Only a waiting correction request can be proposed.');
        }
        $learner = Learner::query()->findOrFail($request->learner_id);
        if ($learner->status !== LearnerStatus::Active) {
            throw new LearnerIdentityRefused('Only an active identity can be corrected.');
        }
        $this->noOpenChange([$learner->id], $request->id);
        $after = $this->correctedValues($learner, $after ?? (array) $request->after);
        $payload = ['kind' => IdentityCorrection::CORRECTION, 'learner' => $learner->id, 'after' => $after];

        return $this->propose($actor, $request, $payload, ['before' => $this->currentValues($learner), 'after' => $after], $request->reason, $request->evidence);
    }

    public function proposeUnmerge(?Identity $actor, IdentityMergeEvent $event, string $reason, string $evidence): IdentityCorrection
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        [$reason, $evidence] = $this->reasonAndEvidence($reason, $evidence);
        $this->unmergeable($event);
        $this->noOpenChange([$event->survivor_learner_id, $event->merged_learner_id]);
        $payload = ['kind' => IdentityCorrection::UNMERGE, 'event' => $event->id];

        return $this->propose($actor, new IdentityCorrection, $payload, [
            'kind' => IdentityCorrection::UNMERGE, 'learner_id' => $event->survivor_learner_id, 'other_learner_id' => $event->merged_learner_id, 'merge_event_id' => $event->id,
        ], $reason, $evidence);
    }

    // ── Checker: approve or reject (a second holder of learner_identity.manage) ──────────────────────────────────

    /**
     * Approves and executes in ONE central transaction (reviews C16-1 / S16-2, the Prompt 15 C15-1 pattern): the D-60
     * decision, its consumption, the merge, unmerge or correction and the audit records commit together or not at all.
     * If executing fails (a race, a deadlock, a database error) the approval is rolled back with it and the change stays
     * Proposed: it can be approved again, rejected, withdrawn or expire. The proposer is refused BEFORE the transaction
     * opens, by the framework itself, so the refusal audit and security alert are kept.
     */
    public function approve(?Identity $actor, IdentityCorrection $correction, string $reason): IdentityCorrection
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        $this->sync($correction);
        $approval = $this->approvalOf($correction);
        $payload = $this->payloadOf($correction);
        $this->refuseProposer($actor, $correction, fn () => $this->approvals->approve($actor, $approval, $payload, $reason));

        $relinks = DB::connection('central')->transaction(function () use ($actor, $correction, $approval, $payload, $reason) {
            $locked = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityCorrection::PROPOSED) {
                throw new LearnerIdentityRefused('This change is no longer waiting for approval.');
            }
            $this->approvals->approve($actor, $approval, $payload, $reason);
            if ($approval->refresh()->status !== ApprovalStatus::Approved) {
                // More approvals are needed (not the case for this operation today): nothing is executed yet.
                return [];
            }
            $this->approvals->consume($actor, $approval, ApprovalOperation::LearnerIdentityChange, self::SUBJECT, $locked->id, $payload);
            $approverId = $actor->identityId();
            $relinks = match ($locked->kind) {
                IdentityCorrection::MERGE => $this->merge($locked, (string) $locked->proposed_by, $approverId),
                IdentityCorrection::UNMERGE => $this->unmerge($locked, (string) $locked->proposed_by, $approverId),
                default => $this->correct($locked),
            };
            $locked->forceFill(['status' => IdentityCorrection::EXECUTED, 'executed_by' => $approverId, 'executed_at' => CarbonImmutable::now('UTC')])->save();
            $this->audit->record('learner_identity.change_executed', $locked, before: (array) $locked->before, after: ['kind' => $locked->kind] + (array) $locked->after,
                actor: AuditActor::fromUser($actor));

            return $relinks;
        });
        $correction->refresh();

        // Each school updates its own stored reference (TEN-05). The job reads the CURRENT surviving Learner ID when it
        // runs (review C16-8), so a late or repeated run never writes an outdated one.
        foreach ($relinks as [$tenantId, $studentIds, $to, $eventId, $kind]) {
            $tenant = Tenant::query()->find($tenantId);
            if ($tenant !== null && $studentIds !== []) {
                dispatch((new RelinkLearnerReference($studentIds, $to, $eventId, $kind))->forTenant($tenant));
            }
        }

        return $correction;
    }

    /** Rejects, in one central transaction with the framework decision (reviews C16-1 / S16-2). */
    public function reject(?Identity $actor, IdentityCorrection $correction, string $reason): void
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        $this->sync($correction);
        $approval = $this->approvalOf($correction);
        $this->refuseProposer($actor, $correction, fn () => $this->approvals->reject($actor, $approval, $reason));
        DB::connection('central')->transaction(function () use ($actor, $correction, $approval, $reason) {
            $locked = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityCorrection::PROPOSED) {
                throw new LearnerIdentityRefused('This change is no longer waiting for approval.');
            }
            $this->approvals->reject($actor, $approval, $reason);
            $this->close($locked, IdentityCorrection::REJECTED, $reason);
        });
        $correction->refresh();
    }

    /** The proposer takes a change back before anyone decides it (review C16-2). */
    public function withdraw(?Identity $actor, IdentityCorrection $correction, string $reason): void
    {
        $this->authority->require($actor, IdentityAuthority::MANAGE);
        $this->sync($correction);
        $approval = $this->approvalOf($correction);
        DB::connection('central')->transaction(function () use ($actor, $correction, $approval, $reason) {
            $locked = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityCorrection::PROPOSED) {
                throw new LearnerIdentityRefused('This change is no longer waiting for approval.');
            }
            $this->approvals->cancel($actor, $approval, $reason);
            $this->close($locked, IdentityCorrection::WITHDRAWN, $reason);
            $this->audit->record('learner_identity.change_withdrawn', $locked, after: ['kind' => $locked->kind], reason: $reason, actor: AuditActor::fromUser($actor));
        });
        $correction->refresh();
    }

    /**
     * Marks a proposed change Expired when its approval request has expired (the framework's time limit), and reopens
     * its review item, so an undecided change never blocks the identities for ever (review C16-2).
     */
    public function sync(IdentityCorrection $correction): void
    {
        $correction->refresh();
        if ($correction->status !== IdentityCorrection::PROPOSED || $correction->approval_request_id === null) {
            return;
        }
        $approval = CentralApprovalRequest::query()->find($correction->approval_request_id);
        $expired = $approval !== null && ($approval->status === ApprovalStatus::Expired
            || ($approval->status === ApprovalStatus::Pending && $approval->expires_at->isPast()));
        if (! $expired) {
            return;
        }
        DB::connection('central')->transaction(function () use ($correction, $approval) {
            $locked = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== IdentityCorrection::PROPOSED) {
                return;
            }
            if ($approval->status === ApprovalStatus::Pending) {
                $approval->forceFill(['status' => ApprovalStatus::Expired])->save();
            }
            $this->close($locked, IdentityCorrection::EXPIRED, null);
            $this->audit->record('learner_identity.change_expired', $locked, after: ['kind' => $locked->kind], domain: AuditDomain::Platform);
        });
        $correction->refresh();
    }

    private function close(IdentityCorrection $locked, string $status, ?string $reason): void
    {
        $locked->forceFill(['status' => $status, 'decision_reason' => $reason === null ? null : trim($reason)])->save();
        if ($locked->review_item_id !== null) {
            IdentityReviewItem::query()->whereKey($locked->review_item_id)->where('status', IdentityReviewItem::MERGE_PROPOSED)->update(['status' => IdentityReviewItem::OPEN]);
        }
    }

    /**
     * The proposer never decides their own change. The framework call is made for them OUTSIDE any transaction here,
     * so its refusal audit and security alert are kept; it always throws for the proposer.
     */
    private function refuseProposer(Identity $decider, IdentityCorrection $correction, \Closure $frameworkDecision): void
    {
        if (hash_equals((string) $correction->proposed_by, $decider->identityId())) {
            $frameworkDecision();

            throw new AuthorizationException('You cannot decide a change you proposed.');
        }
    }

    // ── Execution (inside the approver's central transaction) ────────────────────────────────────────────────────

    /** @return list<array{0: string, 1: list<string>, 2: string, 3: string, 4: string}> */
    private function merge(IdentityCorrection $correction, string $proposer, string $approver): array
    {
        [$survivor, $merged] = $this->lockPair((string) $correction->learner_id, (string) $correction->other_learner_id);
        if ($survivor->status !== LearnerStatus::Active || $merged->status !== LearnerStatus::Active) {
            throw new LearnerIdentityRefused('Both identities must still be active to merge them.');
        }

        $registrations = LearnerRegistration::query()->where('learner_id', $merged->id)->lockForUpdate()->get();
        $externals = LearnerExternalId::query()->where('learner_id', $merged->id)->pluck('id')->all();
        $survivorKeys = LearnerNameVariation::query()->where('learner_id', $survivor->id)->pluck('name_key')->push($survivor->name_key)->all();
        $variations = LearnerNameVariation::query()->where('learner_id', $merged->id)->whereNotIn('name_key', $survivorKeys)->pluck('id')->all();
        $now = CarbonImmutable::now('UTC');

        $event = new IdentityMergeEvent;
        $event->forceFill(['kind' => 'merge', 'survivor_learner_id' => $survivor->id, 'merged_learner_id' => $merged->id, 'correction_id' => $correction->id,
            'moved' => ['registrations' => $registrations->pluck('id')->all(), 'external_ids' => $externals, 'variations' => $variations],
            'tenants' => $registrations->pluck('tenant_id')->unique()->values()->all(), 'performed_by' => $proposer, 'approved_by' => $approver, 'occurred_at' => $now]);
        $event->id = (string) Str::ulid();

        foreach ($registrations as $registration) {
            $registration->forceFill(['learner_id' => $survivor->id, 'original_learner_id' => $registration->original_learner_id ?? $merged->id])->save();
        }
        LearnerExternalId::query()->whereIn('id', $externals)->update(['learner_id' => $survivor->id, 'updated_at' => $now]);
        LearnerNameVariation::query()->whereIn('id', $variations)->update(['learner_id' => $survivor->id]);
        if (! in_array($merged->name_key, $survivorKeys, true)) {
            (new LearnerNameVariation)->forceFill(['learner_id' => $survivor->id, 'full_name' => $merged->fullName(), 'name_key' => $merged->name_key,
                'source' => 'merge', 'merge_event_id' => $event->id])->save();
        }
        IdentityReviewItem::query()->whereIn('learner_id', [$survivor->id, $merged->id])->whereIn('candidate_learner_id', [$survivor->id, $merged->id])
            ->whereIn('status', [IdentityReviewItem::OPEN, IdentityReviewItem::MERGE_PROPOSED])
            ->update(['status' => IdentityReviewItem::MERGED, 'decided_by' => $approver, 'decided_at' => $now, 'updated_at' => $now]);
        $merged->forceFill(['status' => LearnerStatus::Merged, 'merged_into_id' => $survivor->id])->save();
        $event->save();

        return $this->relinks($registrations, $survivor->learner_id, $event->id, 'merge');
    }

    /** @return list<array{0: string, 1: list<string>, 2: string, 3: string, 4: string}> */
    private function unmerge(IdentityCorrection $correction, string $proposer, string $approver): array
    {
        $merge = IdentityMergeEvent::query()->findOrFail((string) $correction->merge_event_id);
        $this->unmergeable($merge);
        [$survivor, $merged] = $this->lockPair($merge->survivor_learner_id, $merge->merged_learner_id);
        $now = CarbonImmutable::now('UTC');

        $registrations = LearnerRegistration::query()->whereIn('id', $merge->moved['registrations'])->lockForUpdate()->get();
        foreach ($registrations as $registration) {
            $registration->forceFill(['learner_id' => $merged->id, 'original_learner_id' => $registration->original_learner_id === $merged->id ? null : $registration->original_learner_id])->save();
        }
        LearnerExternalId::query()->whereIn('id', $merge->moved['external_ids'])->update(['learner_id' => $merged->id, 'updated_at' => $now]);
        LearnerNameVariation::query()->whereIn('id', $merge->moved['variations'])->update(['learner_id' => $merged->id]);
        // The variation the merge created is derived data: removed, as the merge event still records it.
        LearnerNameVariation::query()->where('merge_event_id', $merge->id)->where('source', 'merge')->delete();
        $merged->forceFill(['status' => LearnerStatus::Active, 'merged_into_id' => null])->save();

        $event = new IdentityMergeEvent;
        $event->forceFill(['kind' => 'unmerge', 'survivor_learner_id' => $survivor->id, 'merged_learner_id' => $merged->id, 'reverses_event_id' => $merge->id,
            'correction_id' => $correction->id, 'moved' => $merge->moved, 'tenants' => $merge->tenants, 'performed_by' => $proposer, 'approved_by' => $approver, 'occurred_at' => $now])->save();

        return $this->relinks($registrations, $merged->learner_id, $event->id, 'unmerge');
    }

    /** @return list<array{0: string, 1: list<string>, 2: string, 3: string, 4: string}> */
    private function correct(IdentityCorrection $correction): array
    {
        $learner = Learner::query()->whereKey($correction->learner_id)->lockForUpdate()->firstOrFail();
        if ($learner->status !== LearnerStatus::Active) {
            throw new LearnerIdentityRefused('Only an active identity can be corrected.');
        }
        $after = (array) $correction->after;
        $oldName = $learner->fullName();
        $oldKey = $learner->name_key;
        $learner->forceFill(array_intersect_key($after, array_flip(self::CORRECTABLE)))->save();
        $learner->forceFill(['name_key' => NameKey::of($learner->first_name, $learner->last_name), 'surname_key' => NameKey::surname($learner->last_name)])->save();
        if ($learner->name_key !== $oldKey && ! LearnerNameVariation::query()->where('learner_id', $learner->id)->where('name_key', $oldKey)->exists()) {
            (new LearnerNameVariation)->forceFill(['learner_id' => $learner->id, 'full_name' => $oldName, 'name_key' => $oldKey, 'source' => 'correction'])->save();
        }

        return [];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * @param  Collection<int, LearnerRegistration>  $registrations
     * @return list<array{0: string, 1: list<string>, 2: string, 3: string, 4: string}>
     */
    private function relinks($registrations, string $to, string $eventId, string $kind): array
    {
        $out = [];
        foreach ($registrations->groupBy('tenant_id') as $tenantId => $rows) {
            $out[] = [(string) $tenantId, $rows->pluck('student_id')->filter()->values()->all(), $to, $eventId, $kind];
        }

        return $out;
    }

    /** @return array{0: Learner, 1: Learner} survivor and merged, locked in primary-key order (no deadlock) */
    private function lockPair(string $survivorId, string $mergedId): array
    {
        $rows = Learner::query()->whereIn('id', [$survivorId, $mergedId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if (! isset($rows[$survivorId], $rows[$mergedId])) {
            throw new LearnerIdentityRefused('An identity of this change no longer exists.');
        }

        return [$rows[$survivorId], $rows[$mergedId]];
    }

    private function unmergeable(IdentityMergeEvent $event): void
    {
        if ($event->kind !== 'merge') {
            throw new LearnerIdentityRefused('Only a merge can be undone.');
        }
        if (IdentityMergeEvent::query()->where('reverses_event_id', $event->id)->exists()) {
            throw new LearnerIdentityRefused('This merge has already been undone.');
        }
        $merged = Learner::query()->find($event->merged_learner_id);
        if ($merged === null || $merged->status !== LearnerStatus::Merged || $merged->merged_into_id !== $event->survivor_learner_id) {
            throw new LearnerIdentityRefused('The identities have changed since this merge; it cannot be undone automatically.');
        }
        $later = IdentityMergeEvent::query()->where('kind', 'merge')->where('merged_learner_id', $event->survivor_learner_id)->where('occurred_at', '>', $event->occurred_at)->exists();
        if ($later) {
            throw new LearnerIdentityRefused('The surviving identity was merged again later. Undo the later merge first.');
        }
    }

    /** @param list<string> $learnerIds */
    private function noOpenChange(array $learnerIds, ?string $except = null): void
    {
        foreach (IdentityCorrection::query()->where('status', IdentityCorrection::PROPOSED)
            ->where(fn ($q) => $q->whereIn('learner_id', $learnerIds)->orWhereIn('other_learner_id', $learnerIds))->get() as $open) {
            $this->sync($open);
        }
        $open = IdentityCorrection::query()->where('status', IdentityCorrection::PROPOSED)
            ->where(fn ($q) => $q->whereIn('learner_id', $learnerIds)->orWhereIn('other_learner_id', $learnerIds))
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except))->exists();
        if ($open) {
            throw new LearnerIdentityRefused('Another change to one of these identities is waiting for approval. Decide it first.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $fields
     */
    private function propose(Identity $actor, IdentityCorrection $correction, array $payload, array $fields, string $reason, string $evidence, ?\Closure $inside = null): IdentityCorrection
    {
        return DB::connection('central')->transaction(function () use ($actor, $correction, $payload, $fields, $reason, $evidence, $inside) {
            if ($correction->exists) {
                $correction = IdentityCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
                if ($correction->status !== IdentityCorrection::REQUESTED) {
                    throw new LearnerIdentityRefused('This request is no longer waiting.');
                }
            }
            // Two proposals for the same identities cannot both pass the "no open change" check (review C16-1): the
            // learner rows are locked in id order and the check runs again under the lock.
            $learnerIds = array_values(array_filter([$fields['learner_id'] ?? $correction->learner_id, $fields['other_learner_id'] ?? $correction->other_learner_id]));
            sort($learnerIds);
            Learner::query()->whereIn('id', $learnerIds)->orderBy('id')->lockForUpdate()->get();
            $this->noOpenChange($learnerIds, $correction->exists ? $correction->id : null);
            $correction->forceFill($fields + ['reason' => $correction->exists ? $correction->reason : $reason, 'evidence' => $correction->exists ? $correction->evidence : $evidence,
                'status' => IdentityCorrection::PROPOSED, 'proposed_by' => $actor->identityId()]);
            if (! $correction->exists) {
                $correction->id = (string) Str::ulid();
            }
            if ($inside !== null) {
                $inside();
            }
            $approval = $this->approvals->open($actor, ApprovalOperation::LearnerIdentityChange, self::SUBJECT, $correction->id, $payload, $reason);
            $correction->forceFill(['approval_request_id' => $approval->id])->save();
            $this->audit->record('learner_identity.change_proposed', $correction, after: ['kind' => $correction->kind], reason: $reason, actor: AuditActor::fromUser($actor));

            return $correction;
        });
    }

    /** @return array<string, mixed> the payload the approval is bound to, rebuilt from the stored change */
    private function payloadOf(IdentityCorrection $correction): array
    {
        return match ($correction->kind) {
            IdentityCorrection::MERGE => ['kind' => IdentityCorrection::MERGE, 'survivor' => $correction->learner_id, 'merged' => $correction->other_learner_id],
            IdentityCorrection::UNMERGE => ['kind' => IdentityCorrection::UNMERGE, 'event' => $correction->merge_event_id],
            default => ['kind' => IdentityCorrection::CORRECTION, 'learner' => $correction->learner_id, 'after' => (array) $correction->after],
        };
    }

    private function approvalOf(IdentityCorrection $correction): CentralApprovalRequest
    {
        if ($correction->status !== IdentityCorrection::PROPOSED || $correction->approval_request_id === null) {
            throw new LearnerIdentityRefused('This change is not waiting for approval.');
        }

        return CentralApprovalRequest::query()->findOrFail($correction->approval_request_id);
    }

    private function schoolRequest(Identity $actor, string $kind, Learner $learner, ?string $otherId, ?array $before, ?array $after, string $reason, string $evidence): string
    {
        SchoolRequestLimit::hit($actor, $this->context->requireTenantId(), $this->audit);
        $correction = new IdentityCorrection;
        $correction->forceFill(['kind' => $kind, 'status' => IdentityCorrection::REQUESTED, 'learner_id' => $learner->id, 'other_learner_id' => $otherId,
            'requested_by_tenant_id' => $this->context->requireTenantId(), 'requested_by_school_user' => $actor->identityId(),
            'before' => $before, 'after' => $after, 'reason' => $reason, 'evidence' => $evidence])->save();
        $this->audit->record('learner_identity.change_requested', $correction, after: ['kind' => $kind], reason: $reason, domain: AuditDomain::Platform,
            tenant: Tenant::query()->findOrFail($this->context->requireTenantId())->tenantKey(), actor: AuditActor::fromUser($actor));
        try {
            $this->notifier->changeRequested($correction);
        } catch (\Throwable $e) {
            report($e);
        }

        return $correction->id;
    }

    private function learnerOfThisSchool(string $learnerId): Learner
    {
        $learner = Learner::query()->where('learner_id', $learnerId)->first();
        // A registration still pending (the school's record was never completed) gives no standing (review S16-3).
        if ($learner === null || ! $learner->registrations()->where('tenant_id', $this->context->requireTenantId())->where('status', '!=', LearnerRegistration::PENDING)->exists()) {
            throw new StudentRefused('This learner is not registered at your school.');
        }

        return $learner;
    }

    /** @return array<string, string|null> */
    private function currentValues(Learner $learner): array
    {
        return ['first_name' => $learner->first_name, 'middle_name' => $learner->middle_name, 'last_name' => $learner->last_name,
            'date_of_birth' => $learner->date_of_birth->toDateString(), 'sex' => $learner->sex];
    }

    /**
     * @param  array<string, mixed>  $after
     * @return array<string, string|null> only the fields that change, validated
     */
    private function correctedValues(Learner $learner, array $after): array
    {
        $current = $this->currentValues($learner);
        $out = [];
        $errors = [];
        foreach (self::CORRECTABLE as $field) {
            if (! array_key_exists($field, $after)) {
                continue;
            }
            $value = is_string($after[$field]) ? trim((string) preg_replace('/\s+/', ' ', $after[$field])) : null;
            $value = $value === '' ? null : $value;
            if (in_array($field, ['first_name', 'last_name'], true) && ($value === null || mb_strlen($value) > 80)) {
                $errors[$field] = 'Enter the corrected name (up to 80 characters).';
            } elseif ($field === 'middle_name' && $value !== null && mb_strlen($value) > 80) {
                $errors[$field] = 'Keep the middle name under 80 characters.';
            } elseif ($field === 'date_of_birth' && ($value === null || RegistrationInput::date($value)?->isPast() !== true)) {
                $errors[$field] = 'Enter the corrected date of birth.';
            } elseif ($field === 'sex' && $value !== null && ! in_array($value, ['female', 'male'], true)) {
                $errors[$field] = 'Choose female, male, or leave it empty.';
            }
            if ($value !== $current[$field]) {
                $out[$field] = $value;
            }
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }
        if ($out === []) {
            throw StudentRefused::fields(['after' => 'Change at least one value.']);
        }

        return $out;
    }

    /** @return array{0: string, 1: string} */
    private function reasonAndEvidence(string $reason, string $evidence): array
    {
        $reason = $this->reason($reason);
        $evidence = trim($evidence);
        if (mb_strlen($evidence) < 5 || mb_strlen($evidence) > 500) {
            throw StudentRefused::fields(['evidence' => 'Describe the evidence: which document, its number, who checked it (5 to 500 characters).']);
        }

        return [$reason, $evidence];
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw StudentRefused::fields(['reason' => 'Give a reason (5 to 500 characters).']);
        }

        return $reason;
    }
}
