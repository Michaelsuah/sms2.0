<?php

declare(strict_types=1);

use App\Modules\Identity\Admin\DeviceControl;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Http\Middleware\EnsureDeviceAllowed;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\DeviceStatus;
use App\Modules\Identity\Models\DeviceStatusChange;
use App\Support\Audit\AuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Identity\Identities;

// AC4 (§14.6.1, §14.6.3, AUT-04): device registration at sign-in stores only the §14.6.1 fields, references the
// user opaquely, and a Blocked or Revoked device is rejected at its next server contact while the user's other
// devices keep working. Account suspension stays a separate control (§14.6.3).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Identities::school('ac4');
    $this->platformAdmin = Identities::central('platform', adminLevel: 10);
});

test('AC4: the device registry table holds exactly the §14.6.1 columns', function () {
    expect(Schema::getColumnListing('devices'))->toEqualCanonicalizing(Device::COLUMNS);

    // Nothing that §14.6.1 rules out: hardware IDs, phone numbers, contacts, location, other apps, names, raw UA.
    $forbidden = '/imei|serial|phone|msisdn|contact|location|latitude|longitude|gps|apps|name$|^name|email|user_agent|ip/';
    expect(array_filter(Device::COLUMNS, fn ($c) => preg_match($forbidden, $c) === 1 && ! in_array($c, ['os_name', 'browser_name'], true)))->toBeEmpty();
});

test('AC4: first sign-in registers the installation with an opaque user reference and its status history', function () {
    $user = Identities::schoolUser($this->school, ['name' => 'Musu Kollie'], ['teacher' => null]);
    $installation = Identities::installationId();
    Identities::login($user, $this->school, installationId: $installation)->assertHasNoErrors();

    $device = Device::query()->sole();
    $opaque = Identities::in($this->school, fn () => $user->refresh()->opaqueRef());

    expect($device->installation_id)->toBe($installation)
        ->and($device->user_ref)->toBe($opaque)
        ->and($device->user_ref)->not->toBe($user->id)
        ->and($device->tenant_id)->toBe($this->school->id)
        ->and($device->domain)->toBe('school')
        ->and($device->status)->toBe(DeviceStatus::Active)
        ->and($device->mode)->toBe('browser')
        ->and($device->app_version)->toBe('2.0.0-test')
        ->and($device->sessions_count)->toBe(1)
        ->and($device->active_days)->toBe(1)
        ->and(json_encode($device->getAttributes()))->not->toContain('Musu')
        ->and(DeviceStatusChange::query()->where('device_id', $device->id)->sole()->to_status)->toBe(DeviceStatus::Active);

    // A second sign-in from the same installation is the same device, with one more session.
    $this->post(route('school.logout'));
    Identities::login($user, $this->school, installationId: $installation);
    expect(Device::query()->sole()->sessions_count)->toBe(2);
});

test('AC4: a sign-in without a valid random installation ID (UUID v4) is refused', function () {
    $user = Identities::central('platform');

    foreach (['', 'not-a-uuid', '123e4567-e89b-12d3-a456-426614174000', '359881234567890'] as $bad) {
        Identities::login($user, installationId: $bad)->assertHasErrors('form');
    }

    expect(Device::query()->count())->toBe(0);
});

test('AC4: a blocked device is rejected at its next contact; the user\'s other device keeps working', function () {
    $user = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $phone = Identities::installationId();
    $laptop = Identities::installationId();

    Identities::login($user, $this->school, installationId: $laptop);
    $laptopSession = $this->app['session']->driver()->all();
    $this->app['session']->driver()->flush();
    Identities::login($user, $this->school, installationId: $phone);

    app(DeviceControl::class)->block($this->platformAdmin, Device::query()->where('installation_id', $phone)->sole(), 'Reported stolen');

    Identities::fresh();
    $this->get(route('school.home'))->assertForbidden()
        ->assertHeader(EnsureDeviceAllowed::STATUS_HEADER, 'blocked')
        ->assertSee('An administrator has blocked this device');
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));

    // The laptop is unaffected.
    $this->app['session']->driver()->put($laptopSession);
    Identities::fresh();
    $this->get(route('school.home'))->assertOk();

    // Signing in again from the blocked phone is refused after the password check; unblocking restores it.
    Identities::login($user, $this->school, installationId: $phone)->assertHasErrors('form');
    app(DeviceControl::class)->unblock($this->platformAdmin, Device::query()->where('installation_id', $phone)->sole(), 'Recovered');
    Identities::login($user, $this->school, installationId: $phone)->assertHasNoErrors();

    expect(DeviceStatusChange::query()->pluck('to_status')->map->value->all())->toContain('blocked', 'active')
        ->and(AuditEvent::query()->where('action', 'device.status_changed')->where('tenant_key', $this->school->key)->count())->toBe(2);
});

test('AC4: a revoked device is told to drop its installation ID and can only come back as a new installation', function () {
    $user = Identities::central('platform');
    $installation = Identities::installationId();
    Identities::signedIn($user, installationId: $installation);
    $device = Device::query()->sole();

    app(DeviceControl::class)->revoke($this->platformAdmin, $device, 'Left the organisation');

    Identities::fresh();
    $this->getJson(route('platform.home'))->assertForbidden()->assertJson(['device_status' => 'revoked']);
    Identities::login($user, installationId: $installation)->assertHasErrors('form')->assertDispatched('alt-device-reset');
    expect(fn () => app(DeviceControl::class)->unblock($this->platformAdmin, $device->refresh(), 'Try to undo'))->toThrow(LogicException::class);

    Identities::login($user, installationId: Identities::installationId())->assertHasNoErrors();
    expect(Device::query()->count())->toBe(2);
});

test('AC4: blocking needs a platform user with authority and a reason', function () {
    $user = Identities::central('platform');
    Identities::login($user);
    $device = Device::query()->sole();

    expect(fn () => app(DeviceControl::class)->block(Identities::central('platform'), $device, 'No authority'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeviceControl::class)->block(Identities::central('governance', adminLevel: 99), $device, 'Wrong domain'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeviceControl::class)->block($this->platformAdmin, $device, ' '))->toThrow(InvalidArgumentException::class);
});

test('AC4: account suspension is a separate control: it signs the user out on every device', function () {
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => 10]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::login($teacher, $this->school);

    Identities::in($this->school, fn () => app(IdentityAdministration::class)->suspend($admin, $teacher, 'Contract ended'));

    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));
    expect(Device::query()->sole()->status)->toBe(DeviceStatus::Active);
    expect(Identities::login($teacher, $this->school)->errors()->first('form'))->toContain('suspended');
});
