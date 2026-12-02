<?php

declare(strict_types=1);

use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Livewire\Activate;
use App\Modules\Identity\Livewire\MfaEnrol;
use App\Modules\Identity\Models\CentralAccountActivation;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Registry\Models\School;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;
use Tests\Fixtures\Onboarding\Onboarding;

// D6-5 (Prompt 12; P06-F6, P06-F11, P06-F17; ADR 0017 §5): an invited or factor-reset privileged account sets up its
// second factor only in a browser session that opened its single-use activation link.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->messages = RecordingMessenger::install();
    $this->record = Onboarding::provisioned();
    $this->tenant = Onboarding::tenant($this->record);
    $this->code = School::query()->findOrFail($this->record->school_id)->code;
    preg_match('/activate\/\d{8}\/([A-Za-z0-9]{48})/', $this->messages->for('account_activation_invitation')[0]->text, $m);
    $this->token = $m[1];
    $this->password = 'a long passphrase for kakata';
});

function invitedAdmin(object $test): SchoolUser
{
    return Identities::in($test->tenant, fn () => SchoolUser::query()->where('email', $test->record->admin_email)->firstOrFail());
}

test('D6-5: the invited administrator chooses a password from the link, signs in and must set up two-step login', function () {
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $this->token, 'school' => $this->code])
        ->set('password', $this->password)->set('password_confirmation', $this->password)->call('submit')
        ->assertHasNoErrors()->assertRedirect(route('school.login'));

    $admin = invitedAdmin($this);
    Identities::login($admin, $this->tenant, $this->password, identifier: $this->record->admin_email)->assertHasNoErrors()->assertRedirect(route('school.mfa.enrol'));
    Identities::enrolTotp($admin, $this->tenant);

    expect(invitedAdmin($this)->activationRequired())->toBeFalse()
        ->and(AuditEvent::query()->exists())->toBeTrue();
    Identities::in($this->tenant, fn () => expect(TenantAuditEvent::query()->whereIn('action', ['identity.activation_issued', 'identity.activation_used', 'identity.mfa.enrolled'])->count())->toBe(3));
});

test('D6-5: someone who knows the password but did not open the link in their browser cannot register an authenticator', function () {
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $this->token, 'school' => $this->code])
        ->set('password', $this->password)->set('password_confirmation', $this->password)->call('submit');

    // Another browser: a fresh session with the same password.
    session()->flush();
    Identities::fresh();
    $admin = invitedAdmin($this);
    Identities::login($admin, $this->tenant, $this->password, identifier: $this->record->admin_email)->assertHasNoErrors();

    Identities::in($this->tenant, function () use ($admin) {
        $page = Livewire::test(MfaEnrol::class, ['guard' => 'school'])->assertSet('needsActivation', true)->assertSee('Open your activation link first');
        $page->set('code', '123456')->call('confirm');
        expect($admin->mfaFactors()->count())->toBe(0);
    });
});

test('D6-5: an activation link works once and expires', function () {
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $this->token, 'school' => $this->code])
        ->set('password', $this->password)->set('password_confirmation', $this->password)->call('submit')->assertHasNoErrors();
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $this->token, 'school' => $this->code])->assertSee('not valid or has expired');

    // A new invitation, then time passes beyond the limit.
    Identities::in($this->tenant, fn () => app(AccountActivations::class)->issue(invitedAdmin($this), AccountActivations::INVITATION));
    preg_match('/activate\/\d{8}\/([A-Za-z0-9]{48})/', $this->messages->for('account_activation_invitation')[1]->text, $m);
    $this->travel((int) config('alt.auth.activation.expire_hours') + 1)->hours();
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $m[1], 'school' => $this->code])->assertSee('not valid or has expired');
});

test('D6-5: resetting the second factor of an MFA-required account sends an activation link instead of a plain notice', function () {
    $admin = Identities::central('platform', 100);
    $target = Identities::central('platform', 50);
    Identities::signedIn($target);
    Identities::fresh();
    session()->flush();

    app(IdentityAdministration::class)->resetSecondFactor($admin, $target, 'Lost phone, confirmed by video call');

    expect($target->refresh()->activationRequired())->toBeTrue()
        ->and(CentralAccountActivation::query()->where('user_id', $target->id)->where('purpose', 'factor_reset')->count())->toBe(1)
        // One message: still the Prompt 06 reset notice, now with the activation link.
        ->and($this->messages->for('mfa_reset_notice'))->toHaveCount(1)
        ->and($this->messages->for('mfa_reset_notice')[0]->text)->toContain('/platform/activate/');

    // Without the link the owner cannot set up again; with it (same browser) they can.
    Identities::login($target)->assertHasNoErrors();
    Livewire::test(MfaEnrol::class, ['guard' => 'platform'])->assertSet('needsActivation', true);
    preg_match('/activate\/([A-Za-z0-9]{48})/', $this->messages->for('mfa_reset_notice')[0]->text, $m);
    Livewire::test(Activate::class, ['side' => 'platform', 'token' => $m[1]])->assertSee('Continue')->call('submit')->assertRedirect(route('platform.login'));
    Identities::login($target)->assertHasNoErrors();
    Identities::enrolTotp($target);
    expect($target->refresh()->activationRequired())->toBeFalse();
});

test('D6-5: an account without the flag (every account created before Prompt 12) enrols as before', function () {
    $user = Identities::central('platform', 10);
    expect($user->activationRequired())->toBeFalse();
    Identities::signedIn($user);
    expect($user->mfaFactors()->whereNotNull('confirmed_at')->exists())->toBeTrue();
});

test('onboarding:reinvite sends a new invitation to an administrator who has not activated, and is refused afterwards', function () {
    $this->travel(73)->hours();

    $this->artisan('onboarding:reinvite', ['code' => $this->code])->assertFailed(); // no reason
    $this->artisan('onboarding:reinvite', ['code' => $this->code, '--reason' => 'The first link expired during the holidays'])->assertSuccessful();
    expect($this->messages->for('account_activation_invitation'))->toHaveCount(2)
        ->and(App\Support\Audit\AuditEvent::query()->where('action', 'onboarding.administrator_reinvited')->exists())->toBeTrue();

    preg_match('/activate\/\d{8}\/([A-Za-z0-9]{48})/', $this->messages->for('account_activation_invitation')[1]->text, $m);
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $m[1], 'school' => $this->code])
        ->set('password', $this->password)->set('password_confirmation', $this->password)->call('submit')->assertHasNoErrors();
    Identities::in($this->tenant, fn () => invitedAdmin($this)->saveIdentityAttributes(['activation_required' => false]));

    $this->artisan('onboarding:reinvite', ['code' => $this->code, '--reason' => 'Trying again after activation'])->assertFailed();
});
