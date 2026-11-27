<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditImmutableException;
use App\Support\Logging\Redactor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// TEN-02, TEN-03, TEN-10, OFF-01.

uses(RefreshDatabase::class);

function provisionedSchool(string $prefix = 'reg'): Tenant
{
    $tenant = app(RegisterTenant::class)($prefix.'-'.substr(bin2hex(random_bytes(4)), 0, 7));
    app(TenantProvisioner::class)->provision($tenant);

    return $tenant->refresh();
}

test('TEN-10: moving a school database to another host is a registry change only', function () {
    $tenant = provisionedSchool();
    $resolver = app(TenantDatabaseResolver::class);

    TenantDatabase::query()->where('tenant_id', $tenant->id)->update(['host' => 'mysql-alt']);
    $resolver->run($tenant, ResolutionPurpose::Request, function () {
        expect(DB::connection('tenant')->getConfig('host'))->toBe('mysql-alt')
            ->and((int) DB::connection('tenant')->scalar('select 1'))->toBe(1);
    });

    // The resolver follows the registry, not a cached or fixed host: an unreachable host now fails.
    TenantDatabase::query()->where('tenant_id', $tenant->id)->update(['host' => 'host-that-does-not-exist.invalid']);
    expect(fn () => $resolver->run($tenant, ResolutionPurpose::Request, fn () => DB::connection('tenant')->scalar('select 1')))
        ->toThrow(QueryException::class);
});

test('TEN-02: credentials are encrypted at rest and never serialized, logged or audited', function () {
    $tenant = provisionedSchool();
    $database = $tenant->database;
    $stored = DB::table('tenant_databases')->where('id', $database->id)->value('password');

    expect($stored)->not->toBe($database->password)
        ->and(strlen($database->password))->toBe(40)
        ->and(json_encode($database))->not->toContain($database->password)
        ->and(json_encode($database))->not->toContain($database->username)
        ->and(json_encode($tenant->load('database')))->not->toContain($database->password)
        ->and(json_encode($tenant))->not->toContain($tenant->id)
        ->and(print_r($database, true))->not->toContain($database->password)
        ->and(app(Redactor::class)->redact(['password' => $database->password, 'db_password' => 'x']))->toBe(['password' => '[REDACTED]', 'db_password' => '[REDACTED]'])
        ->and(DB::table('audit_events')->get()->toJson())->not->toContain($database->password);
});

test('OFF-01: status changes follow the allowed transitions, are audited and kept in an append-only history', function () {
    $tenant = provisionedSchool();
    $change = app(ChangeTenantStatus::class);

    $change($tenant, TenantStatus::CancellationRequested, 'School asked to cancel');
    $change($tenant, TenantStatus::Active, 'Cancellation withdrawn');

    expect(fn () => $change($tenant, TenantStatus::Deleted, 'Skip the lifecycle'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $change($tenant, TenantStatus::Suspended, '  '))->toThrow(InvalidArgumentException::class)
        ->and(TenantStatusChange::query()->where('tenant_id', $tenant->id)->count())->toBe(3)
        ->and(DB::table('audit_events')->where('action', 'tenant.status_changed')->count())->toBe(2);

    $row = TenantStatusChange::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect(fn () => $row->forceFill(['reason' => 'x'])->save())->toThrow(AuditImmutableException::class)
        ->and(fn () => DB::table('tenant_status_history')->where('id', $row->id)->delete())->toThrow(QueryException::class, 'append-only');
});

test('TEN-03: the resolver re-reads the registry, so a status change takes effect on the next resolution', function () {
    $tenant = provisionedSchool();
    $stale = Tenant::query()->findOrFail($tenant->id);
    app(ChangeTenantStatus::class)($tenant, TenantStatus::Suspended, 'Unpaid');

    expect(fn () => app(TenantDatabaseResolver::class)->run($stale, ResolutionPurpose::Request, fn () => null))->toThrow(TenantAccessDenied::class)
        ->and(app(TenantDatabaseResolver::class)->run($stale, ResolutionPurpose::SubscriptionOnly, fn () => 'ok'))->toBe('ok');
});

test('TEN-02: tenant keys are validated and permanent', function (string $key) {
    app(RegisterTenant::class)($key);
})->throws(InvalidArgumentException::class)->with(['ab', 'Demo', 'demo_1', '-demo', 'demo-', 'de--mo', 'central', str_repeat('a', 41)]);
