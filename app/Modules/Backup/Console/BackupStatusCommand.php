<?php

declare(strict_types=1);

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Models\BackupRun;
use Illuminate\Console\Command;

/**
 * php artisan backup:status: the newest scheduled run per kind and database, flagged when it failed or is older than
 * alt.backup.stale_after_seconds (BAK-01). Exit code 1 when anything needs attention, so it can be used in checks.
 */
final class BackupStatusCommand extends Command
{
    protected $signature = 'backup:status';

    protected $description = 'Show the newest backup of each database and flag failed or missing backups';

    public function handle(): int
    {
        $stale = now('UTC')->subSeconds((int) config('alt.backup.stale_after_seconds'));
        $latest = BackupRun::query()->where('trigger', 'scheduled')->whereIn('status', ['succeeded', 'failed', 'expired'])
            ->orderByDesc('started_at')->get()
            ->unique(fn (BackupRun $r) => $r->kind.'|'.$r->database_name);

        if ($latest->isEmpty()) {
            $this->warn('No backup has been recorded yet.');

            return self::FAILURE;
        }

        $attention = false;
        $rows = $latest->map(function (BackupRun $r) use ($stale, &$attention) {
            $flag = match (true) {
                $r->status === 'failed' => 'FAILED',
                $r->finished_at === null || $r->finished_at->lt($stale) => 'STALE',
                default => 'ok',
            };
            $attention = $attention || $flag !== 'ok';

            return [$r->kind, $r->database_name ?? '—', $r->status, $r->finished_at?->toDateTimeString() ?? '—', $r->size_bytes ?? '—', $flag];
        })->values()->all();

        $this->table(['Kind', 'Database', 'Status', 'Finished (UTC)', 'Bytes', 'Check'], $rows);

        return $attention ? self::FAILURE : self::SUCCESS;
    }
}
