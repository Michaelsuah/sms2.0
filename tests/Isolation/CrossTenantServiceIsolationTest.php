<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\CrossTenant\CrossTenantGateway;
use App\Modules\Tenancy\CrossTenant\CrossTenantReader;
use App\Modules\Tenancy\CrossTenant\CrossTenantService;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Isolation\Support\Schools;

// TEN-11, §9.2.1, §18.1: only the four allow-listed services cross schools, one school at a time, audited twice.

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a] = Schools::provision('a');
    [$this->b] = Schools::provision('b');
});

test('an allow-listed service opens B from inside A, is audited in the platform and in B, then A is restored', function () {
    $resolver = app(TenantDatabaseResolver::class);
    $resolver->activate($this->a, ResolutionPurpose::Request);

    $database = app(CrossTenantGateway::class)->read(CrossTenantService::TransferVerification, $this->b, 'Verify transfer code', function (CrossTenantReader $reader) {
        return DB::connection('tenant')->getDatabaseName();
    });

    expect($database)->toBe($this->b->database->database)
        ->and(app(TenantContext::class)->tenantId())->toBe($this->a->id)
        ->and(DB::connection('tenant')->getDatabaseName())->toBe($this->a->database->database);

    $resolver->deactivate();

    expect(DB::connection('central')->table('audit_events')->where('action', 'cross_tenant.read')->where('tenant_key', $this->b->key)->count())->toBe(1)
        ->and(Schools::in($this->b, fn () => TenantAuditEvent::query()->where('action', 'cross_tenant.read')->count()))->toBe(1)
        ->and(Schools::in($this->a, fn () => TenantAuditEvent::query()->where('action', 'cross_tenant.read')->count()))->toBe(0);
});

test('a service may read only what it declared; everything else is refused and logged', function () {
    expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::LearnerIdentity, $this->b, 'Identity match', fn (CrossTenantReader $r) => $r->read('iso_records', ['label'])))
        ->toThrow(CrossTenantAccessDenied::class)
        ->and(DB::connection('central')->table('audit_events')->where('action', 'security.cross_tenant_denied')->count())->toBe(1);
});

test('a reader cannot be used after the gateway call returns', function () {
    $reader = app(CrossTenantGateway::class)->read(CrossTenantService::SubscriptionSync, $this->b, 'Sync', fn (CrossTenantReader $r) => $r);

    $reader->read('iso_records', ['label']);
})->throws(CrossTenantAccessDenied::class);

test('any service name outside the allow-list is refused and logged', function () {
    expect(fn () => app(CrossTenantGateway::class)->service('report_everything'))->toThrow(CrossTenantAccessDenied::class)
        ->and(DB::connection('central')->table('audit_events')->where('action', 'security.cross_tenant_denied')->count())->toBe(1);
});

test('a service respects the school\'s status gate', function () {
    app(ChangeTenantStatus::class)($this->b, TenantStatus::Suspended, 'Cancelled');

    expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::ReportingAggregation, $this->b, 'Snapshot', fn () => null))
        ->toThrow(TenantAccessDenied::class);
});
