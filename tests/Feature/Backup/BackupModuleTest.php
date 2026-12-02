<?php

declare(strict_types=1);

use App\Modules\Backup\Exports\ManualExportUnavailable;
use App\Modules\Backup\Exports\TenantExportPipeline;
use App\Modules\Backup\Models\BackupRun;
use App\Modules\Backup\Models\ExportJob;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Backup\Models\RestoreStatus;
use App\Modules\Backup\Restore\RestoreRequests;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Prompt 11 (BAK-01, BAK-02, EXP-01; §19, §19.1, §19.3; ADR 0014): the application side of backups. The agent's own
// behaviour (dumps, encryption, binlogs, restores) is tested end to end by tests/backup/run.sh (make backup-test).

uses(RefreshDatabase::class);

function p11Tenant(string $key, bool $provision = true)
{
    $tenant = app(RegisterTenant::class)($key.'-'.substr(bin2hex(random_bytes(3)), 0, 5));
    if ($provision) {
        app(TenantProvisioner::class)->provision($tenant);
    }

    return $tenant->refresh();
}

function p11Run(array $values): string
{
    $id = strtolower((string) Str::ulid());
    DB::connection('central')->table('backup_runs')->insert($values + [
        'id' => $id, 'trigger' => 'scheduled', 'status' => 'succeeded', 'started_at' => now('UTC'), 'finished_at' => now('UTC'),
        'created_at' => now('UTC'), 'updated_at' => now('UTC'),
    ]);

    return $id;
}

test('a manual tenant export is refused until Prompt 13 adds the D-45 two-person approval', function () {
    $tenant = p11Tenant('exp');

    expect(fn () => app(TenantExportPipeline::class)->request($tenant, ExportTrigger::Manual))->toThrow(ManualExportUnavailable::class)
        ->and(fn () => app(TenantExportPipeline::class)->request($tenant, ExportTrigger::Scheduled))->toThrow(ManualExportUnavailable::class)
        ->and(ExportJob::query()->count())->toBe(0);
});

test('a pre-deletion export queues exactly one school and is audited (§19.1)', function () {
    $tenant = p11Tenant('exp');

    $job = app(TenantExportPipeline::class)->request($tenant, ExportTrigger::PreDeletion, includeFiles: true);

    expect($job->tenant_id)->toBe($tenant->id)
        ->and($job->status)->toBe('queued')
        ->and($job->include_files)->toBeTrue()
        ->and(ExportJob::query()->count())->toBe(1)
        ->and(AuditEvent::query()->where('action', 'backup.export_requested')->where('subject_id', $job->id)->exists())->toBeTrue();
});

test('a school without a provisioned database cannot be exported', function () {
    $tenant = p11Tenant('noexp', provision: false);

    expect(fn () => app(TenantExportPipeline::class)->request($tenant, ExportTrigger::PreDeletion))->toThrow(ManualExportUnavailable::class);
});

test('a restore request always targets a new alt_restore_<id> database, never the live one', function () {
    $tenant = p11Tenant('rst');

    $drill = app(RestoreRequests::class)->request($tenant, null, 'Monthly restore test');

    expect($drill->target_database)->toBe('alt_restore_'.$drill->id)
        ->and($drill->target_database)->not->toBe($tenant->database->database)
        ->and($drill->status)->toBe(RestoreStatus::Requested)
        ->and($drill->point_in_time)->toBeNull()
        ->and(AuditEvent::query()->where('action', 'backup.restore_requested')->where('subject_id', $drill->id)->exists())->toBeTrue();
});

test('a restore request needs a reason and a point in time that is not in the future', function () {
    $tenant = p11Tenant('rst');
    $requests = app(RestoreRequests::class);

    expect(fn () => $requests->request($tenant, null, 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $requests->request($tenant, CarbonImmutable::now('UTC')->addHour(), 'Restore test'))->toThrow(InvalidArgumentException::class)
        ->and(RestoreDrill::query()->count())->toBe(0);
});

test('backup runs are evidence: the application can read them but never write or delete them', function () {
    $id = p11Run(['kind' => 'central', 'database_name' => 'alt_central']);
    $run = BackupRun::query()->findOrFail($id);

    expect(fn () => $run->forceFill(['status' => 'failed'])->save())->toThrow(LogicException::class)
        ->and(fn () => $run->delete())->toThrow(LogicException::class)
        ->and(fn () => (new BackupRun)->forceFill(['kind' => 'central'])->save())->toThrow(LogicException::class)
        ->and(BackupRun::query()->findOrFail($id)->status)->toBe('succeeded');
});

test('backup:status flags a failed or stale backup and passes when everything is recent', function () {
    p11Run(['kind' => 'central', 'database_name' => 'alt_central']);
    $this->artisan('backup:status')->assertSuccessful();

    p11Run(['kind' => 'tenant', 'database_name' => 'alt_tenant_x', 'status' => 'failed', 'started_at' => now('UTC')->addSecond()]);
    $this->artisan('backup:status')->expectsOutputToContain('FAILED')->assertFailed();
});

test('backup:status reports a backup older than the stale window', function () {
    p11Run(['kind' => 'central', 'database_name' => 'alt_central', 'started_at' => now('UTC')->subDays(2), 'finished_at' => now('UTC')->subDays(2)]);

    $this->artisan('backup:status')->expectsOutputToContain('STALE')->assertFailed();
});

test('backup:assert-recent is the pre-deployment gate (§19.3 backup before structural deployments)', function () {
    $this->artisan('backup:assert-recent')->assertFailed();

    p11Run(['kind' => 'central', 'trigger' => 'scheduled', 'database_name' => 'alt_central']);
    $this->artisan('backup:assert-recent')->assertFailed();   // a nightly backup is not a pre-deployment backup

    p11Run(['kind' => 'central', 'trigger' => 'pre_deployment', 'database_name' => 'alt_central', 'finished_at' => now('UTC')->subHours(2)]);
    $this->artisan('backup:assert-recent')->assertFailed();   // too old

    p11Run(['kind' => 'central', 'trigger' => 'pre_deployment', 'database_name' => 'alt_central']);
    $this->artisan('backup:assert-recent')->assertSuccessful();
});

test('backup:restore-tenant refuses an unknown school and a malformed point in time without requesting anything', function () {
    $tenant = p11Tenant('rst');

    $this->artisan('backup:restore-tenant', ['tenant' => 'no-such-school'])->assertFailed();
    $this->artisan('backup:restore-tenant', ['tenant' => $tenant->key, 'point-in-time' => 'yesterday'])->assertFailed();

    expect(RestoreDrill::query()->count())->toBe(0);
});

test('backup:restore-tenant records a failure when the agent does not answer within the wait time', function () {
    $tenant = p11Tenant('rst');
    config(['alt.backup.restore_wait_seconds' => 1, 'alt.backup.restore_poll_seconds' => 1]);

    $this->artisan('backup:restore-tenant', ['tenant' => $tenant->key, '--reason' => 'Agent down test'])->assertFailed();

    $drill = RestoreDrill::query()->sole();
    expect($drill->status)->toBe(RestoreStatus::Failed)
        ->and($drill->error)->toContain('did not finish');
});

test('no backup, export or restore route exists: the module is console only until Prompt 13', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri().' '.$r->getActionName());

    expect($routes->filter(fn ($r) => preg_match('/backup|export-job|restore|metrics/i', $r) === 1)->values()->all())->toBe([]);
});
