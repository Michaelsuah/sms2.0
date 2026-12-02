<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * One backup of exactly one database, one binlog shipment or one file-storage run (BAK-01, §19.3; ADR 0014).
 * Written ONLY by the backup agent (MySQL account alt_backup). The application reads these rows and never changes
 * them: a backup record that the application could edit would not be evidence.
 *
 * @property string $id
 * @property string $kind central | tenant | binlog | files
 * @property string $trigger
 * @property string|null $tenant_id
 * @property string|null $database_name
 * @property string $status running | succeeded | failed | expired
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $duration_ms
 * @property int|null $size_bytes
 * @property int|null $stored_bytes
 * @property int|null $db_size_bytes
 * @property string|null $checksum_sha256
 * @property string|null $snapshot_id
 * @property string|null $binlog_file
 * @property CarbonImmutable|null $last_event_at
 * @property string|null $error
 */
final class BackupRun extends CentralModel
{
    protected $table = 'backup_runs';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'last_event_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'duration_ms' => 'integer',
            'size_bytes' => 'integer',
            'stored_bytes' => 'integer',
            'db_size_bytes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Backup runs are recorded by the backup agent only.');
        self::saving($refuse);
        self::deleting($refuse);
    }
}
