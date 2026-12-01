<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Identity\Identities;

// AC1 (§33.6, §18.5, D-61, AUT-02): login is refused server-side without a verified second factor for every D-61
// role category — platform staff, governance officers, school administrators including Principals (and the Vice
// Principal, Q-073), finance, payroll and HR users. Teachers and other roles may use MFA but are not forced.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Identities::school('ac1');
});

function homeOf(Identity $user): string
{
    return route($user->authGuard()->homeRoute());
}

test('AC1: a D-61 user whose password is accepted is sent to MFA enrolment, not signed in', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);

    Identities::login($user, $this->school)->assertHasNoErrors()->assertRedirect(route($user->authGuard()->route('mfa.enrol')));

    $required = fn () => app(MfaRequirement::class)->requiredFor($user);
    expect($user->authGuard()->isCentral() ? $required() : Identities::in($this->school, $required))->toBeTrue();
})->with(array_keys(Identities::D61_CATEGORIES));

test('AC1: before a second factor is verified every other route is refused on the server', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);
    Identities::login($user, $this->school);
    $guard = $user->authGuard();

    Identities::fresh();
    $this->get(homeOf($user))->assertRedirect(route($guard->route('mfa.enrol')));
    Identities::fresh();
    $this->get(route($guard->route('sessions')))->assertRedirect(route($guard->route('mfa.enrol')));
    Identities::fresh();
    $this->getJson(homeOf($user))->assertForbidden();
    Identities::fresh();
    $this->post(route($guard->route('sessions.others')))->assertForbidden();
    Identities::fresh();
    $this->get(route($guard->route('confirm')))->assertRedirect(route($guard->route('mfa.enrol')));
})->with(array_keys(Identities::D61_CATEGORIES));

test('AC1: enrolment with an authenticator code verifies the factor and opens the account', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);
    Identities::login($user, $this->school);

    $codes = Identities::enrolTotp($user, $user->authGuard()->isCentral() ? null : $this->school);

    expect($codes)->toHaveCount(10);
    Identities::fresh();
    $this->get(homeOf($user))->assertOk()->assertSee('You are signed in');
})->with(array_keys(Identities::D61_CATEGORIES));

test('AC1: at the next sign-in the second factor is challenged and access is refused until it is passed', function (string $category) {
    $user = Identities::ofCategory($category, $this->school);
    $tenant = $user->authGuard()->isCentral() ? null : $this->school;
    Identities::login($user, $this->school);
    Identities::enrolTotp($user, $tenant);
    Identities::fresh();
    $this->post(route($user->authGuard()->route('logout')))->assertRedirect();

    Identities::login($user, $this->school)->assertRedirect(route($user->authGuard()->route('mfa.challenge')));
    Identities::fresh();
    $this->get(homeOf($user))->assertRedirect(route($user->authGuard()->route('mfa.challenge')));

    Identities::challenge($user, $tenant, '000000')->assertHasErrors('code');
    Identities::fresh();
    $this->getJson(homeOf($user))->assertForbidden();

    Identities::challenge($user, $tenant)->assertHasNoErrors()->assertRedirect(homeOf($user));
    Identities::fresh();
    $this->get(homeOf($user))->assertOk();
})->with(array_keys(Identities::D61_CATEGORIES));

test('AC1: neither the school nor anyone else can switch MFA off for a D-61 role', function () {
    Identities::in($this->school, function () {
        // Since Prompt 07 the Bursar template is seeded at provisioning (N7-3, docs/decisions/2026-11-27-prompt-07-decisions.md).
        $role = Role::query()->firstOrCreate(['key' => 'bursar'], ['name' => 'Bursar', 'requires_mfa' => false]);
        $role->forceFill(['requires_mfa' => false])->save();

        expect($role->refresh()->requires_mfa)->toBeTrue();
    });

    $central = CentralRole::query()->create(['key' => 'ministry_officer', 'domain' => 'governance', 'name' => 'Ministry officer']);
    $central->forceFill(['requires_mfa' => false])->save();
    expect($central->refresh()->requires_mfa)->toBeTrue();

    // Every central identity needs MFA, even with no role at all (D-61 platform staff and governance officers).
    expect(app(MfaRequirement::class)->requiredFor(Identities::central('governance')))->toBeTrue();
});

test('AC1: the D-61 school role keys are pinned, and a raw database update of the flag does not switch MFA off', function () {
    expect(config('alt.auth.mfa.d61_school_role_keys'))->toEqualCanonicalizing([
        'school_administrator', 'principal', 'vice_principal_academics', 'bursar', 'finance_staff', 'payroll_officer', 'hr_officer',
    ]);

    $hr = Identities::schoolUser($this->school, [], ['hr_officer' => null]);
    Identities::in($this->school, function () use ($hr) {
        DB::connection('tenant')->table('roles')->update(['requires_mfa' => false]);

        expect(app(MfaRequirement::class)->requiredFor($hr))->toBeTrue();
    });
});

test('AC1: there is no remember-device option: the second factor is asked at every sign-in', function () {
    $user = Identities::central('platform');
    Identities::login($user);
    Identities::enrolTotp($user);

    foreach (range(1, 2) as $_) {
        Identities::fresh();
        $this->post(route('platform.logout'));
        Identities::login($user)->assertRedirect(route('platform.mfa.challenge'));
        Identities::challenge($user)->assertHasNoErrors();
    }

    expect(config('auth.guards'))->each(fn ($guard) => $guard->toHaveKey('driver', 'session'));
});

test('AC1: MFA is optional for a teacher, who can skip enrolment and is challenged only after enrolling', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);

    expect(Identities::in($this->school, fn () => app(MfaRequirement::class)->requiredFor($teacher)))->toBeFalse();
    Identities::login($teacher, $this->school)->assertRedirect(route('school.home'));
    Identities::fresh();
    $this->get(route('school.home'))->assertOk()->assertSee('Set up two-step login');
    Identities::fresh();
    $this->get(route('school.mfa.enrol'))->assertOk()->assertSee('Skip for now')->assertSee('optional');

    Identities::enrolTotp($teacher, $this->school);
    Identities::fresh();
    $this->post(route('school.logout'));
    Identities::login($teacher, $this->school)->assertRedirect(route('school.mfa.challenge'));
});

test('AC1: a governance officer cannot sign in on the platform page, nor platform staff on the governance page', function () {
    $officer = Identities::central('governance');
    $staff = Identities::central('platform');

    Identities::attempt(AuthGuard::Platform, $officer->email, Identities::PASSWORD)->assertHasErrors('form');
    Identities::attempt(AuthGuard::Governance, $staff->email, Identities::PASSWORD)->assertHasErrors('form');
});
