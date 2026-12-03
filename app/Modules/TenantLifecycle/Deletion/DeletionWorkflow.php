<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use App\Modules\Backup\Exports\ManualExportUnavailable;
use App\Modules\Backup\Exports\TenantExportPipeline;
use App\Modules\Backup\Models\ExportJob;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Classification\DataClassifications;
use App\Modules\TenantLifecycle\Models\DeletionApproval;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Authorized deletion approval (§9.10.8, OFF-06, D-21; §18.5 maker-checker):
 *
 * 1. raise():   the scheduler raises the request when the school reaches its scheduled deletion date (never deletes).
 * 2. submit():  a platform user with tenant.lifecycle reviews it and submits it with a reason; this queues the
 *               pre-deletion backup through the tenant export pipeline (§9.10.5). That user is the requester.
 * 3. decide():  two DIFFERENT people, neither the requester: a Platform Super Administrator and a holder of
 *               tenant.approve_deletion (D-21). One rejection rejects the request; a new one can be submitted.
 * 4. Execution: ExecuteTenantDeletion (queue/CLI only), after both approvals AND a successful pre-deletion backup.
 *
 * D-21 needs two approver capacities, which the single-permission D-60 framework cannot express, so the decisions are
 * kept in deletion_approvals (append-only) with the framework's rules: no self-approval (audited, security alert),
 * the approver's rights are checked at decision time, one decision per person.
 */
final class DeletionWorkflow
{
    public function __construct(
        private readonly LifecycleAuthority $authority,
        private readonly TenantExportPipeline $pipeline,
        private readonly DataClassifications $classifications,
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
    ) {}

    /** Called by the lifecycle scheduler inside the transaction that moves the school to Pending Deletion. */
    public function raise(Tenant $tenant): DeletionRequest
    {
        $open = DeletionRequest::openFor($tenant->id);
        if ($open !== null) {
            return $open;
        }

        $request = new DeletionRequest;
        $request->forceFill([
            'tenant_id' => $tenant->id, 'status' => 'raised', 'raised_at' => CarbonImmutable::now('UTC'),
            'scheduled_deletion_at' => $tenant->scheduled_deletion_at ?? CarbonImmutable::now('UTC'),
        ])->save();
        $this->audit->record('tenant.deletion_raised', $request, after: ['scheduled_deletion_at' => $request->scheduled_deletion_at->toIso8601String()],
            tenant: $tenant->tenantKey(), actor: AuditActor::system('Lifecycle scheduler'));

        return $request;
    }

    /** A platform user raises a new request after a rejection (the school stays Pending Deletion). */
    public function raiseAgain(CentralUser $by, Tenant $tenant): DeletionRequest
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        if ($tenant->status !== TenantStatus::PendingDeletion) {
            throw new LifecycleRefused('Only a school pending deletion can have a deletion request.');
        }

