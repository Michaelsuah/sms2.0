<?php

declare(strict_types=1);

use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Models\CentralRecoveryCode;
use App\Modules\Identity\Models\RecoveryCode;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;

// AC2 (§18.5, AUT-02, §33.6 "enrollment and recovery"): recovery codes are issued once, stored hashed and work once;
// a second-factor reset is done only by ANOTHER authorized administrator, needs a reason and is audited; a user can
// never disable or replace their own second factor.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->messages = RecordingMessenger::install();
    $this->withoutDefer();
    $this->school = Identities::school('ac2');
});

test('AC2: ten recovery codes are shown once and stored only as keyed hashes', function () {
    $user = Identities::central('platform');
    $codes = Identities::signedIn($user);

    $stored = CentralRecoveryCode::query()->where('user_id', $user->id)->get();

    expect($codes)->toHaveCount(10)->each->toMatch('/^[2-9A-HJKMNP-Z]{5}-[2-9A-HJKMNP-Z]{5}$/')
        ->and(array_unique($codes))->toHaveCount(10)
        ->and($stored)->toHaveCount(10)
        ->and($stored->pluck('code_hash')->intersect($codes))->toBeEmpty()
        ->and($stored->pluck('code_hash')->intersect(array_map(fn ($c) => str_replace('-', '', $c), $codes)))->toBeEmpty();

    // Shown once: the enrolment page never shows them again.
    Identities::fresh();
    $this->get(route('platform.mfa.enrol'))->assertRedirect(route('platform.home'));
});

test('AC2: a recovery code signs in once and cannot be used again', function () {
    $user = Identities::schoolUser($this->school, [], ['principal' => null]);
    $codes = Identities::signedIn($user, $this->school);
    $this->post(route('school.logout'));

    Identities::login($user, $this->school)->assertRedirect(route('school.mfa.challenge'));
    Identities::challenge($user, $this->school, strtolower($codes[3]), recovery: true)->assertHasNoErrors()->assertRedirect(route('school.home'));
    Identities::fresh();
    $this->get(route('school.home'))->assertOk();

    $this->post(route('school.logout'));
    Identities::login($user, $this->school);
    Identities::challenge($user, $this->school, $codes[3], recovery: true)->assertHasErrors('code');

    expect(Identities::in($this->school, fn () => RecoveryCode::query()->where('user_id', $user->id)->whereNull('used_at')->count()))->toBe(9);
});

test('AC2: another administrator of the same domain resets the second factor, with reason, audit and notice', function () {
    $admin = Identities::central('platform', adminLevel: 10);
    $staff = Identities::central('platform');
    Identities::signedIn($staff);

    app(IdentityAdministration::class)->resetSecondFactor($admin, $staff, 'Lost phone, identity checked by call-back');

    $event = AuditEvent::query()->where('action', 'identity.mfa.reset')->sole();
    expect($staff->mfaFactors()->count())->toBe(0)
        ->and($staff->recoveryCodes()->count())->toBe(0)
        ->and($staff->userSessions()->whereNull('ended_at')->count())->toBe(0)
        ->and($event->actor_id)->toBe($admin->id)
        ->and($event->subject_id)->toBe($staff->id)
        ->and($event->reason)->toBe('Lost phone, identity checked by call-back')
        ->and($this->messages->for('mfa_reset_notice'))->toHaveCount(1);

    // The signed-in session of the reset user ends at its next request; the next sign-in must enrol again.
    Identities::fresh();
    $this->get(route('platform.home'))->assertRedirect(route('platform.login'));
    Identities::login($staff)->assertRedirect(route('platform.mfa.enrol'));
});

test('AC2: a school administrator resets a staff member\'s second factor over HTTP; it is in the school audit log', function () {
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => 10]);
    $bursar = Identities::schoolUser($this->school, [], ['bursar' => 5]);
    Identities::signedIn($bursar, $this->school);
    Identities::fresh();
    $this->post(route('school.logout'));
    Identities::signedIn($admin, $this->school);
    Identities::fresh();

    $this->post(route('school.identity.administer', ['user' => $bursar->id, 'action' => 'mfa-reset']), ['reason' => 'New phone; verified in person'])
        ->assertRedirect();

    Identities::in($this->school, function () use ($admin, $bursar) {
        $event = TenantAuditEvent::query()->where('action', 'identity.mfa.reset')->sole();
        expect($event->actor_id)->toBe($admin->id)->and($event->subject_id)->toBe($bursar->id)
            ->and($bursar->mfaFactors()->count())->toBe(0);
    });
});

test('AC2: the reset needs recent re-authentication and a reason', function () {
    $admin = Identities::central('platform', adminLevel: 10);
    $staff = Identities::central('platform');
    Identities::signedIn($admin);
    $this->travel(11)->minutes();
    Identities::fresh();

    $this->post(route('platform.identity.administer', ['user' => $staff->id, 'action' => 'mfa-reset']), ['reason' => 'x'])
        ->assertRedirect(route('platform.confirm'));
    $this->postJson(route('platform.identity.administer', ['user' => $staff->id, 'action' => 'mfa-reset']), ['reason' => 'Valid reason'])
        ->assertStatus(423);

    expect(fn () => app(IdentityAdministration::class)->resetSecondFactor($admin, $staff, ''))->toThrow(InvalidArgumentException::class);
});

