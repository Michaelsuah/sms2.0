<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Geo\GeoJson;
use App\Modules\Registry\Models\GovernanceRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 14 (§8.8.1, §8.8.4, MAP-03, MAP-04, D-39): the authorized GeoJSON endpoints. The server applies the domain,
// the permission, the feature state and the geographic scope, minimises the fields per domain, caps the result and
// sends [longitude, latitude]; never the whole registry.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->districtA = Onboarding::district('Bong', 'Gbarnga');
    $this->districtB = Onboarding::district('Nimba', 'Sanniquellie');
    $this->a = Maps::school($this->districtA, 'Gbarnga Central School', '6.995600', '-9.472100');
    $this->b = Maps::school($this->districtB, 'Sanniquellie Public School', '7.362200', '-8.713900');
    $this->unverified = Maps::school($this->districtA, 'Suakoko Mission School', '7.002000', '-9.580000', verify: false);
    $this->onboarding = Onboarding::approved($this->districtB, ['school_name' => 'Ganta Hope Academy', 'latitude' => '7.236000', 'longitude' => '-8.981000']);
});

function p14Geo(string $route, array $query = []): TestResponse
{
    return test()->getJson(route($route, $query));
}

function p14Names(TestResponse $response): array
{
    $names = array_map(fn ($f) => $f['properties']['name'], $response->json('features'));
    sort($names);

    return $names;
}

test('platform: every located school and onboarding record, with status fields and [longitude, latitude]', function () {
    Identities::fullySignedIn(Maps::staff(['map.view']));

    $response = p14Geo('api.platform.schools.geo')->assertOk()
        ->assertHeader('Content-Type', 'application/geo+json')->assertHeader('Cache-Control', 'no-store, private');
    $byName = collect($response->json('features'))->keyBy('properties.name');

    expect(p14Names($response))->toBe(['Ganta Hope Academy', 'Gbarnga Central School', 'Sanniquellie Public School', 'Suakoko Mission School'])
        ->and($byName['Gbarnga Central School']['geometry']['coordinates'])->toBe([-9.4721, 6.9956])
        ->and($byName['Gbarnga Central School']['properties']['verification'])->toBe('verified')
        ->and($byName['Suakoko Mission School']['properties']['verification'])->toBe('pending')
        ->and($byName['Ganta Hope Academy']['properties']['kind'])->toBe('onboarding')
        ->and(array_keys($byName['Gbarnga Central School']['properties']))->each->toBeIn(GeoJson::PLATFORM_FIELDS)
        ->and($byName['Gbarnga Central School']['properties']['url'])->toBeNull() // no console permission: no links
        ->and($response->json('meta'))->toBe(['total' => 4, 'returned' => 4, 'capped' => false, 'cap' => 500]);
});

test('platform: console links only for holders of the console permissions', function () {
    Identities::fullySignedIn(Maps::staff(['map.view', 'onboarding.manage']));

    $byName = collect(p14Geo('api.platform.schools.geo')->assertOk()->json('features'))->keyBy('properties.name');
    expect($byName['Gbarnga Central School']['properties']['url'])->toBe(route('platform.console.school', ['code' => $this->a['code']]));
});

test('governance: a DEO sees only verified schools of the assigned district, with the minimum fields', function () {
    Identities::fullySignedIn(Maps::officer(GovernanceRole::Deo, $this->districtA->id));

    $response = p14Geo('api.governance.schools.geo')->assertOk();
    $feature = $response->json('features.0');

    expect(p14Names($response))->toBe(['Gbarnga Central School']) // not the unverified Suakoko, not district B
        ->and(array_keys($feature['properties']))->toBe(GeoJson::GOVERNANCE_FIELDS)
        ->and($feature['properties'])->not->toHaveKeys(['verification', 'tenant_status', 'onboarding', 'url', 'kind'])
        ->and($response->json('meta.total'))->toBe(1);
});

test('governance: a County Education Officer sees the county, the Ministry the whole country, a Principal the school', function () {
    Identities::fullySignedIn(Maps::officer(GovernanceRole::CountyOfficer, $this->districtB->county_id));
    expect(p14Names(p14Geo('api.governance.schools.geo')->assertOk()))->toBe(['Sanniquellie Public School']);

    Identities::fullySignedIn(Maps::officer(GovernanceRole::Ministry, null));
    expect(p14Names(p14Geo('api.governance.schools.geo')->assertOk()))->toBe(['Gbarnga Central School', 'Sanniquellie Public School']);

    Identities::fullySignedIn(Maps::officer(GovernanceRole::Principal, $this->b['record']->school_id));
    expect(p14Names(p14Geo('api.governance.schools.geo')->assertOk()))->toBe(['Sanniquellie Public School']);
});

