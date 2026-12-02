<?php

declare(strict_types=1);

namespace App\Modules\Backup\Restore;

use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Backup\Models\RestoreStatus;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Encryption\FieldEncrypter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use LogicException;
use Throwable;

/**
 * Verifies a school database the backup agent restored into an isolated alt_restore_* copy (Prompt 11 task 4):
 * per-table row counts and CHECKSUM TABLE (compared with an expected set when one is given), an application smoke
 * login, a decryption check of encrypted fields with the current keys, and the timings against the D-36 targets.
 *
 * It is the only user of the restore_verification connection (arch test). That connection's MySQL account has rights
 * on alt_restore_* schemas only, and the target name is checked here as well, so a verification can never read a live
 * school. The restored copy is deliberately NOT a registered tenant, so the smoke login uses the application's own
 * identifier rules and password hasher against the restored users table instead of the HTTP sign-in path (which would
 * resolve the live school).
 */
final class RestoreVerifier
{
    public const CONNECTION = 'restore_verification';

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly Hasher $hasher,
        private readonly FieldEncrypter $fields,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, array{rows?: int, checksum?: string}>|null  $expected
     * @param  array{identifier: string, password: string}|null  $smoke
     */
    public function verify(RestoreDrill $drill, ?array $expected, ?array $smoke): RestoreDrill
    {
        if ($drill->status !== RestoreStatus::Restored) {
            throw new LogicException('Only a restored copy can be verified.');
        }

        try {
            $connection = $this->connect($drill->target_database);
            $checksums = $this->checksums($connection, $drill->target_database);
            $smokeResult = $this->smokeLogin($connection, $smoke);
            $decrypt = $this->decryptCheck($connection);
        } finally {
            $this->db->purge(self::CONNECTION);
        }

        $match = $expected === null ? null : $this->sameChecksums($expected, $checksums);
        $agentMatch = $drill->checksums === null ? null : $this->sameChecksums($drill->checksums, $checksums);
        $now = CarbonImmutable::now('UTC');
        $ok = $smokeResult['ok'] && $decrypt['ok'] && $match !== false && $agentMatch !== false && $drill->others_unchanged !== false;

        $drill->forceFill([
            'status' => $ok ? RestoreStatus::Verified : RestoreStatus::Failed,
            'verified_at' => $now,
            'total_seconds' => (int) $drill->created_at->diffInSeconds($now),
            // Data-loss window of a "latest" restore: the request (failure) time minus the newest event recovered.
            'rpo_window_seconds' => $drill->point_in_time === null && $drill->last_event_at !== null
                ? max(0, (int) $drill->last_event_at->diffInSeconds($drill->created_at)) : null,
            'checksums_match' => $match,
            'smoke_login_ok' => $smokeResult['ok'],
            'verification' => [
                'tables' => count($checksums),
                'rows' => array_sum(array_map(fn (array $t) => $t['rows'], $checksums)),
                'agent_checksums_match' => $agentMatch,
                'smoke_login' => $smokeResult['detail'],
                'field_decryption' => $decrypt['detail'],
                'rto_target_seconds' => (int) config('alt.backup.targets.rto_school_seconds'),
                'rpo_target_seconds' => (int) config('alt.backup.targets.rpo_database_seconds'),
            ],
            'error' => $ok ? null : 'Verification failed: see verification details.',
        ])->save();

        $this->audit->record('backup.restore_verified', $drill, after: ['status' => $drill->status->value, 'total_seconds' => $drill->total_seconds],
            actor: AuditActor::system('Restore verifier'));

        return $drill;
    }

    /** Drops the isolated copy (it holds a full school's data) and records it. */
    public function cleanUp(RestoreDrill $drill): void
    {
        try {
            $name = $this->checkedName($drill->target_database);
            $this->connect(null)->statement("DROP DATABASE IF EXISTS `{$name}`");
        } finally {
            $this->db->purge(self::CONNECTION);
        }

        if ($drill->status === RestoreStatus::Verified) {
            $drill->forceFill(['status' => RestoreStatus::Cleaned])->save();
        }
        $this->audit->record('backup.restore_cleaned', $drill, actor: AuditActor::system('Restore verifier'));
    }

