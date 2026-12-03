<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * §19.1 export history: one school's database per export (EXP-01). Created by the agent (scheduled) or by the
 * application through TenantExportPipeline (pre-deletion; manual ones wait in pending_approval until a different
 * person approves them, D-45, Prompt 13); executed and completed by the agent, which only claims "queued" rows.
 *
 * @property string $id
 * @property string $tenant_id
 * @property ExportTrigger $trigger
 * @property bool $include_files
 * @property string|null $requested_by
 * @property string|null $approved_by
 * @property string|null $reason
 * @property string|null $reason_category §19.1 / D-46 reason category (manual exports)
 * @property bool $notice_suppressed D-46 legal hold or security investigation: no school notice
 * @property string|null $approval_request_id central_approval_requests (D-45)
 * @property CarbonImmutable|null $approved_at
 * @property string $status pending_approval | rejected | queued | running | succeeded | failed | expired
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $size_bytes
 * @property string|null $checksum_sha256
 * @property string|null $storage_ref
 * @property string|null $backup_run_id
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $expired_at
 * @property string|null $error
 * @property-read Tenant $tenant
 */
final class ExportJob extends CentralModel
{
    protected $table = 'export_jobs';

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'trigger' => ExportTrigger::class,
            'include_files' => 'boolean',
            'notice_suppressed' => 'boolean',
            'approved_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'size_bytes' => 'integer',
        ];
    }

    public function isManual(): bool
    {
        return $this->trigger === ExportTrigger::Manual;
    }

    /** @return HasMany<ExportDownload, $this> */
    public function downloads(): HasMany
    {
        return $this->hasMany(ExportDownload::class, 'export_job_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
