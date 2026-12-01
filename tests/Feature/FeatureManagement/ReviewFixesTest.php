<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\ApplyDeactivation;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Preview\PendingItem;
use App\Modules\FeatureManagement\Preview\PendingItemsProvider;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\FeatureStateResolver;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// Prompt 08 code review (docs/reviews/prompt-08-code-review.md): B1, S1–S4, S7, N6.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleModule::registerPendingItems();
    $this->admin = Features::platformUser();
    $this->school = Features::sampleSchool('fixes');
    $this->service = app(ActivationService::class);
});

function libraryState($test): FeatureState
{
    return app(RuntimeFeatureGate::class)->stateFor($test->school->refresh(), 'library');
}

test('B1: a deactivation cannot be scheduled while an activation is scheduled, and the reverse', function () {
    app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Agreement');
    $this->service->activate($this->admin, $this->school, 'library', 'Start of year', CarbonImmutable::now()->addDays(5));

    $preview = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::ReadOnly);
    expect(fn () => $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::ReadOnly, 'End of term', $preview, [], CarbonImmutable::now()->addDays(90)))
        ->toThrow(FeatureChangeRefused::class);

    // The other order: active with a scheduled deactivation; a scheduled or immediate activation is refused.
    $this->service->cancelSchedule($this->admin, $this->school, 'library', 'Start now instead');
    $this->service->activate($this->admin, $this->school, 'library', 'Started now');
    $preview = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::ReadOnly);
    $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::ReadOnly, 'End of term', $preview, [], CarbonImmutable::now()->addDays(90));

    expect(fn () => $this->service->cancelSchedule($this->admin, $this->school, 'library', 'x'))->toThrow(FeatureChangeRefused::class, 'reason');
    $this->travel(91)->days();
    $this->artisan('features:apply-schedules');
    expect(libraryState($this))->toBe(FeatureState::ReadOnly)
        ->and(TenantFeatureStateChange::query()->where('event', 'changed')->where('to_state', 'read_only')->sole()->reason)->toBe('End of term');
});

test('S1: a due schedule cancelled before the run is not applied; running twice applies once', function () {
    Features::activate($this->admin, $this->school);
    $preview = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::ReadOnly);
    $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::ReadOnly, 'End of term', $preview, [], CarbonImmutable::now()->addDay());

    $this->travel(2)->days();
    expect($this->service->applyDueSchedules()['deactivations_queued'])->toBe(1)
        ->and($this->service->applyDueSchedules()['deactivations_queued'])->toBe(0)
        ->and(TenantFeatureStateChange::query()->where('event', 'changed')->where('to_state', 'read_only')->count())->toBe(1);
});

test('S7: a scheduled deactivation to Inactive carries items that appeared since into Read-only (nothing dropped)', function () {
    Features::activate($this->admin, $this->school);
    $preview = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::Inactive);
    $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::Inactive, 'End of year', $preview, [], CarbonImmutable::now()->addDay());
    $late = Identities::in($this->school, fn () => SampleModule::add('Late request', 'pending'));

    $this->travel(2)->days();
    $this->artisan('features:apply-schedules');

    $change = TenantFeatureStateChange::query()->where('event', 'changed')->where('from_state', 'active')->sole();
    expect(libraryState($this))->toBe(FeatureState::ReadOnly)
        ->and($change->reason)->toContain('Read-only instead of Inactive')
        ->and($change->resolutions['sample_loan:'.$late]['action'])->toBe('carried')
        ->and(Identities::in($this->school, fn () => SampleModule::db()->table(SampleModule::TABLE)->where('id', $late)->value('status')))->toBe('pending');
});

