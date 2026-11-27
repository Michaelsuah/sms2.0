<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\RecoveryCodes;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * The second step of sign-in (D-61, AUT-02): a code from the authenticator app, an SMS code where allowed, or one
 * recovery code. Wrong codes count per account, across sign-ins (SecondFactorThrottle); at the limit the account's
 * second factor is locked for a while and the user is signed out. There is no "remember this device"
 * (ADR 0009 A6): the second factor is asked at every sign-in.
 */
#[Layout('identity::layouts.auth')]
#[Title('Two-step login')]
final class MfaChallenge extends GuardComponent
{
    public string $code = '';

    public bool $useRecovery = false;

    public bool $smsSent = false;

    public function mount(string $guard, MfaRequirement $mfa): void
    {
        $this->guard = AuthGuard::from($guard)->value;

        if ($this->state()->mfaVerified($this->authGuard())) {
            $this->redirectRoute($this->authGuard()->homeRoute());
        } elseif (! $mfa->hasConfirmedFactor($this->user())) {
            $this->redirectRoute($this->authGuard()->route('mfa.enrol'));
        }
    }

    public function sendSms(SecondFactor $factors): void
    {
        $this->smsSent = $factors->sendSmsCode($this->user());

        if (! $this->smsSent) {
            $this->addError('code', 'A code cannot be sent now. Wait a minute and try again.');
        }
    }

    public function verify(SecondFactor $factors, RecoveryCodes $recovery): void
    {
        $this->validate(['code' => ['required', 'string', 'max:16']], [], ['code' => $this->useRecovery ? 'recovery code' : 'code']);
        $guard = $this->authGuard();
        $user = $this->user();
        $code = $this->code;
        $this->code = '';

        $ok = $this->throttledCheck(
            fn () => $this->useRecovery ? $factors->useRecoveryCode($user, $code) : $factors->verify($user, $code),
            'code',
            'That code is not correct. Try again.',
        );

        if (! $ok) {
            return;
        }

        $this->completeSecondFactor();

        if ($this->useRecovery) {
            app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::RECOVERY_CODE_USED, request());
            app(AuditLogger::class)->record('identity.mfa.recovery_code_used', $user->auditSubject(), after: ['remaining' => $recovery->remaining($user)], domain: $guard->auditDomain());
            session()->flash('status', 'You used a recovery code. You have '.$recovery->remaining($user).' left. Ask your administrator to reset your two-step login if you lost your phone.');
        } else {
            app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::MFA_SUCCEEDED, request());
        }

        $this->redirectToIntendedPath();
    }

    public function render(SecondFactor $factors): View
    {
        return view('identity::livewire.mfa-challenge', [
            'smsAvailable' => $factors->smsAvailable($this->user()),
            'logoutUrl' => route($this->authGuard()->route('logout')),
        ]);
    }
}
