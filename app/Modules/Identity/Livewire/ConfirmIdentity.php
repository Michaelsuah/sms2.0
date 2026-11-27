<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\SecondFactor;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Re-authentication for sensitive actions (§18.5, RequiresRecentAuth): the password and, when the user has one,
 * a second-factor code. Five wrong attempts end the session.
 */
#[Layout('identity::layouts.auth')]
#[Title('Confirm it is you')]
final class ConfirmIdentity extends GuardComponent
{
    public string $password = '';

    public string $code = '';

    public function mount(string $guard): void
    {
        $this->guard = AuthGuard::from($guard)->value;
    }

    public function confirm(Hasher $hasher, SecondFactor $factors, MfaRequirement $mfa): void
    {
        $password = $this->password;
        $code = $this->code;
        $this->password = '';
        $this->code = '';
        $guard = $this->authGuard();
        $user = $this->user();
        $needsCode = $mfa->hasConfirmedFactor($user);

        $ok = $hasher->check($password, $user->getAuthPassword()) && (! $needsCode || $factors->verify($user, $code));

        if (! $ok) {
            app(LoginEvents::class)->record($guard, $user->identityId(), LoginEvents::FAILED, request());

            if ($this->state()->countMfaFailure($guard) >= (int) config('alt.auth.mfa.max_attempts')) {
                app(SignOut::class)->run(request(), $guard, 'confirm_attempts', LoginEvents::FAILED);
                session()->flash('status', 'Too many unsuccessful attempts. Please sign in again.');
                $this->redirectRoute($guard->loginRoute());

                return;
            }

            $this->addError('form', 'The details you entered are not correct.');

            return;
        }

        $this->state()->set($guard, 'mfa_attempts', 0);
        $this->state()->markConfirmed($guard);
        $this->redirectIntended(route($guard->homeRoute()));
    }

    public function render(MfaRequirement $mfa): View
    {
        return view('identity::livewire.confirm', ['needsCode' => $mfa->hasConfirmedFactor($this->user())]);
    }
}
