<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Models\ReactivationRequest;
use App\Modules\TenantLifecycle\Models\SchoolReactivationRequest;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use App\Modules\TenantLifecycle\Public\PublicPresence;
use App\Modules\TenantLifecycle\Timeline\LifecycleTimings;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The governed tenant lifecycle (§9.10.1, OFF-01–OFF-03, OFF-07; D-20, D-22, D-23):
 *
 *   Active → Cancellation Requested → Cancelled (status Suspended, the D-20 clock starts) → [grace] → Archived
 *   (retention; final warning inside it) → Pending Deletion (deletion request raised, never executed automatically)
 *   → Deleted (only through the two-person deletion, DeletionWorkflow)
 *
 * Every change runs in one central transaction with the status history row, the audit entry, the D-22 public
 * deactivation or restore and the D-24 notice. The school database is never touched here (§9.10.1). Suspension for
 * non-payment (§13.5) uses the same statuses without starting the clock.
 */
final class TenantLifecycle
{
    /** Reporting categories for the cancellation reason (§9.10.7 "free-text or categorized"). [IMPL-REC] */
    public const CANCELLATION_CATEGORIES = [
        'non_payment' => 'Non-payment',
        'school_request' => 'The school asked to leave',
        'school_closed' => 'The school closed or merged',
        'contract_end' => 'End of the service agreement',
        'other' => 'Other',
    ];

    /** The categories a school may give itself (security review S13-2): never non_payment or contract_end. */
    public const SCHOOL_CANCELLATION_CATEGORIES = ['school_request', 'school_closed', 'other'];

    public function __construct(
        private readonly ChangeTenantStatus $status,
        private readonly PublicPresence $presence,
        private readonly LifecycleNotices $notices,
        private readonly LifecycleAuthority $authority,
        private readonly AuditLogger $audit,
    ) {}

    // ---- cancellation ------------------------------------------------------------------------------------------------

    /**
     * Records a cancellation request (§9.10.1: "School or AfroLandTech initiates; cancellation date and reason are
     * recorded"). A platform user may set the date it takes effect; otherwise a platform user confirms it later. A
     * school suspended for non-payment keeps its status; the request is recorded on it the same way.
     */
    public function requestCancellation(CentralUser|SchoolUser $by, Tenant $tenant, string $category, string $reason, ?CarbonImmutable $effectiveAt = null): Tenant
    {
        $this->authorizeCancellation($by, $tenant);
        $this->requireReason($reason);
        if (! array_key_exists($category, self::CANCELLATION_CATEGORIES)) {
            throw new LifecycleRefused('Choose a cancellation category.');
        }
        if ($by instanceof SchoolUser && ! in_array($category, self::SCHOOL_CANCELLATION_CATEGORIES, true)) {
            throw new LifecycleRefused('Choose a cancellation category.');
        }
        if ($by instanceof SchoolUser && $effectiveAt !== null) {
            throw new LifecycleRefused('AfroLandTech sets the date a cancellation takes effect.');
        }
        if ($effectiveAt !== null && $effectiveAt->isBefore(CarbonImmutable::now('UTC')->startOfMinute())) {
            throw new LifecycleRefused('The cancellation date cannot be in the past. Use "Confirm cancellation now" instead.');
        }

        return $this->locked($tenant, function (Tenant $t) use ($by, $category, $reason, $effectiveAt) {
            $actor = AuditActor::fromUser($by);
            if ($t->cancellation_requested_at !== null) {
                throw new LifecycleRefused('A cancellation is already recorded for this school.');
            }

            if ($t->status === TenantStatus::Active) {
                $t = ($this->status)($t, TenantStatus::CancellationRequested, $reason, $actor);
            } elseif ($t->status === TenantStatus::Suspended && $t->suspension_cause === 'non_payment') {
                $this->status->restate($t, 'Cancellation requested while suspended for non-payment: '.$reason, $actor);
            } else {
                throw new LifecycleRefused('A cancellation can only be requested for an active school or one suspended for non-payment.');
            }

            $t->forceFill([
                'cancellation_requested_at' => CarbonImmutable::now('UTC'),
                'cancellation_requested_by' => ($by instanceof SchoolUser ? 'school:' : 'platform:').$by->getAuthIdentifier(),
                'cancellation_category' => $category,
                'cancellation_reason' => $reason,
                'cancellation_effective_at' => $effectiveAt,
            ])->save();

            $this->audit->record('tenant.cancellation_requested', $t, after: ['category' => $category, 'effective_at' => $effectiveAt?->toIso8601String(), 'initiated_by' => $by instanceof SchoolUser ? 'school' : 'platform'], reason: $reason, tenant: $t->tenantKey(), actor: $actor);
            $this->notices->record($t, 'cancellation_requested', ['effective_at' => $effectiveAt?->toIso8601String(), 'category' => $category]);

            return $t;
        });
    }

