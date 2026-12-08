<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Mapping\Models\SchoolLocationHistory;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Support\Audit\AuditEvent;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 14 (§8.8.2, Table 13, D-60, MAP-01, MAP-02): onboarding coordinates become a pending capture; a different
// person verifies; a capture never overwrites the verified location until verified; rejection, withdrawal, expiry and
// the append-only history.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->alerts = new class implements SecurityAlerts
    {
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $this->alerts);
    $this->district = Onboarding::district('Montserrado', 'Greater Monrovia');
    $this->locations = app(SchoolLocations::class);
});

function p14Input(string $lat, string $lon, CaptureMethod $method = CaptureMethod::Pin, bool $confirm = false): LocationInput
{
    return new LocationInput($lat, $lon, $method, warningsConfirmed: $confirm);
}

test('provisioning turns the onboarding coordinates into one pending capture, shown as unverified', function () {
    $school = Maps::school($this->district, 'Kpelle Hill Mission School', verify: false);
    $pending = Maps::pending($school['profile']);
    $request = CentralApprovalRequest::query()->findOrFail($pending->approval_request_id);

    expect($pending->source)->toBe('onboarding')->and($pending->captured_by)->toBe((string) $school['record']->created_by)
        ->and($pending->contributor_ids)->toContain((string) $school['record']->created_by)
        ->and($school['profile']->location_status)->toBe('pending')
        ->and($school['profile']->latitude)->toBe('6.995600')
        ->and($request->status)->toBe(ApprovalStatus::Pending)
        ->and($request->expires_at->diffInDays(CarbonImmutable::now('UTC')->addDays(90), true))->toBeLessThan(1.0)
        ->and(SchoolLocationHistory::query()->where('school_profile_id', $school['profile']->id)->pluck('event')->all())->toBe(['captured'])
        ->and(SchoolLocation::query()->count())->toBe(1);

    // A resumed provisioning step finds the capture it already made.
    $this->locations->captureFromOnboarding($school['record'], $school['profile'], Maps::staff(['tenant.provision']));
    expect(SchoolLocation::query()->count())->toBe(1);
});

test('a school onboarded without coordinates gets no capture and no location', function () {
    $record = Onboarding::provisioned($this->district, ['latitude' => null, 'longitude' => null]);
    $profile = SchoolProfile::query()->where('school_id', $record->school_id)->firstOrFail();

    expect(SchoolLocation::query()->count())->toBe(0)->and($profile->latitude)->toBeNull();
});

test('the maker or the provisioner of the onboarding coordinates cannot verify; the attempt is audited and alerted', function () {
    $school = Maps::school($this->district, 'Bong Mines Public School', verify: false);
    $pending = Maps::pending($school['profile']);
    $maker = CentralUser::query()->findOrFail($school['record']->created_by);
    $grant = CentralRole::query()->create(['key' => 'p14_verify', 'domain' => 'platform', 'name' => 'Verifier']);
    $grant->permissions()->attach(CentralPermission::query()->where('domain', 'platform')->where('key', 'location.verify')->pluck('id')->all());
    $maker->roles()->attach($grant->id);
    app(Permissions::class)->flush();

    expect(fn () => $this->locations->verify($maker->refresh(), $pending, 'I checked it myself'))->toThrow(AuthorizationException::class)
        ->and($pending->refresh()->status)->toBe(LocationStatus::Pending)
        ->and(AuditEvent::query()->where('action', 'mapping.location.self_verification_refused')->count())->toBe(1)
        ->and($this->alerts->raised)->toContain('security.self_approval_attempt');

    // The person who provisioned the school is a contributor too.
    $provisioner = Maps::staff(['tenant.provision', 'location.verify']);
    $record = Onboarding::provisioned($this->district, ['school_name' => 'Gbarnga Road School'], $provisioner);
    $profile = SchoolProfile::query()->where('school_id', $record->school_id)->firstOrFail();
    expect(fn () => $this->locations->verify($provisioner, Maps::pending($profile), 'I provisioned it and checked'))->toThrow(AuthorizationException::class)
        ->and(AuditEvent::query()->where('action', 'mapping.location.self_verification_refused')->count())->toBe(2);
});

test('a different person holding location.verify verifies: the capture becomes the location in force', function () {
    $school = Maps::school($this->district, 'Careysburg Community School', verify: false);
    $pending = Maps::pending($school['profile']);

    $verified = $this->locations->verify(Maps::staff(['location.verify']), $pending, 'Matches the visit photo');
    $request = CentralApprovalRequest::query()->findOrFail($pending->approval_request_id);

    expect($verified->status)->toBe(LocationStatus::Verified)
        ->and($school['profile']->refresh()->location_status)->toBe('verified')
        ->and($request->status)->toBe(ApprovalStatus::Approved)->and($request->executed_at)->not->toBeNull()
        ->and(SchoolLocationHistory::query()->where('school_profile_id', $school['profile']->id)->orderBy('occurred_at')->pluck('event')->all())->toBe(['captured', 'verified'])
        ->and(AuditEvent::query()->where('action', 'mapping.location.verified')->exists())->toBeTrue();
});

test('a new capture never overwrites the verified location until verified; then the old one is superseded', function () {
    $school = Maps::school($this->district, 'Bensonville Lutheran School');
    $capturer = Maps::staff(['onboarding.manage']);

    $new = $this->locations->capture($capturer, $school['profile'], p14Input('6.448100', '-10.612300'));
    expect($school['profile']->refresh()->latitude)->toBe('6.995600')->and($school['profile']->location_status)->toBe('verified');

    $this->locations->verify(Maps::staff(['location.verify']), $new, 'Corrected after the second visit');
    expect($school['profile']->refresh()->latitude)->toBe('6.448100')
        ->and(SchoolLocation::query()->where('school_profile_id', $school['profile']->id)->where('status', 'superseded')->count())->toBe(1)
        ->and(SchoolLocationHistory::query()->where('school_profile_id', $school['profile']->id)->where('event', 'superseded')->value('from_latitude'))->toBe('6.995600');
});

