<?php

declare(strict_types=1);

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Jobs\WithTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Tenancy\RecordLabelJob;

// AC4 (TEN-05): tenant-aware jobs fail without context.

uses(RefreshDatabase::class);

test('AC4: a tenant-aware job dispatched without a school fails before handle() runs', function () {
    RecordLabelJob::dispatch('01JD0000000000000000000000', 'x');
})->throws(MissingTenantContext::class);

test('AC4: a job whose school no longer exists in the registry fails', function () {
    RecordLabelJob::dispatch('01JD0000000000000000000000', 'x')->forTenant((new Tenant)->forceFill(['id' => '01JD0000000000000000000001']));
})->throws(TenantNotResolved::class);

test('AC4: the context middleware never calls the job when the school is missing', function () {
    $called = false;

    expect(fn () => (new WithTenantContext)->handle(new RecordLabelJob('x', 'y'), function () use (&$called) {
        $called = true;
    }))->toThrow(MissingTenantContext::class)
        ->and($called)->toBeFalse();
});

test('AC4: every tenant-aware job gets the context middleware from the trait', function () {
    expect((new RecordLabelJob('x', 'y'))->middleware()[0])->toBeInstanceOf(WithTenantContext::class);
});
