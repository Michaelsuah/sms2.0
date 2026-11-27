<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Exceptions\SupportAccessExpired;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Jobs\ProvisionTenantDatabase;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\DeploymentAuthorization;
use App\Modules\Tenancy\Support\ForEachTenant;
use App\Modules\Tenancy\Support\PlatformContext;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Fixtures\Tenancy\SchoolUser;

// TEN-04 (tenants:migrate), TEN-05 (scheduler), AUZ-05 (support access), rule 8 (production guard).

uses(RefreshDatabase::class);

function opsSchool(string $prefix = 'ops'): Tenant
{
    $tenant = app(RegisterTenant::class)($prefix.'-'.substr(bin2hex(random_bytes(4)), 0, 7));
    app(TenantProvisioner::class)->provision($tenant);

    return $tenant->refresh();
}

test('ForEachTenant visits each school with normal access once, in its own context, and logs each one', function () {
    $a = opsSchool();
    $b = opsSchool();
    $suspended = opsSchool();
    app(ChangeTenantStatus::class)($suspended, TenantStatus::Suspended, 'Unpaid');
    Log::spy();

    $seen = [];
    $visited = app(ForEachTenant::class)->run('demo-task', function (Tenant $tenant) use (&$seen) {
        $seen[$tenant->key] = DB::connection('tenant')->getDatabaseName();
    });

    expect($visited)->toEqualCanonicalizing([$a->key, $b->key])
        ->and($seen[$a->key])->toBe($a->database->database)
        ->and($seen[$b->key])->toBe($b->database->database)
        ->and(app(TenantContext::class)->raw())->toBeNull();
    Log::shouldHaveReceived('info')->withArgs(fn (string $m) => $m === 'tenancy.for_each')->twice();
});

test('ForEachTenant refuses to run inside a school', function () {
    $a = opsSchool();
    app(TenantDatabaseResolver::class)->run($a, ResolutionPurpose::Request, fn () => app(ForEachTenant::class)->run('x', fn () => null));
})->throws(CrossTenantAccessDenied::class);

test('ForEachTenant keeps going after one school fails and reports the failure', function () {
    $a = opsSchool();
    $b = opsSchool();
    $ran = [];
    $error = null;

    try {
        app(ForEachTenant::class)->run('flaky', function (Tenant $t) use ($a, &$ran) {
            $ran[] = $t->key;
            if ($t->id === $a->id) {
                throw new RuntimeException('boom');
            }
        });
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }

    expect($error)->toContain('1 school(s)')->toContain($a->key)
        ->and($ran)->toEqualCanonicalizing([$a->key, $b->key]);
});

test('AUZ-05: support access is refused without the platform permission (no gate before Prompt 07)', function () {
    app(PlatformContext::class)->actAsSupportForTenant(SchoolUser::of(null), opsSchool(), 'Investigating a reported problem');
})->throws(AuthorizationException::class);

test('AUZ-05: support access needs a reason, is audited in the platform and the school log, and expires', function () {
    $tenant = opsSchool();
    $staff = SchoolUser::of(null);
    Gate::define(PlatformContext::ABILITY, fn ($user, Tenant $t) => $t->id === $tenant->id);
    $platform = app(PlatformContext::class);

    expect(fn () => $platform->actAsSupportForTenant($staff, $tenant, 'short'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $platform->actAsSupportForTenant($staff, $tenant, 'Investigating a reported problem', 500))->toThrow(InvalidArgumentException::class);

    $session = $platform->actAsSupportForTenant($staff, $tenant, 'Investigating a reported problem', 5);

    expect(TenantAuditEvent::query()->where('action', 'support.access_started')->value('reason'))->toBe('Investigating a reported problem')
        ->and(DB::connection('central')->table('audit_events')->where('action', 'support.access_started')->where('tenant_key', $tenant->key)->where('actor_id', (string) $staff->id)->count())->toBe(1);

    $this->travel(6)->minutes();

    expect(fn () => DB::connection('tenant')->select('select 1'))->toThrow(SupportAccessExpired::class)
        ->and(fn () => app(TenantContext::class)->key())->toThrow(SupportAccessExpired::class);

    $platform->endSupport($staff, $session);

    expect(app(TenantContext::class)->raw())->toBeNull()
        ->and(DB::connection('central')->table('audit_events')->where('action', 'support.access_expired')->count())->toBe(1)
        // S-5: the school's own log also shows that the access stopped.
        ->and(app(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Request, fn () => TenantAuditEvent::query()->where('action', 'support.access_expired')->count()))->toBe(1);
});

test('tenants:migrate migrates only schools behind the code, in batches, and resumes', function () {
    $a = opsSchool();
    $b = opsSchool();
    TenantDatabase::query()->whereIn('tenant_id', [$a->id, $b->id])->update(['schema_version' => '2000_01_01_000000_old']);

    $this->artisan('tenants:migrate', ['--batch' => 1])->assertSuccessful();
    expect(TenantDatabase::query()->where('schema_version', '2000_01_01_000000_old')->count())->toBe(1);

    $this->artisan('tenants:migrate')->assertSuccessful();
    expect(TenantDatabase::query()->where('schema_version', '2000_01_01_000000_old')->count())->toBe(0);
});

test('tenants:migrate refuses to run in production without an authorization record', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => DeploymentAuthorization::assertAuthorized('tenants:migrate', null))->toThrow(RuntimeException::class, 'authorization record')
        ->and(fn () => DeploymentAuthorization::assertAuthorized('tenants:migrate', 'composer.json'))->toThrow(RuntimeException::class, 'authorization record')
        ->and(fn () => DeploymentAuthorization::assertAuthorized('tenants:migrate', '../../etc/passwd'))->toThrow(RuntimeException::class);

    $this->artisan('tenants:migrate')->assertFailed();
});

