<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantMigrator;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Events\TenantProvisioningStep;
use App\Modules\Tenancy\Exceptions\TenantProvisioningFailed;
use App\Modules\Tenancy\Jobs\ProvisionTenantDatabase;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

// AC1 (§27 Phase 0 exit, part 1; TEN-04, TEN-01, IR-01): a test school is provisioned into its own database.

uses(RefreshDatabase::class);

function newSchoolKey(): string
{
    return 'ac1-'.substr(bin2hex(random_bytes(4)), 0, 7);
}

/**
 * The tenant schema as declared by database/migrations/tenant: every table those migrations create, plus the
 * migrations table. Prompt 06 added the identity tables; deriving the list keeps this check exact as prompts add
 * tables (the Prompt 04 baseline tables are created by helpers, so they are listed explicitly).
 *
 * @return list<string>
 */
function declaredTenantTables(): array
{
    $tables = ['audit_events', 'file_objects', 'idempotency_keys', 'migrations'];
    foreach (glob(base_path('database/migrations/tenant/*.php')) as $file) {
        preg_match_all("/Schema::create\\(\\s*'([a-z0-9_]+)'/", (string) file_get_contents($file), $m);
        $tables = [...$tables, ...$m[1]];
    }
    $tables = array_values(array_unique($tables));
    sort($tables);

    return $tables;
}

function provisionerSees(string $database): bool
{
    return DB::connection('provisioner')->table('information_schema.schemata')->where('schema_name', $database)->exists();
}

test('AC1: provisioning creates the school database, its own user and the tenant schema, and marks it ready', function () {
    $tenant = app(RegisterTenant::class)(newSchoolKey());
    $database = app(TenantProvisioner::class)->provision($tenant);

    $tables = collect(DB::connection('provisioner')->select('select table_name as t from information_schema.tables where table_schema = ?', [$database->database]))->pluck('t')->sort()->values()->all();

    expect($database->status)->toBe(TenantDatabaseStatus::Ready)
        ->and($database->database)->toBe('alt_tenant_'.str_replace('-', '_', $tenant->key))
        ->and($database->username)->toBe('alt_t_'.strtolower($tenant->id))
        ->and($database->schema_version)->toBe(TenantMigrator::latestVersion())
        ->and(provisionerSees($database->database))->toBeTrue()
        ->and($tables)->toContain('audit_events', 'file_objects', 'idempotency_keys', 'migrations')
        ->and($tables)->toBe(declaredTenantTables())
        ->and(DB::table('audit_events')->where('action', 'tenant.provisioned')->where('tenant_key', $tenant->key)->count())->toBe(1);
});

test('AC1: provisioning twice causes no error and no duplicate', function () {
    $tenant = app(RegisterTenant::class)(newSchoolKey());
    app(TenantProvisioner::class)->provision($tenant);
    $again = app(TenantProvisioner::class)->provision($tenant->refresh());

    expect($again->status)->toBe(TenantDatabaseStatus::Ready)
        ->and(TenantDatabase::query()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::connection('provisioner')->scalar("select count(*) from `{$again->database}`.migrations"))
        ->toBe(count(glob(base_path('database/migrations/tenant/*.php'))));
});

test('AC1: an injected failure leaves a recoverable state and an alert; the next run resumes and finishes', function () {
    $tenant = app(RegisterTenant::class)(newSchoolKey());
    $fail = true;
    Event::listen(TenantProvisioningStep::class, function (TenantProvisioningStep $e) use (&$fail) {
        if ($fail && $e->step === 'grants') {
            throw new RuntimeException('injected failure');
        }
    });
    Log::spy();

    expect(fn () => app(TenantProvisioner::class)->provision($tenant))->toThrow(TenantProvisioningFailed::class);

    $database = $tenant->database()->firstOrFail();
    expect($database->status)->toBe(TenantDatabaseStatus::Provisioning)
        ->and($database->provisioning_step)->toBe('user')
        ->and($database->last_error)->toContain('grants')
        ->and($database->last_error)->not->toContain($database->password)
        ->and(DB::table('audit_events')->where('action', 'tenant.provisioning_failed')->count())->toBe(1);
    Log::shouldHaveReceived('critical')->withArgs(fn (string $message) => $message === 'tenancy.provisioning_failed')->once();

    $fail = false;
    $resumed = app(TenantProvisioner::class)->provision($tenant->refresh());

    expect($resumed->status)->toBe(TenantDatabaseStatus::Ready)
        ->and($resumed->last_error)->toBeNull()
        ->and($resumed->id)->toBe($database->id);
});

test('AC1: provisioning runs as a job on the default queue carrying only the tenant_id', function () {
    $tenant = app(RegisterTenant::class)(newSchoolKey());
    $job = new ProvisionTenantDatabase($tenant->id);

    expect($job->queue)->toBe('default')
        ->and(serialize($job))->not->toContain('alt_tenant_');

    dispatch_sync($job);

    expect($tenant->database()->firstOrFail()->status)->toBe(TenantDatabaseStatus::Ready);
});

test('AC1: tenants:provision, tenants:list and tenants:migrate work, and list never shows credentials', function () {
    $key = newSchoolKey();
    $this->artisan('tenants:provision', ['tenant' => $key])->assertSuccessful();
    $database = Tenant::findByKey($key)->database;

    $this->artisan('tenants:list')->expectsOutputToContain($key)->doesntExpectOutputToContain($database->username)->assertSuccessful();
    $this->artisan('tenants:migrate', ['--tenant' => $key])->assertSuccessful();
});

test('AC1 / security review S-1: a failure while creating the school user never exposes the password', function () {
    $tenant = app(RegisterTenant::class)(newSchoolKey());
    $seen = [];
    Event::listen(QueryExecuted::class, function ($q) use (&$seen) {
        $seen[] = $q->sql;
    });
    // Inject a failure inside the CREATE USER step: the provisioning account's password becomes wrong.
    Event::listen(TenantProvisioningStep::class, function (TenantProvisioningStep $e) {
        if ($e->step === 'user') {
            config(['database.connections.provisioner.password' => 'wrong-password']);
            DB::purge('provisioner');
        }
    });
    Log::spy();

    $error = null;
    try {
        app(TenantProvisioner::class)->provision($tenant);
    } catch (TenantProvisioningFailed $e) {
        $error = $e;
    }

    $password = $tenant->database()->firstOrFail()->password;
    $chain = '';
    for ($e = $error; $e !== null; $e = $e->getPrevious()) {
        $chain .= get_class($e).' '.$e->getMessage()."\n".$e->getTraceAsString();
    }

    expect($error)->not->toBeNull()
        ->and($chain)->toContain('Details withheld')
        ->and($chain)->not->toContain($password)
        ->and((string) $error)->not->toContain($password)
        ->and(implode("\n", $seen))->not->toContain($password)
        ->and($tenant->database()->firstOrFail()->last_error)->not->toContain($password)
        ->and(DB::table('audit_events')->get()->toJson())->not->toContain($password);
    Log::shouldHaveReceived('critical')->withArgs(fn (string $m, array $c = []) => ! str_contains(json_encode($c), $password))->once();
});
