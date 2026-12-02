<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One restore of one school into an isolated alt_restore_* database, with its timings and checks (BAK-02, §19.3
 * "results recorded"). The application creates it and records the verification; the agent performs the restore.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $requested_by
 * @property string $reason
 * @property CarbonImmutable|null $point_in_time
 * @property string $target_database
 * @property bool $verify_others
 * @property RestoreStatus $status
 * @property string|null $source_backup_run_id
 * @property int|null $binlog_files_applied
 * @property CarbonImmutable|null $last_event_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $verified_at
 * @property int|null $restore_seconds
 * @property int|null $total_seconds
 * @property int|null $rpo_window_seconds
 * @property array<string, array{rows?: int, checksum?: string}>|null $checksums
 * @property bool|null $checksums_match
 * @property bool|null $others_unchanged
 * @property bool|null $smoke_login_ok
 * @property array<string, mixed>|null $verification
 * @property string|null $error
 * @property CarbonImmutable $created_at
 * @property-read Tenant $tenant
 * @property-read BackupRun|null $sourceBackup
 */
final class RestoreDrill extends CentralModel
{
    protected $table = 'restore_drills';

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => RestoreStatus::class,
            'point_in_time' => 'immutable_datetime',
            'last_event_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'restored_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'verify_others' => 'boolean',
            'checksums' => 'array',
            'checksums_match' => 'boolean',
            'others_unchanged' => 'boolean',
            'smoke_login_ok' => 'boolean',
            'verification' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<BackupRun, $this> */
    public function sourceBackup(): BelongsTo
    {
        return $this->belongsTo(BackupRun::class, 'source_backup_run_id');
    }
}
