<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\RecoveryCodes;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Mfa\Totp;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Two-step login set-up (D-61, §18.5, AUT-02). Scan the QR code (or type the key) into an authenticator app and
 * enter a code; where an administrator allowed it, receive codes by SMS instead. Then the recovery codes are shown
 * once. Users who must use MFA cannot leave this page for anything else (EnsureMfa); optional users may skip it.
 * The secret is never part of the component state; it is read from the encrypted factor when the page renders.
 * Wrong codes count towards the per-account second-factor lock (SecondFactorThrottle).
 */
#[Layout('identity::layouts.auth')]
#[Title('Set up two-step login')]
final class MfaEnrol extends GuardComponent
{
    public string $code = '';

    /** @var list<string> Shown once, right after enrolment; never stored in clear. */
    public array $recoveryCodes = [];

    public bool $smsSent = false;

    /** D6-5: this account must open its activation link in this browser before setting up two-step login. */
    public bool $needsActivation = false;

    public function mount(string $guard, SecondFactor $factors, MfaRequirement $mfa): void
    {
        $this->guard = AuthGuard::from($guard)->value;
        $user = $this->user();

        if ($mfa->hasConfirmedFactor($user)) {
            $this->redirectRoute($this->authGuard()->route($this->state()->mfaVerified($this->authGuard()) ? 'home' : 'mfa.challenge'));

            return;
        }

        // D6-5 (Prompt 12, P06-F11/F17): an invited or factor-reset privileged account sets up its second factor only
        // in a session that opened its activation link. No secret is created for anyone else.
        if (! app(AccountActivations::class)->allowsEnrolment($user, request())) {
            $this->needsActivation = true;

            return;
        }

        // D6-5 (security review S-10): a set-up belongs to the browser session that started it. Opening the page in
        // another session starts over with a new secret, so a pending secret is never shown to anyone else and
        // cannot be finished from elsewhere.
        if ($factors->pendingTotpSecret($user) === null || $this->state()->get($this->authGuard(), 'enrolling') !== true) {
            $factors->beginTotp($user);
            $this->state()->set($this->authGuard(), 'enrolling', true);
        }
    }

    public function confirm(SecondFactor $factors): void
    {
        $this->enrolWith(fn () => $factors->confirmTotp($this->user(), $this->code), 'totp');
    }

    public function sendSms(SecondFactor $factors): void
    {
        if (! app(AccountActivations::class)->allowsEnrolment($this->user(), request())) {
            $this->needsActivation = true;

            return;
        }

        $this->smsSent = $factors->sendSmsCode($this->user());

        if (! $this->smsSent) {
            $this->addError('code', 'A code cannot be sent now. Wait a minute and try again.');
        }
    }

    public function confirmSms(SecondFactor $factors): void
    {
        $this->enrolWith(fn () => $this->smsSent && $factors->verify($this->user(), $this->code), 'sms');
    }

    /** @param \Closure(): bool $check */
    private function enrolWith(\Closure $check, string $method): void
    {
        if (! app(AccountActivations::class)->allowsEnrolment($this->user(), request())) {
            $this->needsActivation = true;

            return;
        }

        $this->validate(['code' => ['required', 'string', 'max:16']], [], ['code' => 'code']);
        $inThisSession = $this->state()->get($this->authGuard(), 'enrolling') === true;
        $ok = $this->throttledCheck(fn () => $inThisSession && $check(), 'code', 'That code is not correct. Check the time on your phone is right and try the newest code.');
        $this->code = '';

        if (! $ok) {
            return;
        }

        $guard = $this->authGuard();
        $user = $this->user();
        $this->completeSecondFactor();
        $this->recoveryCodes = app(RecoveryCodes::class)->issue($user);
        app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::MFA_SUCCEEDED, request());
        $this->state()->set($guard, 'enrolling', false);
        app(AccountActivations::class)->complete($user, request());
        app(AuditLogger::class)->record('identity.mfa.enrolled', $user->auditSubject(), after: ['method' => $method], domain: $guard->auditDomain());
        app(SecondFactor::class)->notifyEnrolled($user);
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
