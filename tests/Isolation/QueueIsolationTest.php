<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Tenancy\LeaveSchoolOpenJob;
use Tests\Fixtures\Tenancy\RecordLabelJob;
use Tests\Isolation\Support\Schools;

// TEN-05, §9.4: a job for school A runs only against A's database and fails without a school.

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a, $this->recordA] = Schools::provision('a');
    [$this->b, $this->recordB] = Schools::provision('b');
});

test('a job dispatched for A only queries A\'s database (connection spy)', function () {
    $seen = [];
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$seen) {
        $seen[] = $query->connectionName.':'.$query->connection->getDatabaseName();
    });

    RecordLabelJob::dispatch($this->recordA->id, 'renamed by job')->forTenant($this->a);
    // The same ID manipulation as a request: a job for A that names B's record changes nothing.
    RecordLabelJob::dispatch($this->recordB->id, 'tampered')->forTenant($this->a);

    $tenantQueries = array_values(array_filter($seen, fn (string $s) => str_starts_with($s, 'tenant:')));

    expect($tenantQueries)->not->toBe([])
        ->and(array_unique($tenantQueries))->toBe(['tenant:'.$this->a->database->database])
        ->and(implode(',', $seen))->not->toContain($this->b->database->database)
        ->and(Schools::label($this->a, $this->recordA->id))->toBe('renamed by job')
        ->and(Schools::label($this->b, $this->recordB->id))->toBe('record of b');
});

test('the job payload carries only the tenant_id and record IDs', function () {
    $job = (new RecordLabelJob($this->recordA->id, 'x'))->forTenant($this->a);
    $payload = serialize($job);

    expect($payload)->toContain($this->a->id)
        ->and($payload)->not->toContain($this->a->database->database)
        ->and($payload)->not->toContain($this->a->database->username);
});

test('a job without tenant context fails', function () {
    RecordLabelJob::dispatch($this->recordA->id, 'x');
})->throws(MissingTenantContext::class);

test('forCurrentTenant() refuses when no school is resolved', function () {
    (new RecordLabelJob($this->recordA->id, 'x'))->forCurrentTenant();
})->throws(MissingTenantContext::class);

test('forCurrentTenant() binds the job to the resolved school', function () {
    $job = Schools::in($this->a, fn () => (new RecordLabelJob($this->recordA->id, 'x'))->forCurrentTenant(), ResolutionPurpose::Request);

    expect($job->tenantId())->toBe($this->a->id);
});

test('a job for B run synchronously inside A\'s context is refused as cross-tenant', function () {
    Schools::in($this->a, function () {
        RecordLabelJob::dispatch($this->recordB->id, 'tampered')->forTenant($this->b);
    }, ResolutionPurpose::Request);
})->throws(CrossTenantAccessDenied::class);

test('after the job, no school remains resolved and the tenant connection has no database', function () {
    RecordLabelJob::dispatch($this->recordA->id, 'x')->forTenant($this->a);

    expect(app(TenantContext::class)->raw())->toBeNull()
        ->and(config('database.connections.tenant.database'))->toBeNull()
        ->and(config('database.connections.tenant.username'))->toBeNull()
        ->and(fn () => DB::connection('tenant')->select('select 1'))->toThrow(QueryException::class, 'hosts array is empty');
});

// Code review C-5 / C-7.
test('a queue worker clears any school left open before it takes the next job', function () {
    app(TenantDatabaseResolver::class)->activate($this->a, ResolutionPurpose::Job);

    event(new Looping('redis', 'default'));

    expect(app(TenantContext::class)->raw())->toBeNull()
        ->and(config('database.connections.tenant.database'))->toBeNull();
});

test('a job dispatched synchronously inside a subscription-only request of a suspended school is refused, as on a worker', function () {
    app(ChangeTenantStatus::class)($this->a, TenantStatus::Suspended, 'Unpaid');

    Schools::in($this->a, function () {
        RecordLabelJob::dispatch($this->recordA->id, 'x')->forTenant($this->a);
    }, ResolutionPurpose::SubscriptionOnly);
})->throws(TenantAccessDenied::class);

test('activating the same school twice is refused; nesting goes through run()', function () {
    $resolver = app(TenantDatabaseResolver::class);
    $resolver->activate($this->a, ResolutionPurpose::Request);

    $resolver->activate($this->a, ResolutionPurpose::Support);
})->throws(LogicException::class, 'already resolved');

// Security review S-8 / code review C-5: a real queue worker, not the sync driver.
test('on a real worker, a job for B after a job that left A open runs only against B', function () {
    config(['queue.default' => 'database']);
    $seen = [];
    Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$seen) {
        if ($q->connectionName === 'tenant') {
            $seen[] = $q->connection->getDatabaseName();
        }
    });

    LeaveSchoolOpenJob::dispatch($this->a->id)->onConnection('database');
    RecordLabelJob::dispatch($this->recordB->id, 'renamed on a worker')->forTenant($this->b)->onConnection('database');

    // The worker runs inside the test process. In the serial isolation run that process holds well over 128 MB (the
    // worker's default --memory), and a worker over its limit stops after the job in hand, leaving job B queued
    // (found in Prompt 17, when the isolation group grew). The ceiling is raised so this test measures isolation only.
    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096]);

    expect(DB::connection('central')->table('jobs')->count())->toBe(0)
        ->and(DB::connection('central')->table('failed_jobs')->count())->toBe(0)
        ->and(array_unique($seen))->toBe([$this->b->database->database])
        ->and(Schools::label($this->b, $this->recordB->id))->toBe('renamed on a worker');
});