    /**
     * @return array<string, array{rows: int, checksum: string}>
     */
    public function checksums(Connection $connection, string $database): array
    {
        $name = $this->checkedName($database);
        $tables = array_map(fn (object $r) => (string) $r->t, $connection->select(
            "SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name", [$name]));

        $out = [];
        foreach ($tables as $table) {
            $quoted = '`'.$name.'`.`'.str_replace('`', '``', $table).'`';
            $sum = $connection->selectOne("CHECKSUM TABLE {$quoted}");
            $rows = $connection->selectOne("SELECT COUNT(*) AS c FROM {$quoted}");
            $out[$table] = ['rows' => (int) $rows->c, 'checksum' => (string) ((array) $sum)['Checksum']];
        }

        return $out;
    }

    /**
     * @param  array<string, array{rows?: int, checksum?: string}>  $a
     * @param  array<string, array{rows?: int, checksum?: string}>  $b
     */
    private function sameChecksums(array $a, array $b): bool
    {
        $norm = fn (array $set) => collect($set)->map(fn ($t) => [(int) ($t['rows'] ?? -1), (string) ($t['checksum'] ?? '')])->sortKeys()->all();

        return $norm($a) === $norm($b);
    }

    /**
     * @param  array{identifier: string, password: string}|null  $smoke
     * @return array{ok: bool, detail: string}
     */
    private function smokeLogin(Connection $connection, ?array $smoke): array
    {
        $users = $connection->table('users');

        if ($smoke === null) {
            // No credentials given: the users table must be readable, have an active account, and hold password hashes
            // the application's hasher recognises.
            $row = (clone $users)->where('status', 'active')->first(['password']);
            $ok = $row !== null && $this->hasher->info((string) $row->password)['algoName'] !== 'unknown';

            return ['ok' => $ok, 'detail' => $ok ? 'structural: active account with a recognised password hash' : 'structural: no usable active account'];
        }

        // The same identifier rule as sign-in (SchoolIdentifier): username, or email in lower case.
        $identifier = trim($smoke['identifier']);
        $row = (clone $users)->where('username', $identifier)->orWhere('email', mb_strtolower($identifier))->first(['password', 'status']);
        $ok = $row !== null && $row->status === 'active' && $this->hasher->check($smoke['password'], (string) $row->password);

        return ['ok' => $ok, 'detail' => $ok ? 'credential check passed' : 'credential check failed'];
    }

    /** @return array{ok: bool, detail: string} */
    private function decryptCheck(Connection $connection): array
    {
        $row = $connection->table('mfa_factors')->whereNotNull('totp_secret')->first(['totp_secret']);

        if ($row === null) {
            return ['ok' => true, 'detail' => 'no encrypted field to check'];
        }

        try {
            $this->fields->decrypt((string) $row->totp_secret);

            return ['ok' => true, 'detail' => 'encrypted field decrypts with the current key'];
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'encrypted field does not decrypt with the current key'];
        }
    }

    private function checkedName(string $database): string
    {
        $prefix = (string) config('alt.backup.restore_prefix');

        if (preg_match('/^'.preg_quote($prefix, '/').'[0-9a-hjkmnp-tv-z]{26}$/', $database) !== 1) {
            throw new LogicException('A restore target is always an alt_restore_<ULID> database.');
        }

        return $database;
    }

    private function connect(?string $database): Connection
    {
        if ($database !== null) {
            $this->checkedName($database);
        }
        if (app()->runningInConsole() === false) {
            throw new LogicException('Restore verification runs from the console or a queue worker, never in a web request.');
        }

        config(['database.connections.'.self::CONNECTION.'.database' => $database]);
        // Security review S11-2: in production the password lives only in a file readable by the operator and the
        // backup agent, read here at connect time, so PHP-FPM and `config:cache` never see it.
        $file = getenv('ALT_RESTORE_PASSWORD_FILE');
        if (is_string($file) && $file !== '') {
            if (! is_readable($file)) {
                throw new LogicException('ALT_RESTORE_PASSWORD_FILE is not readable.');
            }
            config(['database.connections.'.self::CONNECTION.'.password' => trim((string) file_get_contents($file))]);
        } elseif (! app()->environment(['local', 'testing', 'development'])) {
            // Security re-review R-2: outside development the file is the only accepted source.
            throw new LogicException('Set ALT_RESTORE_PASSWORD_FILE: the restore password is only read from that file outside development.');
        }
        $this->db->purge(self::CONNECTION);

        return $this->db->connection(self::CONNECTION);
    }
}
