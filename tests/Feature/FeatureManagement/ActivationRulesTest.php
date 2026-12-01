<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\CatalogAdministration;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\FeatureDependency;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateResolver;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// Prompt 08 §12 automated tests: dependency blocking, schedules (time travel), base set, cache invalidation, authority.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Features::platformUser(['features.activate', 'plans.manage']);
    $this->school = Features::sampleSchool('rules');
    $this->service = app(ActivationService::class);
});

function stateOf($test, string $key): FeatureState
{
    return app(RuntimeFeatureGate::class)->stateFor($test->school->refresh(), $key);
}

test('dependency blocks activation and lists what must be activated first (§8.7.2)', function () {
    Features::release(ReleaseStatus::Pilot, 'learning', 'live_classes', 'classes', 'subjects', 'class_subjects', 'academic_year');
    app(EntitlementService::class)->override($this->admin, $this->school, 'live_classes', OverrideEffect::Grant, 'Pilot of live classes');
    app(EntitlementService::class)->override($this->admin, $this->school, 'learning', OverrideEffect::Grant, 'Pilot of online learning');

    try {
        $this->service->activate($this->admin, $this->school, 'live_classes', 'Pilot');
        $this->fail('Activation should be blocked');
    } catch (FeatureChangeRefused $refused) {
        expect($refused->getMessage())->toBe('Activate these first:')->and($refused->details)->toBe(['Online Learning']);
    }

    $this->service->activate($this->admin, $this->school, 'learning', 'Pilot');
    $this->service->activate($this->admin, $this->school, 'live_classes', 'Pilot');
    expect(stateOf($this, 'live_classes'))->toBe(FeatureState::Active);
});

test('a submodule needs its parent; a deactivated parent takes its active children down at run time', function () {
    Features::enable($this->school, 'finance.funds');
    expect(stateOf($this, 'finance.funds'))->toBe(FeatureState::Active);

    TenantFeatureState::query()->where('tenant_id', $this->school->id)->where('feature_key', 'finance')->update(['state' => 'inactive']);
    Features::changed();
    expect(stateOf($this, 'finance.funds'))->toBe(FeatureState::Inactive);
});

test('activation needs entitlement, a released feature and a school with normal access', function () {
    expect(fn () => $this->service->activate($this->admin, $this->school, 'library', 'No entitlement'))->toThrow(FeatureChangeRefused::class, 'not entitled');
    expect(fn () => $this->service->activate($this->admin, $this->school, 'payroll', 'Unreleased'))->toThrow(FeatureChangeRefused::class, 'not released');

    app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Agreement');
    $this->school->forceFill(['status' => TenantStatus::Suspended])->save();
    expect(fn () => $this->service->activate($this->admin, $this->school, 'library', 'Suspended'))->toThrow(FeatureChangeRefused::class, 'status');
});

test('scheduled activation fires at its time and not before (time travel)', function () {
    app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Agreement');
    $at = CarbonImmutable::now()->addDays(10)->startOfHour();
    $this->service->activate($this->admin, $this->school, 'library', 'Start of the academic year', $at);

    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive)
        ->and(TenantFeatureState::query()->where('feature_key', 'library')->sole()->state)->toBe(FeatureState::Scheduled);

    $this->travelTo($at->subMinute());
    $this->artisan('features:apply-schedules')->assertSuccessful();
    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive);

    $this->travelTo($at);
    $this->artisan('features:apply-schedules')->assertSuccessful();
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active)
        ->and(TenantFeatureStateChange::query()->where('event', 'changed')->where('to_state', 'active')->sole()->actor_display)->toBe('Feature schedule');
});

test('a scheduled activation whose entitlement ended is blocked at its time and recorded', function () {
    $override = app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Short trial', CarbonImmutable::now()->addDays(2));
    $this->service->activate($this->admin, $this->school, 'library', 'Later', CarbonImmutable::now()->addDays(5));

    $this->travel(5)->days();
    $this->artisan('features:apply-schedules')->assertSuccessful();

    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive)
        ->and(TenantFeatureStateChange::query()->where('event', 'blocked')->sole()->reason)->toContain('not entitled')
        ->and(TenantFeatureState::query()->where('feature_key', 'library')->sole()->state)->toBe(FeatureState::Inactive);
});

test('scheduled deactivation fires at its time; a cancelled schedule never fires', function () {
    Features::activate($this->admin, $this->school);
    $previewId = $this->service->requestPreview($this->admin, $this->school, 'library', FeatureState::ReadOnly);
    $at = CarbonImmutable::now()->addDays(3);
    $this->service->deactivate($this->admin, $this->school, 'library', FeatureState::ReadOnly, 'End of term', $previewId, [], $at);

    $this->travelTo($at->subMinute());
    $this->artisan('features:apply-schedules');
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);

    $this->travelTo($at);
    $this->artisan('features:apply-schedules');
    expect(stateOf($this, 'library'))->toBe(FeatureState::ReadOnly);

    // Schedule again, then cancel: nothing happens at the time.
    $this->service->activate($this->admin, $this->school, 'library', 'Reopen next week', CarbonImmutable::now()->addWeek());
    $this->service->cancelSchedule($this->admin, $this->school, 'library', 'Not reopening after all');
    $this->travel(8)->days();
    $this->artisan('features:apply-schedules');
    expect(stateOf($this, 'library'))->toBe(FeatureState::ReadOnly);
});

