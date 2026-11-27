<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// AC3 (IR-01, §9.3): the per-tenant DB user cannot access other schemas; the central runtime user cannot read
// tenant schemas.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = app(RegisterTenant::class)('ac3-a-'.substr(bin2hex(random_bytes(3)), 0, 5));
    $this->b = app(RegisterTenant::class)('ac3-b-'.substr(bin2hex(random_bytes(3)), 0, 5));
    $this->dbA = app(TenantProvisioner::class)->provision($this->a);
    $this->dbB = app(TenantProvisioner::class)->provision($this->b);
});

test('AC3: the school user holds privileges on its own schema only', function () {
    $grants = app(TenantDatabaseResolver::class)->run($this->a, ResolutionPurpose::Request, fn () => collect(DB::connection('tenant')->select('show grants'))->map(fn ($r) => array_values((array) $r)[0])->all());

    expect($grants)->toHaveCount(2)
        ->and($grants[0])->toStartWith('GRANT USAGE ON *.*')
        // "_" is escaped in the grant, so it covers exactly this schema and no look-alike name.
        ->and($grants[1])->toBe('GRANT ALL PRIVILEGES ON `'.str_replace('_', '\\_', $this->dbA->database)."`.* TO `{$this->dbA->username}`@`%`");
});

test('AC3: the school user cannot read another school, the central database or the system schema', function () {
    app(TenantDatabaseResolver::class)->run($this->a, ResolutionPurpose::Request, function () {
        $tenant = DB::connection('tenant');
        foreach (["`{$this->dbB->database}`.`audit_events`", '`'.config('database.connections.central.database').'`.`tenant_databases`', '`mysql`.`user`'] as $table) {
            expect(fn () => $tenant->select("select * from {$table} limit 1"))->toThrow(QueryException::class, 'denied');
        }
    });
});

test('AC3: the central runtime user cannot read any tenant schema', function () {
    foreach ([$this->dbA->database, $this->dbB->database, 'alt_tenant_testing_a'] as $schema) {
        expect(fn () => DB::connection('central')->select("select * from `{$schema}`.`audit_events` limit 1"))->toThrow(QueryException::class, 'denied');
    }

    $grants = collect(DB::connection('central')->select('show grants'))->map(fn ($r) => array_values((array) $r)[0])->implode("\n");
    expect($grants)->not->toContain('alt\\_tenant');
});

test('AC3: the provisioning account is a different account from the runtime user and cannot read the central database', function () {
    expect(config('database.connections.provisioner.username'))->not->toBe(config('database.connections.central.username'))
        ->and(fn () => DB::connection('provisioner')->select('select * from `'.config('database.connections.central.database').'`.`tenants` limit 1'))->toThrow(QueryException::class, 'denied');
});
