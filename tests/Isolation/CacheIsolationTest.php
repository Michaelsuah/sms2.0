<?php

declare(strict_types=1);

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Isolation\Support\Schools;

// TEN-06: school cache keys are prefixed t:{tenant_id}: and never collide.

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a] = Schools::provision('a');
    [$this->b] = Schools::provision('b');
});

test('the same key in two schools holds two separate values', function () {
    Schools::in($this->a, fn () => app(TenantCache::class)->put('dashboard', 'A data', 60), ResolutionPurpose::Request);
    Schools::in($this->b, fn () => app(TenantCache::class)->put('dashboard', 'B data', 60), ResolutionPurpose::Request);

    $keyA = Schools::in($this->a, fn () => app(TenantCache::class)->key('dashboard'), ResolutionPurpose::Request);
    $keyB = Schools::in($this->b, fn () => app(TenantCache::class)->key('dashboard'), ResolutionPurpose::Request);

    expect($keyA)->toBe('t:'.$this->a->id.':dashboard')
        ->and($keyB)->toBe('t:'.$this->b->id.':dashboard')
        ->and(Schools::in($this->a, fn () => app(TenantCache::class)->get('dashboard'), ResolutionPurpose::Request))->toBe('A data')
        ->and(Schools::in($this->b, fn () => app(TenantCache::class)->get('dashboard'), ResolutionPurpose::Request))->toBe('B data');
});

test('B cannot see or forget A\'s entry', function () {
    Schools::in($this->a, fn () => app(TenantCache::class)->put('only-a', 'secret', 60), ResolutionPurpose::Request);

    Schools::in($this->b, function () {
        expect(app(TenantCache::class)->has('only-a'))->toBeFalse();
        app(TenantCache::class)->forget('only-a');
    }, ResolutionPurpose::Request);

    expect(Schools::in($this->a, fn () => app(TenantCache::class)->get('only-a'), ResolutionPurpose::Request))->toBe('secret');
});

test('the school cache refuses to work with no school resolved', function () {
    app(TenantCache::class)->get('dashboard');
})->throws(MissingTenantContext::class);