test('the base record set cannot be activated or deactivated; it is Active for an active school and Read-only when suspended (D-49)', function () {
    foreach (['students', 'dashboard', 'hr.staff_records', 'class_sponsors'] as $key) {
        expect(fn () => $this->service->requestPreview($this->admin, $this->school, $key, FeatureState::Inactive))->toThrow(FeatureChangeRefused::class, 'base school record set')
            ->and(fn () => $this->service->activate($this->admin, $this->school, $key, 'Not possible'))->toThrow(FeatureChangeRefused::class, 'base school record set');
    }

    expect(stateOf($this, 'students'))->toBe(FeatureState::Active);
    $this->school->forceFill(['status' => TenantStatus::Suspended])->save();
    Features::changed();
    expect(stateOf($this, 'students'))->toBe(FeatureState::ReadOnly)
        ->and(FeatureStateResolver::ceiling(TenantStatus::PendingDeletion))->toBe(FeatureState::Inactive);
});

test('Feature Management itself and platform services cannot be activated per school or have a fixed release changed', function () {
    expect(fn () => $this->service->activate($this->admin, $this->school, 'platform.features', 'x x x'))->toThrow(FeatureChangeRefused::class, 'platform service')
        ->and(fn () => app(CatalogAdministration::class)->setReleaseStatus($this->admin, 'platform.features', ReleaseStatus::Retired, 'Should never work'))
        ->toThrow(FeatureChangeRefused::class, 'fixed');
});

test('the cache is invalidated on every change: state, override, release status, plan', function () {
    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive); // cached now
    app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Agreement');
    $this->service->activate($this->admin, $this->school, 'library', 'Go live now');
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);

    // A catalog-wide change (release status) invalidates every school: a platform service becomes usable at once.
    expect(stateOf($this, 'platform.devices'))->toBe(FeatureState::Inactive);
    app(CatalogAdministration::class)->setReleaseStatus($this->admin, 'platform.devices', ReleaseStatus::Pilot, 'Device console ready');
    expect(stateOf($this, 'platform.devices'))->toBe(FeatureState::Active);

    // A plan change of the school is seen at once (the override is revoked, the plan entitles).
    Features::planWith($this->school, 'library');
    app(EntitlementService::class)->revokeOverride($this->admin, TenantFeatureOverride::query()->sole(), 'Now on a plan');
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive);
});

test('C-2: changes that would cut off a school that uses a feature are refused until it is deactivated per school', function () {
    Features::activate($this->admin, $this->school);
    $plan = app(EntitlementService::class)->createPlan($this->admin, 'with-library', 'With library');
    app(EntitlementService::class)->setPlanFeatures($this->admin, $plan, ['library'], 'Bundle');
    app(EntitlementService::class)->assignPlan($this->admin, $this->school, 'with-library', 'Moves to a plan');
    app(EntitlementService::class)->revokeOverride($this->admin, TenantFeatureOverride::query()->sole(), 'The plan entitles now');

    $refused = fn (Closure $change) => expect($change)->toThrow(FeatureChangeRefused::class);
    $refused(fn () => app(CatalogAdministration::class)->setReleaseStatus($this->admin, 'library', ReleaseStatus::InDevelopment, 'Pull back'));
    $refused(fn () => app(EntitlementService::class)->override($this->admin, $this->school->refresh(), 'library', OverrideEffect::Withhold, 'Withhold it'));
    $refused(fn () => app(EntitlementService::class)->setPlanFeatures($this->admin, $plan, [], 'Empty the plan'));
    $refused(fn () => app(EntitlementService::class)->setPlanActive($this->admin, $plan, false, 'Retire the plan'));
    $refused(fn () => app(EntitlementService::class)->assignPlan($this->admin, $this->school->refresh(), null, 'Remove the plan'));
    $refused(fn () => app(CatalogAdministration::class)->addDependency($this->admin, 'library', 'communication', 'Needs the notice board'));
    // C-2a: revoking the only grant of a school that uses the feature (and whose plan does not include it).
    $other = Features::sampleSchool('rules-grant');
    Features::activate($this->admin, $other);
    $refused(fn () => app(EntitlementService::class)->revokeOverride($this->admin, TenantFeatureOverride::query()->where('tenant_id', $other->id)->sole(), 'End the grant'));
    // A released base entry is never taken back (D-49).
    Features::release(ReleaseStatus::Pilot, 'dashboard');
    $refused(fn () => app(CatalogAdministration::class)->setReleaseStatus($this->admin, 'dashboard', ReleaseStatus::Retired, 'Retire the dashboard'));

    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);

    // After a proper per-school deactivation the plan can change.
    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    app(EntitlementService::class)->assignPlan($this->admin, $this->school->refresh(), null, 'Remove the plan');
    expect($this->school->refresh()->plan_ref)->toBeNull();
});

