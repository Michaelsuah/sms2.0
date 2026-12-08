<?php

declare(strict_types=1);

use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Geo\GeoJson;
use App\Modules\Mapping\Livewire\School\LocationCorrectionPage;
use App\Modules\Mapping\Livewire\SchoolLocationPage;
use App\Modules\Mapping\Livewire\SchoolMapPage;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Mapping\Models\SchoolLocationHistory;
use App\Modules\Onboarding\Livewire\OnboardingForm;
use App\Modules\Registry\Models\GovernanceRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// AC1 (MAP-01–MAP-04, §8.8.5): the §8.8.5 acceptance list. Device-location capture, manual pin placement, coordinate
// validation, approval and history, public visibility controls, geographic role restrictions, tenant isolation,
// tile-service failure behaviour, low-bandwidth performance and attribution. The browser half of the last three
// (a stopped tile service, a throttled phone, the visible attribution) is tests/e2e/map.spec.ts; this file proves the
// server half. The detailed cases are in tests/Feature/Mapping and tests/Isolation/MappingIsolationTest.php.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->districtA = Onboarding::district('Grand Gedeh', 'Zwedru');
    $this->districtB = Onboarding::district('Maryland', 'Harper');
    $this->a = Maps::school($this->districtA, 'Zwedru Multilateral School', '6.068000', '-8.136000');
    $this->b = Maps::school($this->districtB, 'Harper Cape Palmas School', '4.375000', '-7.717000');
    $this->capturer = Maps::staff(['onboarding.manage', 'map.view']);
    $this->verifier = Maps::staff(['location.verify', 'map.view']);
});

test('AC1 device-location capture: the device position and its reported accuracy are kept, as Pending', function () {
    Livewire::actingAs($this->capturer, 'platform');
    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])
        ->set('latitude', '6.068412')->set('longitude', '-8.136250')->set('method', 'device')->set('accuracy', '8.4')
        ->call('capture')->assertHasNoErrors();

    $capture = app(SchoolLocations::class)->pendingFor($this->a['profile']);
    expect($capture->method)->toBe(CaptureMethod::Device)->and($capture->accuracy_m)->toBe('8.4')
        ->and($capture->status)->toBe(LocationStatus::Pending)->and($capture->captured_by)->toBe($this->capturer->id);
});

test('AC1 device-location capture: a poor accuracy is shown as a warning the maker confirms, never a refusal', function () {
    Livewire::actingAs($this->capturer, 'platform');
    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])
        ->set('latitude', '6.068412')->set('longitude', '-8.136250')->set('method', 'device')->set('accuracy', '850')
        ->call('capture')->assertHasErrors('confirm_warnings')
        ->set('confirm_warnings', true)->call('capture')->assertHasNoErrors();

    expect(app(SchoolLocations::class)->pendingFor($this->a['profile'])->checks[0])->toContain('850.0 m');
});

test('AC1 manual pin placement: a pin (or typed coordinates) is captured the same way, and the onboarding form accepts it', function () {
    Livewire::actingAs($this->capturer, 'platform');
    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])
        ->set('latitude', '6.069100')->set('longitude', '-8.137700')->set('method', 'pin')->call('capture')->assertHasNoErrors();
    expect(app(SchoolLocations::class)->pendingFor($this->a['profile'])->method)->toBe(CaptureMethod::Pin);

    Livewire::actingAs(Maps::staff(['onboarding.manage', 'onboarding.contacts_view']), 'platform');
    Livewire::test(OnboardingForm::class)->assertSee('Place a pin on the map')->assertSee('Use this device')
        ->set('latitude', '0')->set('longitude', '0')->call('save')->assertHasErrors('latitude');
});

test('AC1 coordinate validation: format, range, (0, 0), and the swapped or sign hints', function () {
    $locations = app(SchoolLocations::class);
    $input = fn (string $lat, string $lon, bool $confirm = false) => new LocationInput($lat, $lon, CaptureMethod::Manual, warningsConfirmed: $confirm);

    foreach ([['6.0.1', '-8.1'], ['95', '-8.1'], ['6.1', '-190'], ['0', '0']] as [$lat, $lon]) {
        expect(fn () => $locations->capture($this->capturer, $this->a['profile'], $input($lat, $lon)))->toThrow(LocationRefused::class, 'Check the coordinates');
    }
    expect(fn () => $locations->capture($this->capturer, $this->a['profile'], $input('-8.136', '6.068')))->toThrow(LocationRefused::class, 'confirm');
    expect(SchoolLocation::query()->where('status', 'pending')->count())->toBe(0);
});