test('only one capture per school waits for verification at a time', function () {
    $school = Maps::school($this->district, 'Arthington Baptist School', verify: false);

    expect(fn () => $this->locations->capture(Maps::staff(['onboarding.manage']), $school['profile'], p14Input('6.5', '-10.6')))
        ->toThrow(LocationRefused::class, 'already waiting');
});

test('rejection needs a reason; it keeps a verified location, and clears an unverified one', function () {
    $verifier = Maps::staff(['location.verify']);
    $kept = Maps::school($this->district, 'Todee Central School');
    $new = $this->locations->capture(Maps::staff(['onboarding.manage']), $kept['profile'], p14Input('6.6', '-10.5'));

    expect(fn () => $this->locations->reject($verifier, $new, 'no'))->toThrow(LocationRefused::class);
    $this->locations->reject($verifier, $new, 'The pin is on the river, not the school');
    expect($kept['profile']->refresh()->latitude)->toBe('6.995600')->and($kept['profile']->location_status)->toBe('verified');

    $cleared = Maps::school($this->district, 'Johnsonville Public School', verify: false);
    $this->locations->reject($verifier, Maps::pending($cleared['profile']), 'Coordinates of the district office, not the school');
    expect($cleared['profile']->refresh()->latitude)->toBeNull()->and($cleared['profile']->location_status)->toBe('rejected');
});

test('only the maker withdraws a pending capture; the request is cancelled', function () {
    $school = Maps::school($this->district, 'Dixville Academy');
    $maker = Maps::staff(['onboarding.manage']);
    $capture = $this->locations->capture($maker, $school['profile'], p14Input('6.4', '-10.7'));

    expect(fn () => $this->locations->withdraw(Maps::staff(['onboarding.manage']), $capture, 'Not mine'))->toThrow(AuthorizationException::class);
    $this->locations->withdraw($maker, $capture, 'Typed the wrong school');
    expect($capture->refresh()->status)->toBe(LocationStatus::Withdrawn)
        ->and(CentralApprovalRequest::query()->findOrFail($capture->approval_request_id)->status)->toBe(ApprovalStatus::Cancelled);
});

test('a capture not verified within the window expires; the verified location stays in force', function () {
    $school = Maps::school($this->district, 'Caldwell Elementary School');
    $capture = $this->locations->capture(Maps::staff(['onboarding.manage']), $school['profile'], p14Input('6.4', '-10.7'));

    $this->travel((int) config('alt.mapping.verification_ttl_days') + 1)->days();
    $this->artisan('mapping:expire')->assertSuccessful();

    expect($capture->refresh()->status)->toBe(LocationStatus::Expired)
        ->and($school['profile']->refresh()->latitude)->toBe('6.995600')
        ->and(fn () => $this->locations->verify(Maps::staff(['location.verify']), $capture, 'Too late now'))->toThrow(LocationRefused::class);
});

test('a verifier acting on an expired request closes it instead of verifying', function () {
    $school = Maps::school($this->district, 'Virginia Mission School', verify: false);
    $this->travel((int) config('alt.mapping.verification_ttl_days') + 1)->days();

    expect(fn () => $this->locations->verify(Maps::staff(['location.verify']), Maps::pending($school['profile']), 'Late decision'))
        ->toThrow(LocationRefused::class, 'expired');
    expect(SchoolLocation::query()->where('status', 'expired')->count())->toBe(1);
});

test('plausibility warnings must be confirmed by the maker, and travel with the capture to the verifier', function () {
    $school = Maps::school($this->district, 'Clay Ashland School');
    $capturer = Maps::staff(['onboarding.manage']);

    try {
        $this->locations->capture($capturer, $school['profile'], p14Input('-10.797160', '6.300774'));
        $this->fail('A swapped point must ask for confirmation');
    } catch (LocationRefused $e) {
        expect($e->errors)->toHaveKey('confirm_warnings');
    }
    $capture = $this->locations->capture($capturer, $school['profile'], p14Input('-10.797160', '6.300774', confirm: true));
    expect($capture->checks)->toHaveCount(1)->and($capture->checks[0])->toContain('swapped');
});

test('capture needs onboarding.manage, verification needs location.verify, and both need the feature released', function () {
    $school = Maps::school($this->district, 'Louisiana Public School', verify: false);
    $pending = Maps::pending($school['profile']);

    expect(fn () => $this->locations->verify(Maps::staff(['onboarding.manage', 'map.view']), $pending, 'Looks right'))->toThrow(AuthorizationException::class);

    Features::release(ReleaseStatus::InDevelopment, 'platform.mapping');
    expect(fn () => $this->locations->verify(Maps::staff(['location.verify']), $pending, 'Looks right'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->locations->capture(Maps::staff(['onboarding.manage']), $school['profile'], p14Input('6.4', '-10.7')))->toThrow(AuthorizationException::class);
});

test('the location history is append-only in the database', function () {
    $school = Maps::school($this->district, 'Millsburg Public School');

    expect(fn () => DB::connection('central')->table('school_location_history')->update(['reason' => 'changed']))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('central')->table('school_location_history')->delete())->toThrow(QueryException::class)
        ->and(SchoolLocationHistory::query()->where('school_profile_id', $school['profile']->id)->count())->toBe(2);
});
