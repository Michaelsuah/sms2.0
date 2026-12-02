<?php

declare(strict_types=1);

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Models\BackupRun;
use Illuminate\Console\Command;

/**
 * php artisan backup:assert-recent: exit 0 only if a successful central backup with the given trigger finished within
 * the last N minutes. The deployment procedure runs it after `alt-backup central pre_deployment` and before any
 * migration that changes the central structure (§19.3 "a backup before every deployment that changes its structure").
 */
final class AssertRecentBackupCommand extends Command
{
    protected $signature = 'backup:assert-recent {--trigger=pre_deployment : scheduled or pre_deployment} {--within=60 : Minutes}';

    protected $description = 'Fail unless a successful central backup finished recently (pre-deployment gate)';

    public function handle(): int
    {
        $trigger = (string) $this->option('trigger');
        $within = max(1, (int) $this->option('within'));

        if (! in_array($trigger, ['scheduled', 'pre_deployment'], true)) {
            $this->error('--trigger is scheduled or pre_deployment.');

            return self::FAILURE;
        }

        $run = BackupRun::query()->where('kind', 'central')->where('trigger', $trigger)->where('status', 'succeeded')
            ->where('finished_at', '>=', now('UTC')->subMinutes($within))->orderByDesc('finished_at')->first();

        if ($run === null) {
            $this->error("No successful {$trigger} central backup in the last {$within} minutes. Run: alt-backup central {$trigger}");

            return self::FAILURE;
        }

        $this->info("Central backup {$run->id} finished at {$run->finished_at?->toDateTimeString()} UTC (snapshot ".substr((string) $run->snapshot_id, 0, 8).').');

        return self::SUCCESS;
    }
}
