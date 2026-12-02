<?php

declare(strict_types=1);

use App\Modules\Registry\Codes\CodeAllocator;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\CodeCounter;
use App\Support\Audit\AuditEvent;
use App\Support\Issuance\IssuanceHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Prompt 11, Q-023 safe default (P10-F7; §8.5 "never reused", §19.3; ADR 0014 B16): after a restore, no permanent code
// is issued until an operator has checked the counters against external evidence and released the hold.

uses(RefreshDatabase::class);

function p11Hold(): IssuanceHold
{
    $hold = new IssuanceHold;
    $hold->forceFill(['reason' => 'Restored from central backup (test)', 'placed_at' => now('UTC')])->save();

    return $hold;
}

function p11Allocate(): int
{
    return DB::connection('central')->transaction(fn () => app(CodeAllocator::class)->next('platform', 'counties', 'limit'));
}

test('an active hold refuses every code allocation, with a plain explanation', function () {
    $first = p11Allocate();
    p11Hold();

    expect(fn () => p11Allocate())->toThrow(RegistryRefused::class, 'registries:release-issuance-hold')
        ->and(CodeCounter::query()->where('scope_id', 'counties')->value('next_value'))->toBe($first + 1);
});

test('the release needs written evidence, moves counters only forward, and is audited', function () {
    p11Allocate();
    $hold = p11Hold();
    $current = CodeCounter::query()->where('scope_id', 'counties')->value('next_value');

    $this->artisan('registries:release-issuance-hold', ['hold' => $hold->id, '--evidence' => 'short'])->assertFailed();
    $this->artisan('registries:release-issuance-hold', ['hold' => $hold->id, '--evidence' => 'Checked against the printed county register of 2 Dec 2026', '--operator' => 'Test Operator',
        '--advance' => ['platform:counties:'.($current - 1)]])->assertFailed();
    expect($hold->refresh()->released_at)->toBeNull();

    $this->artisan('registries:release-issuance-hold', ['hold' => $hold->id, '--evidence' => 'Checked against the printed county register of 2 Dec 2026', '--operator' => 'Test Operator',
        '--advance' => ['platform:counties:'.($current + 5)]])->assertSuccessful();

    expect($hold->refresh()->released_at)->not->toBeNull()
        ->and($hold->release_evidence)->toContain('printed county register')
        ->and(CodeCounter::query()->where('scope_id', 'counties')->value('next_value'))->toBe($current + 5)
        ->and(AuditEvent::query()->where('action', 'registry.counter_advanced')->exists())->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'registry.issuance_hold_released')->exists())->toBeTrue()
        ->and(p11Allocate())->toBe($current + 5);
});

test('without a hold ID the command lists the active holds and the counters', function () {
    $hold = p11Hold();

    $this->artisan('registries:release-issuance-hold')->expectsOutputToContain($hold->id)->assertSuccessful();
});
