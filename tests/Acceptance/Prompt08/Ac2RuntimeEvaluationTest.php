<?php

declare(strict_types=1);

use App\Modules\Authorization\Scope\AssignmentService;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\SchoolUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Authorization\GradeSheetPolicy;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanPolicy;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// AC2 (FEA-03, §8.7.3, §16.2): runtime evaluation enforces all five conditions on the server — the feature is released,
// the school is entitled, the activation state permits the action, the role holds the permission, and the assignment
// or scope covers the record. Each condition is switched off on its own while the other four hold.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Features::platformUser();
    $this->school = Features::sampleSchool('ac2');
    Features::activate($this->admin, $this->school);
    $this->librarian = Identities::schoolUser($this->school, [], ['librarian' => null]);
    // A teacher holds no library permission.
    $this->clerk = Identities::schoolUser($this->school, [], ['teacher' => null]);
});

function sampleAllows($test, SchoolUser $user, string $action = 'manage'): bool
{
    return Identities::in($test->school, fn () => app(SampleLoanPolicy::class)->{$action}($user));
}

test('AC2: with all conditions met the request is allowed', function () {
    expect(sampleAllows($this, $this->librarian))->toBeTrue();
});

test('AC2 condition 1: an unreleased feature is refused even when entitled, active and permitted', function () {
    Features::release(ReleaseStatus::InDevelopment, 'library');
    expect(sampleAllows($this, $this->librarian))->toBeFalse();

    Features::release(ReleaseStatus::Retired, 'library');
    expect(sampleAllows($this, $this->librarian))->toBeFalse();

    Features::release(ReleaseStatus::GenerallyAvailable, 'library');
    expect(sampleAllows($this, $this->librarian))->toBeTrue();
});

test('AC2 condition 1: a production-gated capability is refused in production while its EV is open', function () {
    Features::enable($this->school, 'finance.holds');
    $gate = fn () => Identities::in($this->school, fn () => app(RuntimeFeatureGate::class)->permits('finance.holds', FeatureAction::Write));

    expect($gate())->toBeTrue();

    // The environment is restored even when an expectation fails (security review SEC8-N11).
    try {
        app()->detectEnvironment(fn () => 'production');
        Features::changed();
        expect($gate())->toBeFalse();

        config(['alt.features.closed_external_gates' => ['EV-02']]);
        Features::changed();
        expect($gate())->toBeTrue();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        Features::changed();
    }
});

test('AC2 condition 2: without entitlement (no plan, no grant in force) the request is refused (D8-4)', function () {
    $override = TenantFeatureOverride::query()->where('tenant_id', $this->school->id)->where('feature_key', 'library')->sole();

    // Revoking the only entitlement of a school that uses the feature is refused (architecture review C-2a) …
    expect(fn () => app(EntitlementService::class)->revokeOverride($this->admin, $override, 'Agreement ended'))
        ->toThrow(FeatureChangeRefused::class);

    // … but when an entitlement ends by itself (D8-4: here the grant's end date passes), every request is refused.
    $override->forceFill(['ends_at' => CarbonImmutable::now()->addMinute()])->save();
    Features::changed();
    $this->travel(2)->minutes();
    expect(sampleAllows($this, $this->librarian))->toBeFalse()->and(sampleAllows($this, $this->librarian, 'view'))->toBeFalse();

    // A plan that includes it entitles the school again.
    Features::planWith($this->school, 'library');
    expect(sampleAllows($this, $this->librarian))->toBeTrue();

    // A withhold override always wins over the plan (Entitlements); it is not applied while the school uses the
    // feature (architecture review C-2), so the rule is checked directly here.
    TenantFeatureOverride::query()->create([
        'tenant_id' => $this->school->id, 'feature_key' => 'library', 'effect' => OverrideEffect::Withhold, 'reason' => 'Withheld by AfroLandTech',
        'starts_at' => CarbonImmutable::now()->subMinute(), 'approved_by' => $this->admin->id,
    ]);
    Features::changed();
    expect(sampleAllows($this, $this->librarian))->toBeFalse();
});

