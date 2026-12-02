<?php

declare(strict_types=1);

namespace App\Modules\Backup\Exports;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;

/**
 * The application side of the §19.1 tenant export pipeline (EXP-01; ADR 0014). An export is ONE school's database
 * (optionally with that school's files), queued as an export_jobs row and executed by the backup agent, which is the
 * only component with the database rights to dump a school. Nightly scheduled exports are queued by the agent itself.
 *
 * No manual trigger exists in this prompt: a manual export needs the D-45 two-person approval, the mandatory reason
 * and the D-46 school notice, which Prompt 13 builds. Until then request() refuses it (ManualExportUnavailable).
 */
final class TenantExportPipeline
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function request(Tenant $tenant, ExportTrigger $trigger, bool $includeFiles = false): ExportJob
    {
        if ($trigger !== ExportTrigger::PreDeletion) {
            // Scheduled exports are queued by the agent; manual ones need Prompt 13's approval workflow.
            throw new ManualExportUnavailable("The {$trigger->value} trigger cannot be requested here.");
        }

        if ($tenant->database?->status !== TenantDatabaseStatus::Ready) {
            throw new ManualExportUnavailable('This school has no provisioned database to export.');
        }

        $job = new ExportJob;
        $job->forceFill([
            'tenant_id' => $tenant->id,
            'trigger' => $trigger,
            'include_files' => $includeFiles,
            'status' => 'queued',
        ])->save();

        $this->audit->record('backup.export_requested', $job, after: ['trigger' => $trigger->value, 'include_files' => $includeFiles],
            actor: AuditActor::system('Tenant export pipeline'));

        return $job;
    }
}
