<?php

declare(strict_types=1);

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Mapping\Models\LocationCorrectionRequest;
use App\Modules\Mapping\Models\SchoolLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 14 (§14.7 "captured offline during a visit and submitted later as Pending", §8.8.2, MAP-01, MAP-02): the
// JSON submissions. Each is a retryable write with an Idempotency-Key: a replay never creates a second capture.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->district = Onboarding::district('Margibi', 'Kakata');
    $this->school = Maps::school($this->district, 'Kakata Rural Teachers School', '6.530000', '-10.350000');
});

function p14Post(string $route, array $parameters, array $body, string $key): TestResponse
{
    return test()->withHeader('Idempotency-Key', $key)->postJson(route($route, $parameters), $body);
}

test('an offline platform capture keeps the device time, is Pending, and a replay returns the same capture', function () {
    Identities::fullySignedIn(Maps::staff(['onboarding.manage']));
    $body = ['latitude' => '6.531200', 'longitude' => '-10.351900', 'method' => 'device', 'accuracy_m' => '12.5', 'captured_at' => '2026-11-28T10:15:00Z', 'offline' => true];

    $first = p14Post('api.platform.schools.locations', ['code' => $this->school['code']], $body, 'visit-0001-capture')->assertCreated()->assertJsonPath('status', 'pending');
    $again = p14Post('api.platform.schools.locations', ['code' => $this->school['code']], $body, 'visit-0001-capture')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
    $capture = SchoolLocation::query()->findOrFail($first->json('id'));

    expect($again->json('id'))->toBe($first->json('id'))
        ->and(SchoolLocation::query()->where('status', 'pending')->count())->toBe(1)
        ->and($capture->offline)->toBeTrue()->and($capture->captured_at->toIso8601String())->toBe('2026-11-28T10:15:00+00:00')
        ->and($capture->accuracy_m)->toBe('12.5')
        ->and($this->school['profile']->refresh()->latitude)->toBe('6.530000'); // the verified location stays in force
});

test('the same key with a different body is a conflict; a missing key is refused', function () {
    Identities::fullySignedIn(Maps::staff(['onboarding.manage']));

    p14Post('api.platform.schools.locations', ['code' => $this->school['code']], ['latitude' => '6.5', 'longitude' => '-10.3', 'method' => 'pin'], 'visit-0002-capture')->assertCreated();
    p14Post('api.platform.schools.locations', ['code' => $this->school['code']], ['latitude' => '6.6', 'longitude' => '-10.3', 'method' => 'pin'], 'visit-0002-capture')->assertStatus(409);
    $this->flushHeaders()->postJson(route('api.platform.schools.locations', ['code' => $this->school['code']]), ['latitude' => '6.6', 'longitude' => '-10.3'])->assertStatus(400);
});

test('a future device time is replaced by the server time; invalid coordinates and times are a 422 with field errors', function () {
    Identities::fullySignedIn(Maps::staff(['onboarding.manage']));

    $id = p14Post('api.platform.schools.locations', ['code' => $this->school['code']], ['latitude' => '6.5', 'longitude' => '-10.3', 'captured_at' => now()->addDays(3)->toIso8601String()], 'visit-0003-capture')
        ->assertCreated()->json('id');
    expect(SchoolLocation::query()->findOrFail($id)->captured_at->lessThanOrEqualTo(now()))->toBeTrue();

    $other = Maps::school($this->district, 'Kakata Second School', verify: true);
    p14Post('api.platform.schools.locations', ['code' => $other['code']], ['latitude' => '0', 'longitude' => '0'], 'visit-0004-capture')->assertStatus(422)->assertJsonStructure(['errors' => ['latitude']]);
    p14Post('api.platform.schools.locations', ['code' => $other['code']], ['latitude' => '6.5', 'longitude' => '-10.3', 'captured_at' => 'yesterday-ish'], 'visit-0005-capture')
        ->assertStatus(422)->assertJsonStructure(['errors' => ['captured_at']]);
    p14Post('api.platform.schools.locations', ['code' => $other['code']], ['latitude' => '-10.3', 'longitude' => '6.5'], 'visit-0006-capture')
        ->assertStatus(422)->assertJsonStructure(['errors' => ['confirm_warnings']]);
});

test('an unknown school code is a 404 only for permitted users; others get 403 first', function () {
    Identities::fullySignedIn(Maps::staff(['map.view']));
    p14Post('api.platform.schools.locations', ['code' => '99999999'], ['latitude' => '6.5', 'longitude' => '-10.3'], 'visit-0007-capture')->assertForbidden();

    Identities::fullySignedIn(Maps::staff(['onboarding.manage']));
    p14Post('api.platform.schools.locations', ['code' => '99999999'], ['latitude' => '6.5', 'longitude' => '-10.3'], 'visit-0008-capture')->assertNotFound();
});

test('a school administrator proposes a correction of the resolved school\'s own location', function () {
    $admin = Identities::schoolUser($this->school['tenant'], [], ['school_administrator' => null]);
    Identities::fullySignedIn($admin, $this->school['tenant']);

    $response = p14Post('api.school.location-corrections', [], ['latitude' => '6.528000', 'longitude' => '-10.347000', 'method' => 'device', 'reason' => 'The school moved to the new campus by the main road'], 'school-fix-0001')
        ->assertCreated()->assertJsonPath('status', 'pending');
    $request = LocationCorrectionRequest::query()->sole();

    expect($request->tenant_id)->toBe($this->school['tenant']->id)->and($request->school_location_id)->toBe($response->json('id'))
        ->and($request->requested_by)->toBe($admin->id)
        ->and(SchoolLocation::query()->findOrFail($response->json('id'))->captured_by_domain)->toBe('school')
        ->and($this->school['profile']->refresh()->latitude)->toBe('6.530000');
});

test('a correction needs a reason and location.propose_correction', function () {
    $admin = Identities::schoolUser($this->school['tenant'], [], ['school_administrator' => null]);
    Identities::fullySignedIn($admin, $this->school['tenant']);
    p14Post('api.school.location-corrections', [], ['latitude' => '6.528', 'longitude' => '-10.347', 'reason' => 'no'], 'school-fix-0002')
        ->assertStatus(422)->assertJsonStructure(['errors' => ['reason']]);

    $teacher = Identities::schoolUser($this->school['tenant'], [], ['teacher' => null]);
    Identities::fullySignedIn($teacher, $this->school['tenant']);
    p14Post('api.school.location-corrections', [], ['latitude' => '6.528', 'longitude' => '-10.347', 'reason' => 'We moved buildings'], 'school-fix-0003')->assertForbidden();
    expect(SchoolUser::query()->getConnection()->getName())->not->toBe('central')
        ->and(LocationCorrectionRequest::query()->count())->toBe(0);
});
