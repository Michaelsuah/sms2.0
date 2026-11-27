<?php

declare(strict_types=1);

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Isolation\Support\Schools;

// IR-01, TEN-03, §9.9: isolation at the database-connection level, not only in the application.

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a, $this->recordA] = Schools::provision('a');
    [$this->b, $this->recordB] = Schools::provision('b');
});

test('the central runtime user cannot read a school schema directly', function () {
    expect(fn () => DB::connection('central')->select("select * from `{$this->a->database->database}`.`iso_records`"))
        ->toThrow(QueryException::class, 'denied');
});

test('school A\'s own MySQL user cannot read school B\'s schema, the central schema or the system schema', function () {
    Schools::in($this->a, function () {
        $tenant = DB::connection('tenant');

        expect(fn () => $tenant->select("select * from `{$this->b->database->database}`.`iso_records`"))->toThrow(QueryException::class, 'denied')
            ->and(fn () => $tenant->select('select * from `'.config('database.connections.central.database').'`.`tenants`'))->toThrow(QueryException::class, 'denied')
            ->and(fn () => $tenant->select('select user from mysql.user'))->toThrow(QueryException::class, 'denied');
    }, ResolutionPurpose::Request);
});

test('the tenant connection uses the school\'s own user, never the central one', function () {
    Schools::in($this->a, function () {
        $user = DB::connection('tenant')->selectOne('select current_user() as u')->u;

        expect($user)->toStartWith($this->a->database->username.'@')
            ->and($user)->not->toContain(config('database.connections.central.username'));
    }, ResolutionPurpose::Request);
});

test('with no school resolved, the tenant connection has no host, database or credentials and fails', function () {
    expect(config('database.connections.tenant'))->toMatchArray(['host' => null, 'database' => null, 'username' => null, 'password' => null])
        ->and(fn () => DB::connection('tenant')->select('select 1'))->toThrow(QueryException::class, 'hosts array is empty');
});

test('a statement on a tenant connection whose context was cleared is refused', function () {
    app(TenantDatabaseResolver::class)->activate($this->a, ResolutionPurpose::Request);
    $connection = DB::connection('tenant');
    app(TenantContext::class)->set(null);

    $connection->select('select 1');
})->throws(CrossTenantAccessDenied::class);

test('switching from A to B inside one context is refused and logged as a security event', function () {
    $resolver = app(TenantDatabaseResolver::class);
    $resolver->activate($this->a, ResolutionPurpose::Request);

    expect(fn () => $resolver->activate($this->b, ResolutionPurpose::Request))->toThrow(CrossTenantAccessDenied::class)
        ->and(DB::connection('central')->table('audit_events')->where('action', 'security.cross_tenant_denied')->count())->toBe(1)
        ->and(app(TenantContext::class)->tenantId())->toBe($this->a->id);
});