test('AC1 approval and history: a different person verifies; every step is in the append-only history with who, when and why', function () {
    $locations = app(SchoolLocations::class);
    $capture = $locations->capture($this->capturer, $this->a['profile'], new LocationInput('6.070000', '-8.140000', CaptureMethod::Pin));

    $capturerAlsoVerifier = $this->capturer;
    expect(fn () => $locations->verify($capturerAlsoVerifier, $capture, 'Self check'))->toThrow(AuthorizationException::class);
    $locations->verify($this->verifier, $capture, 'Agrees with the visit report');

    $history = SchoolLocationHistory::query()->where('school_profile_id', $this->a['profile']->id)->orderBy('occurred_at')->orderBy('id')->get();
    expect($history->pluck('event')->all())->toBe(['captured', 'verified', 'captured', 'superseded', 'verified'])
        ->and($history->last()->actor_id)->toBe($this->verifier->id)->and($history->last()->reason)->toBe('Agrees with the visit report')
        ->and($history->last()->from_latitude)->toBe('6.068000')->and($history->last()->to_latitude)->toBe('6.070000')
        ->and($this->a['profile']->refresh()->latitude)->toBe('6.070000');
});

test('AC1 public visibility controls: no public map; governance sees verified schools only, with minimal fields', function () {
    $this->getJson(route('api.governance.schools.geo'))->assertUnauthorized();
    $pending = Maps::school($this->districtA, 'Zwedru Pending Academy', '6.050000', '-8.150000', verify: false);

    Identities::fullySignedIn(Maps::officer(GovernanceRole::Ministry, null));
    $features = $this->getJson(route('api.governance.schools.geo'))->assertOk()->json('features');
    $names = array_column(array_column($features, 'properties'), 'name');
    sort($names);

    expect($names)->toBe(['Harper Cape Palmas School', 'Zwedru Multilateral School'])->and($names)->not->toContain($pending['record']->school_name)
        ->and(array_keys($features[0]['properties']))->toBe(GeoJson::GOVERNANCE_FIELDS);
});

test('AC1 geographic role restrictions: a DEO sees the assigned district, a County Education Officer the county', function () {
    Identities::fullySignedIn(Maps::officer(GovernanceRole::Deo, $this->districtA->id));
    expect(array_column(array_column($this->getJson(route('api.governance.schools.geo'))->json('features'), 'properties'), 'name'))->toBe(['Zwedru Multilateral School']);

    Identities::fullySignedIn(Maps::officer(GovernanceRole::CountyOfficer, $this->districtB->county_id));
    expect(array_column(array_column($this->getJson(route('api.governance.schools.geo'))->json('features'), 'properties'), 'name'))->toBe(['Harper Cape Palmas School']);
});

test('AC1 tenant isolation: a school proposes a correction only for itself, and never sees another school\'s location', function () {
    $adminA = Identities::schoolUser($this->a['tenant'], [], ['school_administrator' => null]);

    Identities::in($this->a['tenant'], function () use ($adminA) {
        Livewire::actingAs($adminA, 'school');
        Livewire::test(LocationCorrectionPage::class)->assertSee('6.068000')->assertDontSee('4.375000')
            ->set('latitude', '6.067000')->set('longitude', '-8.135000')->set('reason', 'The new gate is on the other road')->call('submit')->assertHasNoErrors();
    });
    Identities::in($this->b['tenant'], function () use ($adminA) {
        Livewire::actingAs($adminA, 'school');
        Livewire::test(LocationCorrectionPage::class)->assertForbidden();
    });

    expect(SchoolLocation::query()->where('status', 'pending')->pluck('school_profile_id')->all())->toBe([$this->a['profile']->id]);
});

test('AC1 tile-service failure: the map pages, the list and the capture form never depend on the tile server', function () {
    Http::preventStrayRequests();
    config(['alt.mapping.tiles.url' => 'http://tiles-are-down.invalid']);

    Livewire::actingAs($this->capturer, 'platform');
    Livewire::test(SchoolMapPage::class)->assertOk()->assertSee('Zwedru Multilateral School')->assertSee('Map unavailable');
    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])->assertOk()
        ->set('latitude', '6.068500')->set('longitude', '-8.136500')->call('capture')->assertHasNoErrors();
});

test('AC1 low-bandwidth performance: MapLibre is loaded only by map components, and the point data is capped and filtered', function () {
    $js = (string) file_get_contents(resource_path('js/map/index.js'));
    $app = (string) file_get_contents(resource_path('js/app.js'));

    expect($js)->not->toMatch('/^import .* from [\'"]maplibre-gl[\'"]/m')->toContain("import('maplibre-gl')")
        ->and($app)->not->toContain('maplibre-gl')
        ->and((int) config('alt.mapping.geo.max_features'))->toBeLessThanOrEqual(500);

    config(['alt.mapping.geo.max_features' => 1]);
    Identities::fullySignedIn(Maps::staff(['map.view']));
    $body = $this->getJson(route('api.platform.schools.geo'))->assertOk();
    expect($body->json('meta.capped'))->toBeTrue()->and($body->json('features'))->toHaveCount(1);
});

test('AC1 attribution: every release carries the OpenStreetMap attribution, and the map always shows it in full', function () {
    expect((string) file_get_contents(base_path('infra/maps/build-dev-release.sh')))->toContain('"attribution"] = "© OpenStreetMap contributors"')
        ->and((string) file_get_contents(base_path('infra/maps/make-fixture-release.py')))->toContain('"attribution": "© OpenStreetMap contributors"')
        ->and((string) file_get_contents(resource_path('js/map/index.js')))->toContain('attributionControl: { compact: false }');
});
