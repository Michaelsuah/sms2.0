<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\RecoveryCodes;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * The second step of sign-in (D-61, AUT-02): a code from the authenticator app, an SMS code where allowed, or one
 * recovery code. After 5 wrong codes (IMPL-REC) the sign-in is ended. There is no "remember this device"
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
        $key = 'mfa-sms:'.$this->guard.':'.$this->user()->identityId();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $this->addError('code', 'A code was sent a moment ago. Wait a minute before asking for another.');

            return;
        }

        RateLimiter::hit($key, 60);
        $this->smsSent = $factors->sendSmsCode($this->user());
    }

    public function verify(SecondFactor $factors, RecoveryCodes $recovery): void
    {
        $this->validate(['code' => ['required', 'string', 'max:16']], [], ['code' => $this->useRecovery ? 'recovery code' : 'code']);
        $guard = $this->authGuard();
        $user = $this->user();
        $events = app(LoginEvents::class);
        $code = $this->code;
        $this->code = '';

        $ok = $this->useRecovery ? $factors->useRecoveryCode($user, $code) : $factors->verify($user, $code);

        if (! $ok) {
            $events->record($guard, $user->identityId(), LoginEvents::MFA_FAILED, request());

            if ($this->state()->countMfaFailure($guard) >= (int) config('alt.auth.mfa.max_attempts')) {
                app(SignOut::class)->run(request(), $guard, 'mfa_attempts', LoginEvents::MFA_FAILED);
                session()->flash('status', 'Too many wrong codes. Please sign in again.');
                $this->redirectRoute($guard->loginRoute());

                return;
            }

            $this->addError('code', 'That code is not correct. Try again.');

            return;
        }

        $this->state()->markMfaVerified($guard);

        if ($this->useRecovery) {
            $events->record($guard, $user->identityId(), LoginEvents::RECOVERY_CODE_USED, request());
            app(AuditLogger::class)->record('identity.mfa.recovery_code_used', $user->auditSubject(), after: ['remaining' => $recovery->remaining($user)], domain: $guard->auditDomain());
            session()->flash('status', 'You used a recovery code. You have '.$recovery->remaining($user).' left. Ask your administrator to reset your two-step login if you lost your phone.');
        } else {
            $events->record($guard, $user->identityId(), LoginEvents::MFA_SUCCEEDED, request());
        }

        $this->redirectIntended(route($guard->homeRoute()));
    }

    public function render(SecondFactor $factors): View
    {
        return view('identity::livewire.mfa-challenge', [
            'smsAvailable' => $factors->smsAvailable($this->user()),
            'logoutUrl' => route($this->authGuard()->route('logout')),
        ]);
    }
}