test('the cached snapshot is reused within its validity and recomputed when an override ends', function () {
    app(EntitlementService::class)->override($this->admin, $this->school, 'library', OverrideEffect::Grant, 'Week trial', CarbonImmutable::now()->addWeek());
    $this->service->activate($this->admin, $this->school, 'library', 'Trial');
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);

    // A direct database change (bypassing the services) is not seen while the cache is valid: proof it is cached.
    TenantFeatureState::query()->where('feature_key', 'library')->update(['state' => 'inactive']);
    expect(stateOf($this, 'library'))->toBe(FeatureState::Active);
    TenantFeatureState::query()->where('feature_key', 'library')->update(['state' => 'active']);

    $this->travel(8)->days();
    expect(stateOf($this, 'library'))->toBe(FeatureState::Inactive);
});

test('only a platform user holding features.activate can change states; plans need plans.manage (§10 security)', function () {
    $operator = Features::platformUser(['audit.view']);
    $governance = Identities::central('governance');

    foreach ([$operator, $governance] as $actor) {
        expect(fn () => $this->service->activate($actor, $this->school, 'library', 'Not allowed'))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->service->requestPreview($actor, $this->school, 'library', FeatureState::Inactive))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->service->activateMany($actor, [$this->school], 'library', 'Not allowed'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(EntitlementService::class)->override($actor, $this->school, 'library', OverrideEffect::Grant, 'Not allowed'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(EntitlementService::class)->createPlan($actor, 'basic', 'Basic'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CatalogAdministration::class)->setReleaseStatus($actor, 'library', ReleaseStatus::Pilot, 'Not allowed'))->toThrow(AuthorizationException::class);
    }

    $activator = Features::platformUser(['features.activate']);
    expect(fn () => app(EntitlementService::class)->createPlan($activator, 'basic', 'Basic'))->toThrow(AuthorizationException::class);
});

test('bulk activation checks each school on its own (selected schools and all schools on a plan)', function () {
    $entitled = Features::sampleSchool('bulk-a');
    $notEntitled = Features::sampleSchool('bulk-b');
    $plan = Features::planWith($entitled, 'library');

    $results = $this->service->activateMany($this->admin, [$entitled, $notEntitled], 'library', 'Term rollout');
    expect($results[$entitled->key])->toBe('activated')->and($results[$notEntitled->key])->toContain('not entitled');

    $onPlan = Tenant::query()->where('plan_ref', $plan->key)->get();
    expect($onPlan->pluck('key')->all())->toBe([$entitled->key]);

    $previews = $this->service->requestPreviews($this->admin, $onPlan, 'library', FeatureState::ReadOnly);
    $results = $this->service->deactivateMany($this->admin, $onPlan, 'library', FeatureState::ReadOnly, 'Term ended', $previews);
    expect($results)->toBe([$entitled->key => 'queued'])
        ->and(app(RuntimeFeatureGate::class)->stateFor($entitled, 'library'))->toBe(FeatureState::ReadOnly)
        ->and(TenantFeatureStateChange::query()->where('tenant_id', $entitled->id)->where('event', 'changed')->whereNotNull('batch_id')->count())->toBe(2);
});

test('administrators configure dependencies: no cycles, no base-on-central, catalog ones are not removable', function () {
    $admin = app(CatalogAdministration::class);

    expect(fn () => $admin->addDependency($this->admin, 'learning', 'live_classes', 'Would be a cycle'))->toThrow(FeatureChangeRefused::class, 'cycle')
        ->and(fn () => $admin->addDependency($this->admin, 'students', 'finance', 'Base on central'))->toThrow(FeatureChangeRefused::class, 'D-49');

    $added = $admin->addDependency($this->admin, 'library', 'communication', 'Library notices use the notice board');
    expect($added->source)->toBe(FeatureDependency::SOURCE_ADMIN);
    $admin->removeDependency($this->admin, $added, 'Not needed after all');

    $catalogDependency = FeatureDependency::query()->where('feature_key', 'live_classes')->where('requires_key', 'learning')->sole();
    expect(fn () => $admin->removeDependency($this->admin, $catalogDependency, 'Try to remove'))->toThrow(FeatureChangeRefused::class, 'cannot be removed');
});

test('plans hold only centrally activated features; plan codes are permanent', function () {
    $entitlements = app(EntitlementService::class);
    $plan = $entitlements->createPlan($this->admin, 'standard', 'Standard');

    expect(fn () => $entitlements->createPlan($this->admin, 'standard', 'Again'))->toThrow(FeatureChangeRefused::class, 'permanent')
        ->and(fn () => $entitlements->setPlanFeatures($this->admin, $plan, ['students'], 'Base'))->toThrow(FeatureChangeRefused::class);

    $entitlements->setPlanFeatures($this->admin, $plan, ['library', 'finance'], 'Standard bundle');
    expect($plan->featureKeys())->toEqualCanonicalizing(['library', 'finance']);
});
