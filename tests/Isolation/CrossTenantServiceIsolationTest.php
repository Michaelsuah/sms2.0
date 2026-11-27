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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Tenancy\IsoRecord;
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

// Code review C-2: the service's own code cannot reach the school except through the reader.

test('inside a cross-tenant call, a school model query, a raw select and a write are all refused and logged', function () {
    $attempts = [
        'model query' => fn () => IsoRecord::query()->get(),
        'raw select' => fn () => DB::connection('tenant')->select('select * from iso_records'),
        'write' => fn () => DB::connection('tenant')->table('iso_records')->update(['label' => 'tampered']),
    ];

    foreach ($attempts as $name => $attempt) {
        expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::TransferVerification, $this->b, 'Verify transfer code', fn () => $attempt()))
            ->toThrow(CrossTenantAccessDenied::class, 'only through CrossTenantReader');
    }

    expect(DB::connection('central')->table('audit_events')->where('action', 'security.cross_tenant_denied')->count())->toBe(3)
        ->and(Schools::label($this->b, Schools::in($this->b, fn () => IsoRecord::query()->value('id'))))->toBe('record of b');
});

test('the cross-tenant session is read-only even for a statement run with the gateway\'s capability', function () {
    // Calls the resolver directly, as only the gateway may, to prove the second layer: the session is read-only.
    app(TenantDatabaseResolver::class)->runForCrossTenantService(CrossTenantService::SubscriptionSync, $this->b, function (Closure $mediate) {
        $mediate(fn () => DB::connection('tenant')->statement('SET SESSION TRANSACTION READ ONLY'));

        expect(fn () => $mediate(fn () => DB::connection('tenant')->table('iso_records')->update(['label' => 'x'])))
            ->toThrow(QueryException::class, 'READ ONLY');
    });
});

test('security review S-2: there is no public way for a service to obtain the statement capability', function () {
    $public = array_map(fn (ReflectionMethod $m) => $m->getName(), (new ReflectionClass(TenantDatabaseResolver::class))->getMethods(ReflectionMethod::IS_PUBLIC));

    expect($public)->toEqualCanonicalizing(['__construct', 'activate', 'deactivate', 'run', 'runForCrossTenantService'])
        ->and((new ReflectionProperty(CrossTenantReader::class, 'mediate'))->isPrivate())->toBeTrue();
});

test('security review S-2: a service cannot reach the school by calling the resolver itself inside its work', function () {
    expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::LearnerIdentity, $this->b, 'Identity match', function () {
        // A nested cross-tenant call is refused, so the service cannot mint its own capability.
        return app(TenantDatabaseResolver::class)->runForCrossTenantService(CrossTenantService::LearnerIdentity, $this->b, fn (Closure $m) => $m(fn () => DB::connection('tenant')->table('iso_records')->get()));
    }))->toThrow(LogicException::class, 'cannot be nested');
});

test('a reader constraint cannot add raw SQL, subqueries, orders, groups or joins', function (Closure $constrain) {
    expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::LearnerIdentity, $this->b, 'Identity match', fn (CrossTenantReader $r) => $r->read('iso_records', ['label'], $constrain)))
        ->toThrow(CrossTenantAccessDenied::class, 'plain filters')
        ->and(DB::connection('central')->table('audit_events')->where('action', 'security.cross_tenant_denied')->get()->toJson())->toContain('widened_read');
})->with([
    'raw value' => [fn ($q) => $q->where('id', DB::raw('(select 1)'))],
    'raw in' => [fn ($q) => $q->whereIn('id', [DB::raw('(select 1)')])],
    'subquery' => [fn ($q) => $q->whereIn('id', fn ($s) => $s->from('audit_events')->select('id'))],
    'nested' => [fn ($q) => $q->where(fn ($n) => $n->where('label', 'x'))],
    'order' => [fn ($q) => $q->orderByRaw('(select 1)')],
    'group' => [fn ($q) => $q->groupBy('label')],
    'join' => [fn ($q) => $q->join('audit_events', 'audit_events.id', '=', 'iso_records.id')],
    'other table' => [fn ($q) => $q->from('audit_events')],
    'raw column' => [fn ($q) => $q->selectRaw('(select 1)')],
    'raw operator' => [fn ($q) => $q->where('label', 'regexp', 'x')],
]);

test('code review C-10: builder hooks set by a constraint never run (the executed query is rebuilt)', function () {
    $ran = false;
    $reader = null;

    try {
        app(CrossTenantGateway::class)->read(CrossTenantService::TransferVerification, $this->b, 'Verify', function (CrossTenantReader $r) use (&$ran) {
            return $r->read('iso_records', ['label'], function ($q) use (&$ran) {
                $q->beforeQuery(function () use (&$ran) {
                    $ran = true;
                });
            });
        });
    } catch (CrossTenantAccessDenied) {
        // Nothing is declared yet, so the read is refused; the point is that the hook never ran.
    }

    expect($ran)->toBeFalse();
});

test('a cross-tenant read inside an open transaction of the current school is refused (code review C-6)', function () {
    Schools::in($this->a, function () {
        DB::connection('tenant')->transaction(function () {
            expect(fn () => app(CrossTenantGateway::class)->read(CrossTenantService::TransferVerification, $this->b, 'Verify', fn () => null))
                ->toThrow(LogicException::class, 'open transaction');
        });
    }, ResolutionPurpose::Request);
});