test('AC2: nobody resets their own factor, a lower level, another school or another domain', function () {
    $other = Identities::school('ac2b');
    $platformAdmin = Identities::central('platform', adminLevel: 100);
    $governanceAdmin = Identities::central('governance', adminLevel: 100);
    $schoolAdmin = Identities::schoolUser($this->school, [], ['school_administrator' => 10]);
    $principal = Identities::schoolUser($this->school, [], ['principal' => 20]);
    $otherAdmin = Identities::schoolUser($other, [], ['school_administrator' => 10]);
    $admin = app(IdentityAdministration::class);

    $refused = [
        'self' => fn () => $admin->resetSecondFactor($platformAdmin, $platformAdmin, 'Self-service attempt'),
        'lower level' => fn () => Identities::in($this->school, fn () => $admin->resetSecondFactor($schoolAdmin, $principal, 'Lower level attempt')),
        'other school' => fn () => Identities::in($other, fn () => $admin->mayAdminister($otherAdmin, $schoolAdmin) ?: throw new AuthorizationException),
        'platform to school' => fn () => Identities::in($this->school, fn () => $admin->resetSecondFactor($platformAdmin, $schoolAdmin, 'Cross-domain attempt')),
        'governance to platform' => fn () => $admin->resetSecondFactor($governanceAdmin, Identities::central('platform'), 'Cross-domain attempt'),
        'no admin level' => fn () => $admin->resetSecondFactor(Identities::central('platform'), Identities::central('platform'), 'Not an administrator'),
    ];

    foreach ($refused as $case => $attempt) {
        expect($attempt)->toThrow(AuthorizationException::class, null, $case);
    }

    expect(AuditEvent::query()->where('action', 'identity.mfa.reset')->count())->toBe(0);
});

test('AC2: there is no self-service way to disable or replace a second factor', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->getName().' '.$r->uri());

    expect($routes->filter(fn ($r) => preg_match('/mfa.*(disable|delete|remove|destroy)|two.?factor.*(disable|delete)/i', (string) $r) === 1))->toBeEmpty();

    $user = Identities::central('platform');
    Identities::signedIn($user);
    expect(fn () => app(SecondFactor::class)->beginTotp($user))->toThrow(LogicException::class);
    Identities::fresh();
    $this->get(route('platform.mfa.enrol'))->assertRedirect(route('platform.home'));
});

// Per-role matrix (Prompt 06 §12, §18; code review C-2): recovery and administrator reset for EVERY D-61 category.

function schoolOf($test, Identity $user): ?Tenant
{
    return $user->authGuard()->isCentral() ? null : $test->school;
}

test('AC2 matrix: a recovery code signs in once for every D-61 category', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);
    $tenant = schoolOf($this, $user);
    $guard = $user->authGuard();
    $codes = Identities::signedIn($user, $this->school);
    Identities::fresh();
    $this->post(route($guard->route('logout')));

    Identities::login($user, $this->school)->assertRedirect(route($guard->route('mfa.challenge')));
    Identities::challenge($user, $tenant, $codes[0], recovery: true)->assertHasNoErrors()->assertRedirect(route($guard->homeRoute()));
    Identities::fresh();
    $this->get(route($guard->homeRoute()))->assertOk();

    Identities::fresh();
    $this->post(route($guard->route('logout')));
    Identities::login($user, $this->school);
    Identities::challenge($user, $tenant, $codes[0], recovery: true)->assertHasErrors('code');
})->with(array_keys(Identities::D61_CATEGORIES));

test('AC2 matrix: another administrator of the same domain resets the second factor for every D-61 category, audited', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);
    $tenant = schoolOf($this, $user);
    Identities::signedIn($user, $this->school);

    if ($tenant === null) {
        $admin = Identities::central($user->authGuard()->value, adminLevel: 10);
        app(IdentityAdministration::class)->resetSecondFactor($admin, $user, 'Lost phone; identity checked');
        $event = AuditEvent::query()->where('action', 'identity.mfa.reset')->sole();
        expect($event->domain)->toBe($user->authGuard()->value)->and($user->mfaFactors()->count())->toBe(0);
    } else {
        $admin = Identities::schoolUser($tenant, [], ['identity_administrator' => 10]);
        Identities::in($tenant, function () use ($admin, $user) {
            app(IdentityAdministration::class)->resetSecondFactor($admin, $user, 'Lost phone; identity checked');
            $event = TenantAuditEvent::query()->where('action', 'identity.mfa.reset')->sole();
            expect($event->actor_id)->toBe($admin->id)->and($event->reason)->toBe('Lost phone; identity checked')
                ->and($user->mfaFactors()->count())->toBe(0)->and($user->recoveryCodes()->count())->toBe(0);
        });
    }

    expect($this->messages->for('mfa_reset_notice'))->toHaveCount(1);
    Identities::fresh();
    $this->post(route($user->authGuard()->route('logout')));
    Identities::login($user, $this->school)->assertRedirect(route($user->authGuard()->route('mfa.enrol')));
})->with(array_keys(Identities::D61_CATEGORIES));
