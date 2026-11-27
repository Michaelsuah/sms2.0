<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Re-authentication for sensitive actions (§18.5, RequiresRecentAuth): the password and, when the user has one,
 * a second-factor code (from the app, or by SMS where allowed). Wrong attempts count towards the per-account
 * second-factor lock (SecondFactorThrottle).
 */
#[Layout('identity::layouts.auth')]
#[Title('Confirm it is you')]
final class ConfirmIdentity extends GuardComponent
{
    public string $password = '';

    public string $code = '';

    public bool $smsSent = false;

    public function mount(string $guard): void
    {
        $this->guard = AuthGuard::from($guard)->value;
    }

    public function sendSms(SecondFactor $factors): void
    {
        $this->smsSent = $factors->sendSmsCode($this->user());

        if (! $this->smsSent) {
            $this->addError('form', 'A code cannot be sent now. Wait a minute and try again.');
        }
    }

    public function confirm(Hasher $hasher, SecondFactor $factors, MfaRequirement $mfa): void
    {
        $password = $this->password;
        $code = $this->code;
        $this->password = '';
        $this->code = '';
        $user = $this->user();
        $needsCode = $mfa->hasConfirmedFactor($user);

        $ok = $this->throttledCheck(
            fn () => $hasher->check($password, $user->getAuthPassword()) && (! $needsCode || $factors->verify($user, $code)),
            'form',
            'The details you entered are not correct.',
        );

        if (! $ok) {
            return;
        }

        $this->state()->markConfirmed($this->authGuard());
        $this->redirectToIntendedPath();
    }

    public function render(MfaRequirement $mfa, SecondFactor $factors): View
    {
        $user = $this->user();

        return view('identity::livewire.confirm', [
            'needsCode' => $mfa->hasConfirmedFactor($user),
            'smsAvailable' => $factors->smsAvailable($user),
        ]);
    }
}
