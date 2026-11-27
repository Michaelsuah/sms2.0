<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\RecoveryCodes;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Mfa\Totp;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Two-step login set-up (D-61, §18.5, AUT-02). Scan the QR code (or type the key) into an authenticator app and
 * enter a code; where an administrator allowed it, receive codes by SMS instead. Then the recovery codes are shown
 * once. Users who must use MFA cannot leave this page for anything else (EnsureMfa); optional users may skip it.
 * The secret is never part of the component state; it is read from the encrypted factor when the page renders.
 */
#[Layout('identity::layouts.auth')]
#[Title('Set up two-step login')]
final class MfaEnrol extends GuardComponent
{
    public string $code = '';

    /** @var list<string> Shown once, right after enrolment; never stored in clear. */
    public array $recoveryCodes = [];

    public bool $smsSent = false;

    public function mount(string $guard, SecondFactor $factors, MfaRequirement $mfa): void
    {
        $this->guard = AuthGuard::from($guard)->value;
        $user = $this->user();

        if ($mfa->hasConfirmedFactor($user)) {
            $this->redirectRoute($this->authGuard()->route($this->state()->mfaVerified($this->authGuard()) ? 'home' : 'mfa.challenge'));

            return;
        }

        if ($factors->pendingTotpSecret($user) === null) {
            $factors->beginTotp($user);
        }
    }

    public function confirm(SecondFactor $factors): void
    {
        $this->enrolWith(fn () => $factors->confirmTotp($this->user(), $this->code), 'totp');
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

    public function confirmSms(SecondFactor $factors): void
    {
        $this->enrolWith(fn () => $this->smsSent && $factors->verify($this->user(), $this->code), 'sms');
    }

    /** @param \Closure(): bool $check */
    private function enrolWith(\Closure $check, string $method): void
    {
        $this->validate(['code' => ['required', 'string', 'max:16']], [], ['code' => 'code']);
        $guard = $this->authGuard();
        $user = $this->user();

        if (! $check()) {
            $this->code = '';
            app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::MFA_FAILED, request());

            if ($this->state()->countMfaFailure($guard) >= (int) config('alt.auth.mfa.max_attempts')) {
                app(SignOut::class)->run(request(), $guard, 'mfa_attempts', LoginEvents::MFA_FAILED);
                session()->flash('status', 'Too many wrong codes. Please sign in again.');
                $this->redirectRoute($guard->loginRoute());

                return;
            }

            $this->addError('code', 'That code is not correct. Check the time on your phone is right and try the newest code.');

            return;
        }

        $this->code = '';
        $this->state()->markMfaVerified($guard);
        $this->recoveryCodes = app(RecoveryCodes::class)->issue($user);
        app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::MFA_SUCCEEDED, request());
        app(AuditLogger::class)->record('identity.mfa.enrolled', $user->auditSubject(), after: ['method' => $method], domain: $guard->auditDomain());
    }

    public function finish(): void
    {
        $this->recoveryCodes = [];
        $this->redirectRoute($this->authGuard()->homeRoute());
    }

    public function render(SecondFactor $factors, Totp $totp, MfaRequirement $mfa): View
    {
        $user = $this->user();
        $secret = $this->recoveryCodes === [] ? $factors->pendingTotpSecret($user) : null;
        $account = $user->emailAddress() ?? $user->displayName();

        return view('identity::livewire.mfa-enrol', [
            'qr' => $secret === null ? null : $totp->qrSvg($account, $secret),
            'manualKey' => $secret === null ? null : trim(chunk_split($secret, 4, ' ')),
            'required' => $mfa->requiredFor($user),
            'smsAvailable' => $factors->smsAvailable($user),
            'homeUrl' => route($this->authGuard()->homeRoute()),
            'logoutUrl' => route($this->authGuard()->route('logout')),
        ]);
    }
}