    /** §9.10.1: a cancellation can be withdrawn before Cancelled takes effect. */
    public function withdrawCancellation(CentralUser|SchoolUser $by, Tenant $tenant, string $reason): Tenant
    {
        $this->authorizeCancellation($by, $tenant);
        $this->requireReason($reason);

        return $this->locked($tenant, function (Tenant $t) use ($by, $reason) {
            if ($t->cancellation_requested_at === null || $t->cancelled_at !== null) {
                throw new LifecycleRefused('There is no cancellation that can still be withdrawn.');
            }
            // [IMPL-REC, security review S13-2; Q-131] A school withdraws only a cancellation it requested itself; one
            // started by AfroLandTech is withdrawn by AfroLandTech.
            if ($by instanceof SchoolUser && ! str_starts_with((string) $t->cancellation_requested_by, 'school:')) {
                throw new LifecycleRefused('This cancellation was started by AfroLandTech. Contact AfroLandTech to withdraw it.');
            }
            $actor = AuditActor::fromUser($by);
            if ($t->status === TenantStatus::CancellationRequested) {
                $t = ($this->status)($t, TenantStatus::Active, 'Cancellation withdrawn: '.$reason, $actor);
            } else {
                $this->status->restate($t, 'Cancellation withdrawn: '.$reason, $actor);
            }
            $this->clearCancellation($t);
            $t->save();

            $this->audit->record('tenant.cancellation_withdrawn', $t, reason: $reason, tenant: $t->tenantKey(), actor: $actor);
            $this->notices->record($t, 'cancellation_withdrawn');

            return $t;
        });
    }

