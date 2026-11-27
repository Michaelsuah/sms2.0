<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Passwords\PasswordPolicy;
use App\Modules\Identity\Passwords\PasswordResets;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\Keyed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Choosing a new password from a reset link (AUT-01). Single use; one message for unknown, used and expired links. */
#[Layout('identity::layouts.auth')]
#[Title('Choose a new password')]
final class ResetPassword extends Component
{
    #[Locked]
    public string $side = 'platform';

    #[Locked]
    public string $token = '';

    #[Locked]
    public ?string $school = null;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $side, string $token, ?string $school = null): void
    {
        $this->side = AuthGuard::from($side)->value;
        $this->token = $token;
        $this->school = $school;
    }

    public function submit(PasswordResets $resets): void
    {
        $side = AuthGuard::from($this->side);
        $data = ['password' => $this->password, 'password_confirmation' => $this->password_confirmation];
        $this->password = '';
        $this->password_confirmation = '';
        validator($data, ['password' => PasswordPolicy::rules()], [], ['password' => 'new password'])->validate();

        $key = 'password-reset-use:'.Keyed::ip(request()->ip());

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('form', 'Too many attempts. Wait a minute and try again.');

            return;
        }

        RateLimiter::hit($key, 60);

        if (! $resets->reset($side, $this->school, $this->token, $data['password'], request())) {
            $this->addError('form', 'This reset link is not valid or has expired. Ask for a new one.');

            return;
        }

        session()->flash('status', 'Your password has been changed. Sign in with your new password.');
        $this->redirectRoute($side->loginRoute());
    }

    public function render(): View
    {
        return view('identity::livewire.reset-password', ['minLength' => (int) config('alt.auth.password.min_length')]);
    }
}
