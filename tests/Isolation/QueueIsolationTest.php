<?php

declare(strict_types=1);

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