    /** A platform user makes a requested cancellation take effect now (§9.10.1 Cancelled / Access Suspended). */
    public function confirmCancellation(CentralUser $by, Tenant $tenant, string $reason): Tenant
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);

        return $this->cancelNow($tenant, AuditActor::fromUser($by), $reason);
    }

    /**
     * Cancelled takes effect (scheduler on the requested date, or confirmCancellation). In ONE transaction: status
     * Suspended, the frozen D-20 timeline, the D-22 public deactivation, the notice with the export offer (§9.10.5).
     */
    public function cancelNow(Tenant $tenant, AuditActor $actor, string $reason): Tenant
    {
        return $this->locked($tenant, function (Tenant $t) use ($actor, $reason) {
            if ($t->cancellation_requested_at === null || $t->cancelled_at !== null) {
                throw new LifecycleRefused('This school has no cancellation request waiting to take effect.');
            }

            if ($t->status === TenantStatus::CancellationRequested) {
                $t = ($this->status)($t, TenantStatus::Suspended, 'Cancelled: '.$reason, $actor);
            } elseif ($t->status === TenantStatus::Suspended) {
                $this->status->restate($t, 'Cancelled (was suspended for non-payment): '.$reason, $actor);
            } else {
                throw new LifecycleRefused('This school cannot be cancelled in its current status.');
            }

            $now = CarbonImmutable::now('UTC');
            $timings = LifecycleTimings::for($t);
            $t->forceFill([
                'suspension_cause' => 'cancellation',
                'cancelled_at' => $now,
                'grace_days' => $timings->graceDays,
                'retention_days' => $timings->retentionDays,
                'final_warning_days' => $timings->finalWarningDays,
                'retention_agreement_id' => $timings->agreementId,
                'grace_ends_at' => $timings->graceEndsAt($now),
                'scheduled_deletion_at' => $timings->scheduledDeletionAt($now),
                'final_warning_at' => $timings->finalWarningAt($now),
                'final_warning_sent_at' => null,
            ])->save();

            $this->presence->deactivate($t, $actor);
            $this->audit->record('tenant.cancelled', $t, after: [
                'grace_days' => $timings->graceDays, 'retention_days' => $timings->retentionDays, 'agreement' => $timings->agreementId !== null,
                'grace_ends_at' => $t->grace_ends_at?->toIso8601String(), 'final_warning_at' => $t->final_warning_at?->toIso8601String(),
                'scheduled_deletion_at' => $t->scheduled_deletion_at?->toIso8601String(),
            ], reason: $reason, tenant: $t->tenantKey(), actor: $actor);
            $this->notices->record($t, 'cancelled', $this->dates($t));

            return $t;
        });
    }

    // ---- suspension for non-payment (§13.5) ------------------------------------------------------------------------

    public function suspendForNonPayment(CentralUser $by, Tenant $tenant, string $reason): Tenant
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);

        return $this->locked($tenant, function (Tenant $t) use ($by, $reason) {
            if ($t->status !== TenantStatus::Active) {
                throw new LifecycleRefused('Only an active school can be suspended for non-payment.');
            }
            $actor = AuditActor::fromUser($by);
            $t = ($this->status)($t, TenantStatus::Suspended, 'Suspended for non-payment: '.$reason, $actor);
            $t->forceFill(['suspension_cause' => 'non_payment'])->save();
            $this->notices->record($t, 'suspended', ['cause' => 'non_payment']);

            return $t;
        });
    }

    // ---- reactivation (§9.10.3, D-23) ------------------------------------------------------------------------------

    /**
     * Direct reactivation: a school suspended for non-payment (§13.5 "restore access after payment"), or a cancelled
     * school during grace and retention BEFORE the final warning starts (§9.10.3). After that, requestLateReactivation.
     */
    public function reactivate(CentralUser $by, Tenant $tenant, string $reason): Tenant
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);

        return $this->locked($tenant, function (Tenant $t) use ($by, $reason) {
            if (! in_array($t->status, [TenantStatus::Suspended, TenantStatus::Archived], true)) {
                throw new LifecycleRefused('Only a suspended or archived school can be reactivated.');
            }
            if ($t->cancelled_at !== null && $t->finalWarningStarted()) {
                throw new LifecycleRefused('The final deletion warning has started: reactivation now needs a settlement record and the approval of a Platform Super Administrator (D-23).');
            }

            return $this->reactivateNow($t, AuditActor::fromUser($by), $reason, null);
        });
    }

    /**
     * Q-131 / §9.10.3 (AfroLandTech, 3 December 2026): the school asks AfroLandTech to reactivate it. Authorized like a
     * school cancellation request (the individually granted subscription.request_cancellation, own school only). The
     * request informs AfroLandTech; the reactivation itself follows D-23 (direct, or late with a second Super
     * Administrator) and completes it.
     */
    public function requestReactivationBySchool(SchoolUser $by, Tenant $tenant, string $reason): SchoolReactivationRequest
    {
        $this->authorizeCancellation($by, $tenant);
        $this->requireReason($reason);

        $request = null;
        $this->locked($tenant, function (Tenant $t) use ($by, $reason, &$request) {
            if (! in_array($t->status, [TenantStatus::Suspended, TenantStatus::Archived], true)) {
                throw new LifecycleRefused('Only a suspended or cancelled school can ask to be reactivated.');
            }
            if ($t->scheduled_deletion_at !== null && ! CarbonImmutable::now('UTC')->isBefore($t->scheduled_deletion_at)) {
                throw new LifecycleRefused('The scheduled deletion time has passed: the school can no longer be reactivated (D-23).');
            }
            if (SchoolReactivationRequest::query()->where('tenant_id', $t->id)->where('status', 'pending')->exists()) {
                throw new LifecycleRefused('Your reactivation request is already with AfroLandTech.');
            }

            $request = new SchoolReactivationRequest;
            $request->forceFill([
                'tenant_id' => $t->id, 'requested_by' => 'school:'.$by->getAuthIdentifier(), 'requested_at' => CarbonImmutable::now('UTC'),
                'reason' => trim($reason), 'status' => 'pending',
            ])->save();
            $this->audit->record('tenant.reactivation_requested_by_school', $request, after: ['status' => $t->status->value], reason: $reason, tenant: $t->tenantKey(), actor: AuditActor::fromUser($by));

            return $t;
        });

        return $request;
    }

    /** AfroLandTech declines a school's reactivation request, with a reason the school sees. */
    public function declineSchoolReactivation(CentralUser $by, SchoolReactivationRequest $request, string $reason): SchoolReactivationRequest
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);

        return DB::connection('central')->transaction(function () use ($by, $request, $reason) {
            $locked = SchoolReactivationRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'pending') {
                throw new LifecycleRefused('This request is no longer waiting for a decision.');
            }
            $locked->forceFill(['status' => 'declined', 'decided_by' => $by->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => trim($reason)])->save();
            $tenant = Tenant::query()->findOrFail($locked->tenant_id);
            $this->audit->record('tenant.school_reactivation_declined', $locked, reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($by));

            return $locked;
        });
    }

    /** D-23: after the final warning starts, until the scheduled deletion timestamp, with the settlement recorded. */
    public function requestLateReactivation(CentralUser $by, Tenant $tenant, string $reason, string $settlementReference): ReactivationRequest
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);
        if (mb_strlen(trim($settlementReference)) < 3) {
            throw new LifecycleRefused('Record how the cause of the cancellation was settled (D-23).');
        }

        return DB::connection('central')->transaction(function () use ($by, $tenant, $reason, $settlementReference) {
            $t = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->requireLateWindow($t);
            if (ReactivationRequest::query()->where('tenant_id', $t->id)->where('status', 'pending')->exists()) {
                throw new LifecycleRefused('A reactivation request for this school is already waiting for approval.');
            }

            $request = new ReactivationRequest;
            $request->forceFill([
                'tenant_id' => $t->id, 'requested_by' => $by->id, 'requested_at' => CarbonImmutable::now('UTC'),
                'reason' => $reason, 'settlement_reference' => trim($settlementReference), 'valid_until' => $t->scheduled_deletion_at,
                'status' => 'pending',
            ])->save();
            $this->audit->record('tenant.reactivation_requested', $request, after: ['valid_until' => $t->scheduled_deletion_at?->toIso8601String()], reason: $reason, tenant: $t->tenantKey(), actor: AuditActor::fromUser($by));

            return $request;
        });
    }

    /** D13-2: a Platform Super Administrator who is not the requester approves, before the scheduled timestamp. */
    public function decideLateReactivation(CentralUser $by, ReactivationRequest $request, bool $approve, string $reason): ReactivationRequest
    {
        $this->authority->requireSuperAdministrator($by);
        $this->requireReason($reason);

        // Refused before any transaction, so the refusal stays in the audit log (maker-checker, D13-2).
        if ($request->requested_by === $by->id) {
            $this->audit->record('tenant.reactivation_self_approval_refused', $request, reason: $reason, actor: AuditActor::fromUser($by));
            app(SecurityAlerts::class)->raise('security.self_approval_attempt', ['operation' => 'tenant_reactivation', 'domain' => 'platform']);

            throw new LifecycleRefused('You cannot approve a reactivation you requested.');
        }

        return DB::connection('central')->transaction(function () use ($by, $request, $approve, $reason) {
            $t = Tenant::query()->lockForUpdate()->findOrFail($request->tenant_id);
            $locked = ReactivationRequest::query()->lockForUpdate()->findOrFail($request->id);
            $actor = AuditActor::fromUser($by);
            if ($locked->status !== 'pending') {
                throw new LifecycleRefused('This request is no longer waiting for a decision.');
            }
            if (! CarbonImmutable::now('UTC')->isBefore($locked->valid_until)) {
                // Marked expired by the lifecycle scheduler (expireReactivationRequests); refused here in any case.
                throw new LifecycleRefused('The scheduled deletion time has passed: the school can no longer be reactivated (D-23).');
            }

            $locked->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $this->audit->record($approve ? 'tenant.reactivation_approved' : 'tenant.reactivation_rejected', $locked, reason: $reason, tenant: $t->tenantKey(), actor: $actor);

            if ($approve) {
                $this->requireLateWindow($t);
                $this->reactivateNow($t, $actor, 'Late reactivation approved (D-23): '.$reason, $locked->settlement_reference);
            }

            return $locked;
        });
    }

    // ---- internals ---------------------------------------------------------------------------------------------------

    private function reactivateNow(Tenant $t, AuditActor $actor, string $reason, ?string $settlement): Tenant
    {
        $wasCancelled = $t->cancelled_at !== null;
        $t = ($this->status)($t, TenantStatus::Active, 'Reactivated: '.$reason, $actor);
        $this->clearCancellation($t);
        $t->forceFill(['suspension_cause' => null, 'archive_status' => 'none', 'archived_at' => null])->save();

        if ($wasCancelled) {
            $this->presence->restore($t, $actor);
        }

        // Q-131: a school's own pending request is completed by the reactivation.
        SchoolReactivationRequest::query()->where('tenant_id', $t->id)->where('status', 'pending')->update([
            'status' => 'completed', 'decided_by' => $actor->type === 'user' ? $actor->id : null, 'decided_at' => CarbonImmutable::now('UTC'),
            'decision_reason' => mb_substr('Reactivated: '.$reason, 0, 500), 'updated_at' => CarbonImmutable::now('UTC'),
        ]);
        $this->audit->record('tenant.reactivated', $t, after: ['was_cancelled' => $wasCancelled, 'settlement_reference' => $settlement], reason: $reason, tenant: $t->tenantKey(), actor: $actor);
        $this->notices->record($t, 'reactivated');

        return $t;
    }

    private function requireLateWindow(Tenant $t): void
    {
        if ($t->cancelled_at === null || ! in_array($t->status, [TenantStatus::Suspended, TenantStatus::Archived], true)) {
            throw new LifecycleRefused('This school is not in the final deletion warning stage.');
        }
        if (! $t->finalWarningStarted()) {
            throw new LifecycleRefused('The final warning has not started: reactivate the school directly.');
        }
        if (! CarbonImmutable::now('UTC')->isBefore($t->scheduled_deletion_at)) {
            throw new LifecycleRefused('The scheduled deletion time has passed: the school can no longer be reactivated (D-23).');
        }
    }

    /** "Reactivation clears the deletion date" (§9.10.3): the whole timeline goes; the history keeps it. */
    private function clearCancellation(Tenant $t): void
    {
        $t->forceFill([
            'cancellation_requested_at' => null, 'cancellation_requested_by' => null, 'cancellation_category' => null,
            'cancellation_reason' => null, 'cancellation_effective_at' => null, 'cancelled_at' => null, 'grace_days' => null,
            'retention_days' => null, 'final_warning_days' => null, 'retention_agreement_id' => null, 'grace_ends_at' => null,
            'final_warning_at' => null, 'scheduled_deletion_at' => null, 'final_warning_sent_at' => null,
        ]);
    }

    private function authorizeCancellation(CentralUser|SchoolUser $by, Tenant $tenant): void
    {
        if ($by instanceof CentralUser) {
            $this->authority->require($by, LifecycleAuthority::LIFECYCLE);

            return;
        }

        // D13-3: a school user with the individually granted permission, for their own school only. Checked inside
        // the school's resolved context by the caller (OffboardingPage) and again here on the membership.
        if ($by->tenantId() !== $tenant->id || ! app(Permissions::class)->has($by, 'subscription.request_cancellation')) {
            throw new AuthorizationException('You are not permitted to request or withdraw a cancellation.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new LifecycleRefused('Give a reason (at least five characters).');
        }
    }

    /** @return array<string, string|null> */
    public function dates(Tenant $t): array
    {
        return [
            'cancelled_at' => $t->cancelled_at?->toIso8601String(),
            'grace_ends_at' => $t->grace_ends_at?->toIso8601String(),
            'final_warning_at' => $t->final_warning_at?->toIso8601String(),
            'scheduled_deletion_at' => $t->scheduled_deletion_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Closure(Tenant): Tenant  $work
     */
    private function locked(Tenant $tenant, Closure $work): Tenant
    {
        $result = DB::connection('central')->transaction(fn () => $work(Tenant::query()->lockForUpdate()->findOrFail($tenant->id)));
        $tenant->setRawAttributes($result->getAttributes(), true);

        return $result;
    }
}