test('tenants:provision refuses to create an unknown school outside local and testing', function () {
    app()->detectEnvironment(fn () => 'staging');

    $this->artisan('tenants:provision', ['tenant' => 'unknown-school'])->assertFailed();
    expect(Tenant::findByKey('unknown-school'))->toBeNull();
});

test('IR-03: the scheduler prunes expired idempotency keys in every school, and failed jobs after 7 days', function () {
    $a = opsSchool();
    app(TenantDatabaseResolver::class)->run($a, ResolutionPurpose::Request, function () {
        DB::connection('tenant')->table('idempotency_keys')->insert([
            'id' => (string) Str::ulid(), 'scope' => 's', 'idempotency_key' => 'k', 'request_hash' => str_repeat('a', 64),
            'status' => 'completed', 'expires_at' => now()->subDay(), 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        ]);
    });

    $events = collect(app(Schedule::class)->events());
    $event = $events->first(fn ($e) => $e->description === 'tenants:prune-idempotency');
    $event->run(app());

    expect(app(TenantDatabaseResolver::class)->run($a, ResolutionPurpose::Request, fn () => DB::connection('tenant')->table('idempotency_keys')->count()))->toBe(0)
        ->and($events->contains(fn ($e) => str_contains((string) $e->command, 'queue:prune-failed') && str_contains((string) $e->command, '168')))->toBeTrue();
});

test('code review C-1: a school left "migrating" by a run that died is finished and returned to ready by the next run', function () {
    $a = opsSchool();
    TenantDatabase::query()->where('tenant_id', $a->id)->update(['status' => 'migrating']);

    expect(fn () => app(TenantDatabaseResolver::class)->run($a, ResolutionPurpose::Request, fn () => null))
        ->toThrow(TenantAccessDenied::class);

    $this->artisan('tenants:migrate')->assertSuccessful();

    expect($a->database()->first()->status)->toBe(TenantDatabaseStatus::Ready)
        ->and(app(TenantDatabaseResolver::class)->run($a, ResolutionPurpose::Request, fn () => 'ok'))->toBe('ok');
});

test('code review C-5: the provisioning job alerts when it fails outside the provisioner (e.g. killed by its timeout)', function () {
    $tenant = app(RegisterTenant::class)('ops-'.substr(bin2hex(random_bytes(4)), 0, 7));
    Log::spy();

    $job = new ProvisionTenantDatabase($tenant->id);
    $job->failed(new TimeoutExceededException('timed out'));

    expect($job->timeout)->toBeLessThan((int) config('queue.connections.redis.retry_after'))
        ->and(DB::connection('central')->table('audit_events')->where('action', 'tenant.provisioning_failed')->count())->toBe(1);
    Log::shouldHaveReceived('critical')->withArgs(fn (string $m) => $m === 'tenancy.provisioning_failed')->once();
});

test('S-5: support access that cannot start leaves no "started" entry', function () {
    $tenant = opsSchool();
    app(ChangeTenantStatus::class)($tenant, TenantStatus::Suspended, 'Cancelled');
    app(ChangeTenantStatus::class)($tenant, TenantStatus::Archived, 'Retention');
    Gate::define(PlatformContext::ABILITY, fn () => true);

    expect(fn () => app(PlatformContext::class)->actAsSupportForTenant(SchoolUser::of(null), $tenant, 'Investigating a reported problem'))
        ->toThrow(TenantAccessDenied::class)
        ->and(DB::connection('central')->table('audit_events')->where('action', 'support.access_started')->count())->toBe(0);
});

test('S-5: a support session can only be ended while it is the active context', function () {
    $a = opsSchool();
    $b = opsSchool();
    Gate::define(PlatformContext::ABILITY, fn () => true);
    $staff = SchoolUser::of(null);
    $session = app(PlatformContext::class)->actAsSupportForTenant($staff, $a, 'Investigating a reported problem');
    app(PlatformContext::class)->endSupport($staff, $session);

    app(TenantDatabaseResolver::class)->run($b, ResolutionPurpose::Request, fn () => app(PlatformContext::class)->endSupport($staff, $session));
})->throws(LogicException::class, 'not the active context');

test('S-6: the production guard treats any unknown environment as production', function (string $env) {
    app()->detectEnvironment(fn () => $env);

    DeploymentAuthorization::assertAuthorized('tenants:migrate', null);
})->throws(RuntimeException::class, 'authorization record')->with(['production', 'prod', 'live', 'Production']);

test('decision D5-2: provisioning refuses to run in a web request (PHP-FPM)', function () {
    $tenant = app(RegisterTenant::class)('ops-'.substr(bin2hex(random_bytes(4)), 0, 7));
    (new ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), false);

    expect(fn () => app(TenantProvisioner::class)->provision($tenant))->toThrow(LogicException::class, 'D5-2')
        ->and($tenant->database()->exists())->toBeFalse();
});