test('AC2 condition 2: an override with an end date stops entitling at that date', function () {
    $other = Features::sampleSchool('ac2-end');
    app(EntitlementService::class)->override($this->admin, $other, 'library', OverrideEffect::Grant, 'Trial for one month', CarbonImmutable::now()->addMonth());
    app(ActivationService::class)->activate($this->admin, $other, 'library', 'Trial');
    $librarian = Identities::schoolUser($other, [], ['librarian' => null]);
    $check = fn () => Identities::in($other, fn () => app(SampleLoanPolicy::class)->manage($librarian));

    expect($check())->toBeTrue();
    $this->travel(31)->days();
    expect($check())->toBeFalse();
});

test('AC2 condition 3: the activation state must permit the action (Read-only: view only; Inactive: nothing)', function () {
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);
    expect(sampleAllows($this, $this->librarian, 'view'))->toBeTrue()->and(sampleAllows($this, $this->librarian))->toBeFalse();

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    expect(sampleAllows($this, $this->librarian, 'view'))->toBeFalse()->and(sampleAllows($this, $this->librarian))->toBeFalse();
});

test('AC2 condition 4: a role without the permission is refused although the feature is active', function () {
    expect(sampleAllows($this, $this->clerk))->toBeFalse();
});

test('AC2 condition 5: the assignment must cover the record although feature and permission hold', function () {
    Features::enable($this->school, 'grades');
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
    $math = ScopeTarget::classSubject('AY-2026', 'G10A', 'MATH');

    Identities::in($this->school, function () use ($teacher, $admin, $math) {
        expect(app(GradeSheetPolicy::class)->enterMarks($teacher, $math))->toBeFalse();
        app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today(), 'Timetable');
        expect(app(GradeSheetPolicy::class)->enterMarks($teacher, $math))->toBeTrue()
            ->and(app(GradeSheetPolicy::class)->enterMarks($teacher, ScopeTarget::classSubject('AY-2026', 'G10A', 'ENG')))->toBeFalse();
    });
});

test('AC2: the checks run on the server for routes too (feature middleware and the feature-aware permission middleware)', function () {
    SampleModule::routes();

    Identities::in($this->school, function () {
        $this->getJson('/_p08/loans')->assertOk();
        Features::release(ReleaseStatus::InDevelopment, 'library');
        $this->getJson('/_p08/loans')->assertNotFound();
        $this->postJson('/_p08/loans', ['title' => 'Atlas'])->assertNotFound();
    });
});

test('AC2: without a school, a released platform service is allowed, a released governance module too (D8-3), a school module never', function () {
    $gate = app(RuntimeFeatureGate::class);
    expect($gate->allows('platform.features', 'write'))->toBeTrue()
        ->and($gate->allows('platform.billing', 'view'))->toBeFalse()        // platform service in development
        ->and($gate->allows('governance.district_reporting', 'view'))->toBeFalse()
        ->and($gate->allows('library', 'view'))->toBeFalse()
        ->and($gate->allows('foundation.authentication', 'write'))->toBeTrue()
        ->and($gate->allows('no.such.feature', 'view'))->toBeFalse();

    // Released alone is not enough: what it requires must be released too (code review S5).
    Features::release(ReleaseStatus::Pilot, 'governance.district_reporting');
    expect(app(RuntimeFeatureGate::class)->allows('governance.district_reporting', 'view'))->toBeFalse();

    Features::release(ReleaseStatus::Pilot, 'governance.school_reporting', 'governance.assignments', 'platform.geography');
    expect(app(RuntimeFeatureGate::class)->allows('governance.district_reporting', 'view'))->toBeTrue()
        ->and(app(RuntimeFeatureGate::class)->allows('library', 'view'))->toBeFalse();
});
