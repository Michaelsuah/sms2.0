<?php

declare(strict_types=1);

namespace App\Modules\Backup\Exports;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * The application side of the §19.1 tenant export pipeline (EXP-01; ADR 0014, ADR 0018). An export is ONE school's
 * database (optionally with that school's files), queued as an export_jobs row and executed by the backup agent, which
 * is the only component with the database rights to dump a school. Nightly scheduled exports are queued by the agent.
 *
 * - request(): system triggers (pre-deletion, §9.10.5), queued at once.
 * - requestManual() / release(): manual exports (D-45). They wait in pending_approval and reach the agent only after a
 *   DIFFERENT person approved them (App\Modules\TenantExport\ManualExports); the agent also refuses a manual job
 *   without a distinct approver (S11-12).
 */
final class TenantExportPipeline
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function request(Tenant $tenant, ExportTrigger $trigger, bool $includeFiles = false): ExportJob
    {
        if ($trigger !== ExportTrigger::PreDeletion) {
            // Scheduled exports are queued by the agent; manual ones go through requestManual() and the D-45 approval.
            throw new ManualExportUnavailable("The {$trigger->value} trigger cannot be requested here.");
        }

        $this->requireDatabase($tenant);

        $job = new ExportJob;
        $job->forceFill([
            'tenant_id' => $tenant->id,
            'trigger' => $trigger,
            'include_files' => $includeFiles,
            'status' => 'queued',
        ])->save();

        $this->audit->record('backup.export_requested', $job, after: ['trigger' => $trigger->value, 'include_files' => $includeFiles],
            tenant: $tenant->tenantKey(), actor: AuditActor::system('Tenant export pipeline'));

        return $job;
    }

    /** A manual export waiting for its D-45 approval. Never visible to the agent until release(). */
    public function requestManual(Tenant $tenant, string $requestedBy, string $reason, string $category, bool $includeFiles, bool $suppressNotice, ?CarbonImmutable $expiresAt): ExportJob
    {
        $this->requireDatabase($tenant);

        $job = new ExportJob;
        $job->forceFill([
            'tenant_id' => $tenant->id,
            'trigger' => ExportTrigger::Manual,
            'include_files' => $includeFiles,
            'requested_by' => $requestedBy,
            'reason' => $reason,
            'reason_category' => $category,
            'notice_suppressed' => $suppressNotice,
            'expires_at' => $expiresAt,
            'status' => 'pending_approval',
        ])->save();

        return $job;
    }

    /** D-45: hands an approved manual export to the agent. The approver is recorded and is never the requester. */
    public function release(ExportJob $job, string $approvedBy, string $approvalRequestId): void
    {
        if ($job->trigger !== ExportTrigger::Manual || $job->status !== 'pending_approval') {
            throw new LogicException('Only a manual export waiting for approval can be released.');
        }
        if ($job->requested_by === null || hash_equals($job->requested_by, $approvedBy)) {
            throw new LogicException('A manual export needs an approver other than the requester (D-45).');
        }

        $job->forceFill(['approved_by' => $approvedBy, 'approval_request_id' => $approvalRequestId, 'approved_at' => CarbonImmutable::now('UTC'), 'status' => 'queued'])->save();
    }

    private function requireDatabase(Tenant $tenant): void
    {
        if ($tenant->database()->first()?->status !== TenantDatabaseStatus::Ready) {
            throw new ManualExportUnavailable('This school has no provisioned database to export.');
        }
    }
}
