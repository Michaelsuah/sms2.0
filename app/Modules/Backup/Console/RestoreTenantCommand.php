<?php

declare(strict_types=1);

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Backup\Models\RestoreStatus;
use App\Modules\Backup\Restore\RestoreRequests;
use App\Modules\Backup\Restore\RestoreVerifier;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

/**
 * php artisan backup:restore-tenant {tenant} {point-in-time?} (Prompt 11 task 4; BAK-02, §19.3, D-36).
 *
 * Restores ONE school into a new isolated database alt_restore_<id> (never over the live one), waits for the backup
 * agent, then verifies the copy (checksums, smoke login, decryption) and records the timings against the RTO/RPO
 * targets. The isolated copy is dropped afterwards unless --keep is given. The smoke-login password is read from the
 * ALT_RESTORE_SMOKE_PASSWORD environment variable or asked for, never taken from the command line.
 */
final class RestoreTenantCommand extends Command
{
    protected $signature = 'backup:restore-tenant
        {tenant : School key (for example demo1) or school code}
        {point-in-time? : UTC time to restore to, "YYYY-MM-DD HH:MM:SS" (inclusive); omit for the newest shipped binlog}
        {--reason= : Why (recorded in the restore history and the audit log)}
        {--expect= : JSON file of expected per-table row counts and checksums (restore drills)}
        {--smoke-user= : Username or email for the smoke login (password from ALT_RESTORE_SMOKE_PASSWORD or prompt)}
        {--verify-others : Checksum every other database before and after the restore (quiet systems and drills only)}
        {--keep : Keep the isolated copy instead of dropping it after verification}
        {--report= : Write the drill result as JSON to this path}';

    protected $description = 'Restore one school into an isolated database and verify it (never over the live database)';

    public function handle(RestoreRequests $requests, RestoreVerifier $verifier): int
    {
        $key = (string) $this->argument('tenant');
        $tenant = Tenant::findByKey($key) ?? Tenant::query()->where('school_code', strtoupper($key))->first();

        if ($tenant === null) {
            $this->error('No school with this key or code.');

            return self::FAILURE;
        }

        try {
            $pit = $this->pointInTime();
            $expected = $this->expected();
            $drill = $requests->request($tenant, $pit, (string) ($this->option('reason') ?: 'Restore test (backup:restore-tenant)'), (bool) $this->option('verify-others'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Restore {$drill->id} requested: {$tenant->key} into {$drill->target_database}, point in time ".($pit?->toDateTimeString() ?? 'latest').'.');
        $drill = $this->waitForAgent($drill);

        if ($drill->status === RestoreStatus::Restored) {
            try {
                $drill = $verifier->verify($drill, $expected, $this->smoke());
            } catch (Throwable $e) {
                // The copy is dropped below whatever went wrong (review should-fix 2); the reason is recorded.
                $drill->forceFill(['status' => RestoreStatus::Failed, 'error' => 'Verification stopped: '.$e::class])->save();
            }
        }

        if (! $this->option('keep') && in_array($drill->status, [RestoreStatus::Verified, RestoreStatus::Failed], true) && $drill->restored_at !== null) {
            try {
                $verifier->cleanUp($drill);
                $drill->refresh();
            } catch (Throwable $e) {
                $this->warn('The isolated copy could not be dropped: '.$e::class);
            }
        }

        $this->report($drill);

        return in_array($drill->status, [RestoreStatus::Verified, RestoreStatus::Cleaned], true) ? self::SUCCESS : self::FAILURE;
    }

    private function pointInTime(): ?CarbonImmutable
    {
        $value = $this->argument('point-in-time');

        if ($value === null || $value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $value) !== 1) {
            throw new InvalidArgumentException('The point in time is "YYYY-MM-DD HH:MM:SS" in UTC.');
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', (string) $value, 'UTC') ?: throw new InvalidArgumentException('Invalid point in time.');
    }

    /** @return array<string, array{rows?: int, checksum?: string}>|null */
    private function expected(): ?array
    {
        $path = $this->option('expect');

        if ($path === null || $path === '') {
            return null;
        }
        if (! is_file((string) $path)) {
            throw new InvalidArgumentException('The --expect file does not exist.');
        }

        $data = json_decode((string) file_get_contents((string) $path), true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('The --expect file is not a JSON object of tables.');
        }

        return $data;
    }

    /** @return array{identifier: string, password: string}|null */
    private function smoke(): ?array
    {
        $user = $this->option('smoke-user');

        if ($user === null || $user === '') {
            return null;
        }

        $password = getenv('ALT_RESTORE_SMOKE_PASSWORD');
        $password = is_string($password) && $password !== '' ? $password : (string) $this->secret('Smoke-login password');

        return ['identifier' => (string) $user, 'password' => $password];
    }

    private function waitForAgent(RestoreDrill $drill): RestoreDrill
    {
        $deadline = time() + (int) config('alt.backup.restore_wait_seconds');
        $poll = max(1, (int) config('alt.backup.restore_poll_seconds'));

        while (! in_array($drill->refresh()->status, [RestoreStatus::Restored, RestoreStatus::Failed], true)) {
            if (time() >= $deadline) {
                $drill->forceFill(['status' => RestoreStatus::Failed, 'error' => 'The backup agent did not finish within the wait time.'])->save();

                break;
            }
            sleep($poll);
        }

        return $drill;
    }

    private function report(RestoreDrill $drill): void
    {
        $rto = (int) config('alt.backup.targets.rto_school_seconds');
        $rpo = (int) config('alt.backup.targets.rpo_database_seconds');
        $result = [
            'drill' => $drill->id,
            'school' => $drill->tenant->key,
            'status' => $drill->status->value,
            'point_in_time' => $drill->point_in_time?->toDateTimeString() ?? 'latest',
            'source_backup_run' => $drill->source_backup_run_id,
            'source_backup_finished_at' => $drill->sourceBackup?->finished_at?->toDateTimeString(),
            'binlog_files_applied' => $drill->binlog_files_applied,
            'last_event_at' => $drill->last_event_at?->toDateTimeString(),
            'restore_seconds' => $drill->restore_seconds,
            'total_seconds' => $drill->total_seconds,
            'rto_target_seconds' => $rto,
            'within_rto' => $drill->total_seconds !== null ? $drill->total_seconds <= $rto : null,
            'rpo_window_seconds' => $drill->rpo_window_seconds,
            'rpo_target_seconds' => $rpo,
            'within_rpo' => $drill->rpo_window_seconds !== null ? $drill->rpo_window_seconds <= $rpo : null,
            'checksums_match' => $drill->checksums_match,
            'others_unchanged' => $drill->others_unchanged,
            'smoke_login_ok' => $drill->smoke_login_ok,
            'verification' => $drill->verification,
            'error' => $drill->error,
        ];

        $rows = [];
        foreach ($result as $check => $value) {
            if ($check !== 'verification') {
                $rows[] = [$check, is_bool($value) ? ($value ? 'yes' : 'no') : (is_scalar($value) ? (string) $value : '—')];
            }
        }
        $this->table(['Check', 'Result'], $rows);

        if ($path = $this->option('report')) {
            file_put_contents((string) $path, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        }
    }
}
