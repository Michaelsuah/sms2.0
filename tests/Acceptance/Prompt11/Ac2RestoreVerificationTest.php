<?php

declare(strict_types=1);

use App\Modules\Backup\Models\RestoreStatus;
use App\Modules\Backup\Restore\RestoreRequests;
use App\Modules\Backup\Restore\RestoreVerifier;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Support\Encryption\FieldEncrypter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Prompt 11 AC2 (BAK-02, §19.3, D-36): "A single-school restore drill passes within the 4-hour RTO, with <= 1 hour
// data loss demonstrated using binlogs." The full drill (real dump, binlog replay, other schools unchanged, timings) is
// tests/backup/run.sh with its evidence in docs/evidence/dr/. This test drives the application half against a REAL
// isolated database created with the restore account: checksums, smoke login, decryption, RTO/RPO judgement, the
// failure cases, and the clean-up that drops the copy.

uses(RefreshDatabase::class);

beforeEach(function () {
    $tenant = app(RegisterTenant::class)('ac2-'.substr(bin2hex(random_bytes(3)), 0, 5));
    app(TenantProvisioner::class)->provision($tenant);
    $this->drill = app(RestoreRequests::class)->request($tenant->refresh(), null, 'AC2 restore verification');
    $this->db = $this->drill->target_database;

    config(['database.connections.restore_verification.database' => null]);
    DB::purge('restore_verification');
    $c = DB::connection('restore_verification');
    $c->statement("CREATE DATABASE `{$this->db}`");
    $c->statement("CREATE TABLE `{$this->db}`.users (id CHAR(26) PRIMARY KEY, username VARCHAR(64) NULL, email VARCHAR(191) NULL, password VARCHAR(255) NOT NULL, status VARCHAR(16) NOT NULL)");
    $c->statement("CREATE TABLE `{$this->db}`.mfa_factors (id CHAR(26) PRIMARY KEY, totp_secret TEXT NULL)");
    $c->table("{$this->db}.users")->insert(['id' => '01kaaaaaaaaaaaaaaaaaaaaaaa', 'username' => 'drill.staff', 'email' => 'drill@example.invalid', 'password' => Hash::make('drill passphrase'), 'status' => 'active']);
    $c->table("{$this->db}.mfa_factors")->insert(['id' => '01kbbbbbbbbbbbbbbbbbbbbbbb', 'totp_secret' => app(FieldEncrypter::class)->encrypt('JBSWY3DPEHPK3PXP')]);
    $this->sums = app(RestoreVerifier::class)->checksums($c, $this->db);
    DB::purge('restore_verification');

    // What the agent records when it has restored the copy (restore_drill in infra/backup/lib/restore.sh).
    $this->drill->forceFill([
        'status' => RestoreStatus::Restored, 'started_at' => now('UTC'), 'restored_at' => now('UTC'), 'restore_seconds' => 42,
        'binlog_files_applied' => 2, 'checksums' => $this->sums, 'others_unchanged' => true,
        'last_event_at' => CarbonImmutable::parse($this->drill->created_at)->subMinutes(12),
    ])->save();
});

afterEach(function () {
    config(['database.connections.restore_verification.database' => null]);
    DB::purge('restore_verification');
    DB::connection('restore_verification')->statement("DROP DATABASE IF EXISTS `{$this->db}`");
    DB::purge('restore_verification');
});

test('a restored copy with matching checksums, a working login and decryptable fields is verified within RTO and RPO', function () {
    $drill = app(RestoreVerifier::class)->verify($this->drill, $this->sums, ['identifier' => 'drill.staff', 'password' => 'drill passphrase']);

    expect($drill->status)->toBe(RestoreStatus::Verified)
        ->and($drill->checksums_match)->toBeTrue()
        ->and($drill->smoke_login_ok)->toBeTrue()
        ->and($drill->verification['field_decryption'])->toBe('encrypted field decrypts with the current key')
        ->and($drill->verification['agent_checksums_match'])->toBeTrue()
        ->and($drill->total_seconds)->toBeLessThanOrEqual(config('alt.backup.targets.rto_school_seconds'))
        ->and($drill->rpo_window_seconds)->toBe(12 * 60)
        ->and($drill->rpo_window_seconds)->toBeLessThanOrEqual(config('alt.backup.targets.rpo_database_seconds'));

    app(RestoreVerifier::class)->cleanUp($drill);
    config(['database.connections.restore_verification.database' => null]);
    DB::purge('restore_verification');
    expect($drill->refresh()->status)->toBe(RestoreStatus::Cleaned)
        ->and(DB::connection('restore_verification')->select('SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?', [$this->db]))->toBe([]);
});

test('a wrong smoke-login password fails the drill', function () {
    $drill = app(RestoreVerifier::class)->verify($this->drill, $this->sums, ['identifier' => 'drill.staff', 'password' => 'wrong']);

    expect($drill->status)->toBe(RestoreStatus::Failed)->and($drill->smoke_login_ok)->toBeFalse();
});

test('a checksum that differs from the expected set fails the drill', function () {
    $expected = $this->sums;
    $expected['users']['rows'] = 2;

    $drill = app(RestoreVerifier::class)->verify($this->drill, $expected, null);

    expect($drill->status)->toBe(RestoreStatus::Failed)->and($drill->checksums_match)->toBeFalse();
});

test('a copy that changed after the agent restored it fails the drill', function () {
    config(['database.connections.restore_verification.database' => $this->db]);
    DB::purge('restore_verification');
    DB::connection('restore_verification')->table('users')->update(['status' => 'suspended']);
    DB::purge('restore_verification');

    $drill = app(RestoreVerifier::class)->verify($this->drill, null, null);

    expect($drill->status)->toBe(RestoreStatus::Failed)
        ->and($drill->verification['agent_checksums_match'])->toBeFalse();
});

test('another school changed by the restore fails the drill', function () {
    $this->drill->forceFill(['others_unchanged' => false])->save();

    expect(app(RestoreVerifier::class)->verify($this->drill, $this->sums, null)->status)->toBe(RestoreStatus::Failed);
});

test('encrypted fields that do not decrypt with the current key fail the drill (key management, SEC-02)', function () {
    config(['database.connections.restore_verification.database' => $this->db]);
    DB::purge('restore_verification');
    DB::connection('restore_verification')->table('mfa_factors')->update(['totp_secret' => base64_encode('{"iv":"not-ours"}')]);
    $sums = app(RestoreVerifier::class)->checksums(DB::connection('restore_verification'), $this->db);
    DB::purge('restore_verification');
    $this->drill->forceFill(['checksums' => $sums])->save();

    $drill = app(RestoreVerifier::class)->verify($this->drill, null, null);

    expect($drill->status)->toBe(RestoreStatus::Failed)
        ->and($drill->verification['field_decryption'])->toBe('encrypted field does not decrypt with the current key');
});
