<?php

declare(strict_types=1);

use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Livewire\School\LocationCorrectionPage;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationCorrectionRequest;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Registry\Models\GovernanceRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 14 §11 (TEN-03, TEN-06, AUZ-04, MAP-01–MAP-03): school A vs school B for every new path. A school proposes
// and withdraws corrections only for the RESOLVED school; nothing in a request selects a school; the GeoJSON cache never
// serves one scope's points to another; school users reach no map query; and the location data lives only in the
// central database (§8.5), never in a school database.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->districtA = Onboarding::district('River Cess', 'Cestos');
    $this->districtB = Onboarding::district('Sinoe', 'Greenville');
    $this->a = Maps::school($this->districtA, 'Cestos City School', '5.460000', '-9.580000');
    $this->b = Maps::school($this->districtB, 'Greenville Public School', '5.010000', '-9.040000');
    $this->adminA = Identities::schoolUser($this->a['tenant'], [], ['school_administrator' => null]);
    $this->adminB = Identities::schoolUser($this->b['tenant'], [], ['school_administrator' => null]);
});

function p14Correction(string $lat, string $lon): LocationInput
{
    return new LocationInput($lat, $lon, CaptureMethod::Device, '6.0');
}

test('isolation: a correction from school A lands on A\'s profile only; A\'s user is refused while B is resolved', function () {
    Identities::in($this->a['tenant'], fn () => app(SchoolLocations::class)->proposeCorrection($this->adminA, p14Correction('5.461000', '-9.581000'), 'The pin is at the old site'));

    Identities::in($this->b['tenant'], function () {
        expect(fn () => app(SchoolLocations::class)->proposeCorrection($this->adminA, p14Correction('5.011000', '-9.041000'), 'Trying from the wrong school'))
            ->toThrow(AuthorizationException::class);
    });

    expect(LocationCorrectionRequest::query()->pluck('tenant_id')->all())->toBe([$this->a['tenant']->id])
        ->and(SchoolLocation::query()->where('status', 'pending')->pluck('school_profile_id')->all())->toBe([$this->a['profile']->id]);
});

test('isolation: the correction API takes the school from the resolved tenant, never from the body', function () {
    Identities::fullySignedIn($this->adminA, $this->a['tenant']);

    $this->withHeader('Idempotency-Key', 'iso-correction-0001')->postJson(route('api.school.location-corrections'), [
        'latitude' => '5.461000', 'longitude' => '-9.581000', 'reason' => 'Moved to the new campus',
        'school_code' => $this->b['code'], 'tenant_id' => $this->b['tenant']->id, 'school_profile_id' => $this->b['profile']->id,
    ])->assertCreated();

    expect(LocationCorrectionRequest::query()->sole()->tenant_id)->toBe($this->a['tenant']->id)
        ->and(SchoolLocation::query()->where('status', 'pending')->sole()->school_profile_id)->toBe($this->a['profile']->id);
});

test('isolation: school B\'s page never shows or withdraws A\'s correction, even with a user id that exists in both schools', function () {
    $capture = Identities::in($this->a['tenant'], fn () => app(SchoolLocations::class)->proposeCorrection($this->adminA, p14Correction('5.461000', '-9.581000'), 'Gate moved'));
    // A user of school B with the SAME id as A's administrator (ids are unique per school database only).
    $twin = Identities::schoolUser($this->b['tenant'], ['id' => $this->adminA->id], ['school_administrator' => null]);

    Identities::in($this->b['tenant'], function () use ($capture, $twin) {
        Livewire::actingAs($twin, 'school');
        Livewire::test(LocationCorrectionPage::class)->assertOk()->assertDontSee('Gate moved')->assertDontSee('5.461000')
            ->call('withdraw', $capture->id);
        expect(fn () => app(SchoolLocations::class)->withdraw($twin, $capture, 'Not ours'))->toThrow(AuthorizationException::class);
    });

    expect($capture->refresh()->status)->toBe(LocationStatus::Pending);
});

test('isolation: the GeoJSON cache never serves one scope\'s points to another', function () {
    $officerA = Maps::officer(GovernanceRole::Deo, $this->districtA->id);
    $officerB = Maps::officer(GovernanceRole::Deo, $this->districtB->id);

    Identities::fullySignedIn($officerA);
    $first = $this->getJson(route('api.governance.schools.geo'))->assertOk()->json('features.*.properties.name');
    Identities::fullySignedIn($officerB);
    $second = $this->getJson(route('api.governance.schools.geo'))->assertOk()->json('features.*.properties.name');
    $this->flushSession(); // a platform sign-in is a new session, not a domain switch
    Identities::fullySignedIn(Maps::staff(['map.view']));
    $platform = $this->getJson(route('api.platform.schools.geo'))->assertOk()->json('features.*.properties');

    expect($first)->toBe(['Cestos City School'])->and($second)->toBe(['Greenville Public School'])
        ->and($platform)->toHaveCount(2)->and($platform[0])->toHaveKey('verification');
});

test('isolation: school users reach no map query and no other domain\'s map page', function () {
    Identities::fullySignedIn($this->adminA, $this->a['tenant']);

    $this->getJson(route('api.platform.schools.geo'))->assertForbidden();
    $this->getJson(route('api.governance.schools.geo'))->assertForbidden();
    $this->get(route('platform.map.index'))->assertForbidden();
    $this->get(route('governance.map'))->assertForbidden();
    $this->get(route('platform.console.school.location', ['code' => $this->b['code']]))->assertForbidden();
});

test('isolation: location data lives in the central database only, never in a school database', function () {
    foreach ([$this->a['tenant'], $this->b['tenant']] as $tenant) {
        Identities::in($tenant, function () {
            foreach (['school_locations', 'school_location_history', 'location_correction_requests', 'map_releases'] as $table) {
                expect(Schema::connection('tenant')->hasTable($table))->toBeFalse();
            }
        });
    }
    expect(Schema::connection('central')->hasTable('school_locations'))->toBeTrue();
});

test('isolation: school users reach no correction photo, not even their own school\'s; the photo path is platform-only', function () {
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();
    $capture = Identities::in($this->a['tenant'], fn () => app(SchoolLocations::class)->proposeCorrection($this->adminA, p14Correction('5.461000', '-9.581000'), 'New gate', $png, 'png'));

    foreach ([[$this->adminA, $this->a['tenant']], [$this->adminB, $this->b['tenant']]] as [$user, $tenant]) {
        Identities::fullySignedIn($user, $tenant);
        $status = $this->get('/platform/map/locations/'.$capture->id.'/photo')->status();
        expect($status)->not->toBe(200);
        $this->flushSession();
    }
});
