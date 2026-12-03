<?php

declare(strict_types=1);

namespace App\Modules\TenantExport;

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Backup\Exports\ManualExportUnavailable;
use App\Modules\Backup\Exports\TenantExportPipeline;
use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Manual tenant database exports (§19.1, EXP-01; D-45, D-46). A platform user with "Export tenant database"
 * (tenant.export) requests one with a mandatory reason and its category; a DIFFERENT person holding
 * tenant.export_approve approves it through the D-60 framework (ApprovalService, operation manual_tenant_export);
 * only then does the export reach the backup agent. On approval the school's administrators and Principal are notified
 * (in-app at once, delivery deadline the next business day) unless the category is a legal hold or a security
 * investigation (D-46), in which case the suppressed notice is recorded for the platform audit only.
 */
final class ManualExports
{
    public const SUBJECT_TYPE = 'export_job';

    public function __construct(
        private readonly TenantExportPipeline $pipeline,
        private readonly ApprovalService $approvals,
        private readonly LifecycleAuthority $authority,
        private readonly LifecycleNotices $notices,
        private readonly AuditLogger $audit,
    ) {}

    public function request(CentralUser $by, Tenant $tenant, string $category, string $reason, bool $includeFiles, ?int $expiryDays): ExportJob
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT);
        $categories = (array) config('alt.tenant_export.reason_categories');
        if (! array_key_exists($category, $categories)) {
            throw new LifecycleRefused('Choose the reason category of this export.');
        }
        if (mb_strlen(trim($reason)) < 10) {
            throw new LifecycleRefused('Explain why this export is needed (at least ten characters, §19.1 "mandatory reason").');
        }
        // §19.1: a manual export follows the backup retention policy (ADR 0014 B11: kept until an operator removes it)
        // unless a shorter expiry is set (architecture review A-4). A set expiry is 1 to manual_max_expiry_days.
        $max = (int) config('alt.tenant_export.manual_max_expiry_days');
        if ($expiryDays !== null && ($expiryDays < 1 || $expiryDays > $max)) {
            throw new LifecycleRefused("A shorter expiry is between 1 and {$max} days; leave it empty to follow the backup retention policy.");
        }

        return DB::connection('central')->transaction(function () use ($by, $tenant, $category, $reason, $includeFiles, $expiryDays) {
            $suppress = in_array($category, (array) config('alt.tenant_export.notice_suppressed_for'), true);
            try {
                $job = $this->pipeline->requestManual($tenant, $by->id, trim($reason), $category, $includeFiles, $suppress, $expiryDays === null ? null : CarbonImmutable::now('UTC')->addDays($expiryDays));
            } catch (ManualExportUnavailable $e) {
                throw new LifecycleRefused($e->getMessage());
            }

            $request = $this->approvals->open($by, ApprovalOperation::ManualTenantExport, self::SUBJECT_TYPE, $job->id, $this->payload($job), trim($reason));
            $job->forceFill(['approval_request_id' => $request->id])->save();
            $this->audit->record('tenant_export.manual_requested', $job, after: ['category' => $category, 'include_files' => $includeFiles, 'expiry_days' => $expiryDays, 'notice_suppressed' => $suppress],
                reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($by));

            return $job;
        });
    }

    /** D-45: the approver is never the requester (ApprovalService refuses, audits and raises a security event). */
    public function approve(CentralUser $by, ExportJob $job, string $reason): ExportJob
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT_APPROVE);
        $this->refuseSelfDecision($by, $job, $reason, true);

        return DB::connection('central')->transaction(function () use ($by, $job, $reason) {
            $locked = ExportJob::query()->lockForUpdate()->findOrFail($job->id);
            $request = $this->approvalOf($locked);
            if ($locked->status !== 'pending_approval') {
                throw new LifecycleRefused('This export is no longer waiting for approval.');
            }

            $request = $this->approvals->approve($by, $request, $this->payload($locked), $reason);
            if ($request->status !== ApprovalStatus::Approved) {
                return $locked;
            }
            $this->approvals->consume($by, $request, ApprovalOperation::ManualTenantExport, self::SUBJECT_TYPE, $locked->id, $this->payload($locked));
            $this->pipeline->release($locked, $by->id, $request->id);

            $tenant = Tenant::query()->findOrFail($locked->tenant_id);
            $suppressedFor = $locked->notice_suppressed ? $locked->reason_category : null;
            $this->notices->record($tenant, 'manual_export', [
                'reason_category' => (string) config('alt.tenant_export.reason_categories.'.$locked->reason_category),
                'include_files' => $locked->include_files,
                'approved_at' => $locked->approved_at?->toIso8601String(),
            ], self::SUBJECT_TYPE, $locked->id, $suppressedFor);

            $this->audit->record('tenant_export.manual_approved', $locked, after: ['notice' => $suppressedFor === null ? 'sent' : 'suppressed:'.$suppressedFor],
                reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($by));

            return $locked;
        });
    }

    public function reject(CentralUser $by, ExportJob $job, string $reason): ExportJob
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT_APPROVE);
        $this->refuseSelfDecision($by, $job, $reason, false);

        return DB::connection('central')->transaction(function () use ($by, $job, $reason) {
            $locked = ExportJob::query()->lockForUpdate()->findOrFail($job->id);
            if ($locked->status !== 'pending_approval') {
                throw new LifecycleRefused('This export is no longer waiting for approval.');
            }
            $this->approvals->reject($by, $this->approvalOf($locked), $reason);
            $locked->forceFill(['status' => 'rejected', 'error' => 'Rejected by the approver'])->save();
            $this->audit->record('tenant_export.manual_rejected', $locked, reason: $reason, tenant: Tenant::query()->findOrFail($locked->tenant_id)->tenantKey(), actor: AuditActor::fromUser($by));

            return $locked;
        });
    }

    /**
     * The requester deciding their own export: handed to ApprovalService OUTSIDE any transaction, so its refusal audit
     * entry and security alert are kept (it always throws for the requester).
     */
    private function refuseSelfDecision(CentralUser $by, ExportJob $job, string $reason, bool $approve): void
    {
        if ($job->requested_by !== null && hash_equals($job->requested_by, $by->id)) {
            $request = $this->approvalOf($job);
            try {
                // Records approval.self_approval_refused and raises the security alert, then refuses.
                $approve ? $this->approvals->approve($by, $request, $this->payload($job), $reason) : $this->approvals->reject($by, $request, $reason);
            } catch (AuthorizationException) {
                // Shown as a plain message on the exports page instead of an error page.
            }

            throw new LifecycleRefused('You cannot decide an export you requested (D-45).');
        }
    }

    /** @return array<string, mixed> */
    private function payload(ExportJob $job): array
    {
        return [
            'tenant_id' => $job->tenant_id, 'include_files' => $job->include_files, 'reason_category' => $job->reason_category,
            'expires_at' => $job->expires_at?->toIso8601String(), 'requested_by' => $job->requested_by,
        ];
    }

    private function approvalOf(ExportJob $job): CentralApprovalRequest
    {
        $request = $job->approval_request_id === null ? null : CentralApprovalRequest::query()->find($job->approval_request_id);

        return $request instanceof CentralApprovalRequest ? $request : throw new LifecycleRefused('This export has no approval request.');
    }
}