test('governance: an officer with map.view but no active assignment sees nothing', function () {
    $officer = Maps::officer(GovernanceRole::Deo, $this->districtA->id);
    DB::connection('central')->table('governance_assignments')->where('central_user_id', $officer->id)
        ->update(['effective_from' => now()->addYear()->toDateString()]);
    Identities::fullySignedIn($officer);

    expect(p14Geo('api.governance.schools.geo')->assertOk()->json('features'))->toBe([]);
});

test('governance filters cannot reach platform facts, and a filter outside the scope returns nothing', function () {
    expect($this->districtB->code)->toMatch('/^\d{5}$/');
    Identities::fullySignedIn(Maps::officer(GovernanceRole::Deo, $this->districtA->id));

    expect(p14Names(p14Geo('api.governance.schools.geo', ['verification' => 'pending'])->assertOk()))->toBe(['Gbarnga Central School'])
        ->and(p14Geo('api.governance.schools.geo', ['district' => $this->districtB->code])->json('features'))->toBe([]);
});

test('the response is capped and says so', function () {
    config(['alt.mapping.geo.max_features' => 2]);
    Identities::fullySignedIn(Maps::staff(['map.view']));

    expect(p14Geo('api.platform.schools.geo')->assertOk()->json('meta'))->toBe(['total' => 4, 'returned' => 2, 'capped' => true, 'cap' => 2]);
});

test('only points inside the requested bounding box are sent', function () {
    Identities::fullySignedIn(Maps::staff(['map.view']));

    // Around Sanniquellie and Ganta only.
    expect(p14Names(p14Geo('api.platform.schools.geo', ['bbox' => '-9.1,7.1,-8.6,7.5'])->assertOk()))->toBe(['Ganta Hope Academy', 'Sanniquellie Public School']);
});

test('invalid filters are a 422 problem, never a silent full result', function (array $query) {
    Identities::fullySignedIn(Maps::staff(['map.view']));

    p14Geo('api.platform.schools.geo', $query)->assertStatus(422)->assertJsonStructure(['errors']);
})->with([
    'bbox with three numbers' => [['bbox' => '1,2,3']],
    'bbox reversed' => [['bbox' => '-8,7,-9,6']],
    'bbox out of range' => [['bbox' => '-200,7,-9,8']],
    'county not a code' => [['county' => 'Bong']],
    'district not a code' => [['district' => '1 OR 1=1']],
    'unknown verification' => [['verification' => 'everything']],
    'unknown onboarding' => [['onboarding' => 'draft']],
]);

test('a verification is visible at once: the cached result is invalidated', function () {
    Identities::fullySignedIn(Maps::officer(GovernanceRole::Deo, $this->districtA->id));
    expect(p14Names(p14Geo('api.governance.schools.geo')->assertOk()))->toBe(['Gbarnga Central School']);

    app(SchoolLocations::class)->verify(Maps::staff(['location.verify']), Maps::pending($this->unverified['profile']), 'Checked on the visit');

    expect(p14Names(p14Geo('api.governance.schools.geo')->assertOk()))->toBe(['Gbarnga Central School', 'Suakoko Mission School']);
});

test('refused without map.view, from another domain, or while the feature is not released', function () {
    Identities::fullySignedIn(Maps::staff(['onboarding.manage']));
    p14Geo('api.platform.schools.geo')->assertForbidden();

    Identities::fullySignedIn(Maps::officer(GovernanceRole::Deo, $this->districtA->id, ['dashboard.view']));
    p14Geo('api.governance.schools.geo')->assertForbidden();

    $officer = Maps::officer(GovernanceRole::Deo, $this->districtA->id);
    Identities::fullySignedIn($officer);
    p14Geo('api.platform.schools.geo')->assertForbidden();

    Features::release(ReleaseStatus::InDevelopment, 'platform.mapping');
    p14Geo('api.governance.schools.geo')->assertForbidden();
    Identities::fullySignedIn(Maps::staff(['map.view']));
    p14Geo('api.platform.schools.geo')->assertForbidden();
});