test('S7/C-3: bulk deactivation needs a preview per school; to Inactive a school with pending items is refused, the others change', function () {
    $clean = Features::sampleSchool('fixes-clean');
    Features::activate($this->admin, $this->school);
    Features::activate($this->admin, $clean);
    Identities::in($this->school, fn () => SampleModule::add('Pending', 'pending'));

    $previews = $this->service->requestPreviews($this->admin, [$this->school, $clean], 'library', FeatureState::Inactive);
    $results = $this->service->deactivateMany($this->admin, [$this->school, $clean], 'library', FeatureState::Inactive, 'Programme ended', $previews);
    expect($results[$this->school->key])->toContain('1 pending item(s)')
        ->and(fn () => $this->service->deactivateMany($this->admin, [$clean], 'library', FeatureState::Inactive, 'No preview', []))->not->toThrow(FeatureChangeRefused::class);

    expect(libraryState($this))->toBe(FeatureState::Active)
        ->and(TenantFeatureStateChange::query()->where('tenant_id', $this->school->id)->whereIn('event', ['blocked'])->orWhere(fn ($q) => $q->where('tenant_id', $this->school->id)->where('to_state', 'inactive'))->count())->toBe(0)
        ->and(app(RuntimeFeatureGate::class)->stateFor($clean, 'library'))->toBe(FeatureState::Inactive);
});

test('S3: suspending a school through ChangeTenantStatus is seen at once (base set Read-only), without touching the cache by hand', function () {
    $gate = fn () => app(RuntimeFeatureGate::class)->stateFor($this->school->refresh(), 'students');
    expect($gate())->toBe(FeatureState::Active); // cached now

    app(ChangeTenantStatus::class)($this->school, TenantStatus::Suspended, 'Subscription overdue');

    expect($gate())->toBe(FeatureState::ReadOnly);
});

test('S2: a snapshot computed before a change is never stored under the key that is current after it', function () {
    Features::activate($this->admin, $this->school);
    $cache = app(FeatureStateCache::class);
    $keyBefore = $cache->key($this->school->id);
    $stale = app(FeatureStateResolver::class)->snapshot($this->school); // read before the change

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    $cache->put($keyBefore, $stale); // the slow request stores what it computed earlier

    expect($cache->key($this->school->id))->not->toBe($keyBefore)
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->school, 'library'))->toBe(FeatureState::Inactive);
});

test('S4: a duplicate ApplyDeactivation does nothing; a failing cancellation is recorded and the state is unchanged', function () {
    Features::activate($this->admin, $this->school);
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);
    dispatch((new ApplyDeactivation('library', 'read_only', 'Duplicate', [], null, null, null, false, false))->forTenant($this->school));
    expect(TenantFeatureStateChange::query()->where('event', 'changed')->where('to_state', 'read_only')->count())->toBe(1);

    $other = Features::sampleSchool('fixes-fail');
    Features::activate($this->admin, $other);
    app()->tag([FailingPendingItems::class], PendingItemsProvider::TAG);
    $id = $this->service->requestPreview($this->admin, $other, 'library', FeatureState::Inactive);

    expect(fn () => $this->service->deactivate($this->admin, $other, 'library', FeatureState::Inactive, 'Closing', $id,
        ['failing:1' => ['action' => 'cancel', 'reason' => 'Closed']]))->toThrow(RuntimeException::class, 'module unavailable');

    expect(app(RuntimeFeatureGate::class)->stateFor($other, 'library'))->toBe(FeatureState::Active)
        ->and(TenantFeatureStateChange::query()->where('tenant_id', $other->id)->where('event', 'blocked')->sole()->reason)->toContain('cancelling failing:1 failed');
});

test('N6: a preview built for Read-only cannot confirm a deactivation to Inactive', function () {
    Features::activate($this->admin, $this->school);
    $id = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::ReadOnly);

    expect(fn () => $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::Inactive, 'Closing', $id, []))
        ->toThrow(FeatureChangeRefused::class, 'expired or belongs to another change');
});

final class FailingPendingItems implements PendingItemsProvider
{
    public function featureKey(): string
    {
        return 'library';
    }

    public function pendingItems(): array
    {
        return [new PendingItem('library', 'failing', '1', 'Failing item')];
    }

    public function cancel(PendingItem $item, string $reason): void
    {
        throw new RuntimeException('module unavailable');
    }
}
