<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * §19.1 export history: one school's database per export (EXP-01). Created by the agent (scheduled) or by the
 * application through TenantExportPipeline (system triggers; manual from Prompt 13 with D-45 approval); executed and
 * completed by the agent.
 *
 * @property string $id
 * @property string $tenant_id
 * @property ExportTrigger $trigger
 * @property bool $include_files
 * @property string|null $requested_by
 * @property string|null $approved_by
 * @property string|null $reason
 * @property string $status queued | running | succeeded | failed | expired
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
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