        return DB::connection('central')->transaction(fn () => $this->raise(Tenant::query()->lockForUpdate()->findOrFail($tenant->id)));
    }

    public function submit(CentralUser $by, DeletionRequest $request, string $reason): DeletionRequest
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        $this->requireReason($reason);

        return DB::connection('central')->transaction(function () use ($by, $request, $reason) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($request->tenant_id);
            $locked = DeletionRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'raised') {
                throw new LifecycleRefused('This deletion request has already been submitted.');
            }
            if ($tenant->status !== TenantStatus::PendingDeletion) {
                throw new LifecycleRefused('The school is not pending deletion.');
            }
            // Once a purge has started, its backup reference never changes (code review C13-1).
            if (DeletionRequest::query()->where('tenant_id', $tenant->id)->whereNotNull('purge_started_at')->exists()) {
                throw new LifecycleRefused('A deletion of this school has already started; it is resumed, never submitted again.');
            }

            // §9.10.5: the pre-deletion backup of the school database (with its files), through the one export pipeline.
            try {
                $export = $this->pipeline->request($tenant, ExportTrigger::PreDeletion, includeFiles: true);
            } catch (ManualExportUnavailable $e) {
                throw new LifecycleRefused($e->getMessage());
            }

            $locked->forceFill([
                'status' => 'awaiting_approval', 'requested_by' => $by->id, 'requested_at' => CarbonImmutable::now('UTC'),
                'request_reason' => trim($reason), 'pre_deletion_export_id' => $export->id,
                'classification_summary' => $this->classifications->summary(),
            ])->save();
            $tenant->forceFill(['pre_deletion_export_id' => $export->id])->save();
            $this->audit->record('tenant.deletion_submitted', $locked, after: ['pre_deletion_export' => $export->id], reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($by));

            return $locked;
        });
    }

    public function decide(CentralUser $by, DeletionRequest $request, bool $approve, string $reason): DeletionRequest
    {
        $this->requireReason($reason);
        $actor = AuditActor::fromUser($by);

        // Never the requester (§9.10.8). Refused before any transaction so the refusal stays in the audit log.
        if ($request->requested_by !== null && hash_equals($request->requested_by, $by->id)) {
            $this->audit->record('tenant.deletion_self_approval_refused', $request, reason: $reason, actor: $actor);
            $this->alerts->raise('security.self_approval_attempt', ['operation' => 'tenant_deletion', 'domain' => 'platform']);

            throw new LifecycleRefused('You requested this deletion, so you cannot approve or reject it (D-21).');
        }

        $isSuper = $this->authority->isSuperAdministrator($by);
        $isApprover = $this->authority->allows($by, LifecycleAuthority::APPROVE_DELETION, FeatureAction::Write);
        if (! $isSuper && ! $isApprover) {
            throw new AuthorizationException('Only a Platform Super Administrator or a holder of "approve tenant deletion" can decide this request.');
        }

        $result = DB::connection('central')->transaction(function () use ($by, $request, $approve, $reason, $isSuper, $isApprover, $actor) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($request->tenant_id);
            $locked = DeletionRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'awaiting_approval') {
                throw new LifecycleRefused('This deletion request is not waiting for approval.');
            }
            // Again on the locked row (security review S13-6, code review C13-8): a submit racing this decision.
            if ($locked->requested_by !== null && hash_equals($locked->requested_by, $by->id)) {
                throw new LifecycleRefused('You requested this deletion, so you cannot approve or reject it (D-21).');
            }
            $decided = $locked->approvals()->get();
            if ($decided->contains('approver_id', $by->id)) {
                throw new LifecycleRefused('You have already decided this request; a second, different person must decide.');
            }

            // The capacity this person fills: the Super Administrator place first, else the approver place.
            $taken = $decided->where('decision', 'approved')->pluck('capacity')->all();
            $capacity = match (true) {
                $isSuper && ! in_array(DeletionApproval::SUPER_ADMINISTRATOR, $taken, true) => DeletionApproval::SUPER_ADMINISTRATOR,
                $isApprover && ! in_array(DeletionApproval::DELETION_APPROVER, $taken, true) => DeletionApproval::DELETION_APPROVER,
                default => null,
            };
            if ($capacity === null) {
                throw new LifecycleRefused($isSuper && ! $isApprover
                    ? 'A Platform Super Administrator has already approved; the second approval must come from a holder of "approve tenant deletion".'
                    : 'A holder of "approve tenant deletion" has already approved; the second approval must come from a Platform Super Administrator.');
            }

            $row = new DeletionApproval;
            $row->forceFill(['deletion_request_id' => $locked->id, 'approver_id' => $by->id, 'capacity' => $capacity,
                'decision' => $approve ? 'approved' : 'rejected', 'reason' => trim($reason), 'decided_at' => CarbonImmutable::now('UTC')])->save();

            if (! $approve) {
                $locked->forceFill(['status' => 'rejected'])->save();
                $this->audit->record('tenant.deletion_rejected', $locked, after: ['capacity' => $capacity], reason: $reason, tenant: $tenant->tenantKey(), actor: $actor);

                return $locked;
            }

            $taken[] = $capacity;
            $complete = in_array(DeletionApproval::SUPER_ADMINISTRATOR, $taken, true) && in_array(DeletionApproval::DELETION_APPROVER, $taken, true);
            if ($complete) {
                $locked->forceFill(['status' => 'approved', 'approved_at' => CarbonImmutable::now('UTC')])->save();
            }
            $this->audit->record('tenant.deletion_approved', $locked, after: ['capacity' => $capacity, 'complete' => $complete], reason: $reason, tenant: $tenant->tenantKey(), actor: $actor);

            return $locked;
        });

        if ($result->status === 'approved') {
            // Execution happens on the queue (provisioning-level rights never run in a web request, D5-2). It waits
            // for the pre-deletion backup; the lifecycle scheduler re-dispatches until it can run.
            ExecuteTenantDeletionJob::dispatch($result->id)->afterCommit();
        }

        return $result;
    }

    /**
     * §9.10.5 "immediately before Permanent Deletion executes" [IMPL-REC, code review C13-6]: called by the execution
     * when the pre-deletion backup is older than alt.lifecycle.pre_deletion_backup_max_age_hours. A new pre-deletion
     * backup is queued through the one export pipeline; the deletion waits for it. Never after the purge started.
     */
    public function refreshBackup(DeletionRequest $request): ExportJob
    {
        return DB::connection('central')->transaction(function () use ($request) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($request->tenant_id);
            $locked = DeletionRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->purge_started_at !== null) {
                throw new LifecycleRefused('The purge has started: the pre-deletion backup is no longer replaced.');
            }
            $current = $locked->pre_deletion_export_id === null ? null : ExportJob::query()->find($locked->pre_deletion_export_id);
            if ($current !== null && in_array($current->status, ['queued', 'running', 'pending_approval'], true)) {
                return $current;
            }

            try {
                $export = $this->pipeline->request($tenant, ExportTrigger::PreDeletion, includeFiles: true);
            } catch (ManualExportUnavailable $e) {
                throw new LifecycleRefused($e->getMessage());
            }
            $locked->forceFill(['pre_deletion_export_id' => $export->id])->save();
            $tenant->forceFill(['pre_deletion_export_id' => $export->id])->save();
            $this->audit->record('tenant.deletion_backup_refreshed', $locked, before: ['pre_deletion_export' => $current?->id], after: ['pre_deletion_export' => $export->id],
                tenant: $tenant->tenantKey(), actor: AuditActor::system('Tenant deletion'));

            return $export;
        });
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new LifecycleRefused('Give a reason (at least five characters).');
        }
    }
}
