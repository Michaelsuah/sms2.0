<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Passwords\PasswordResets;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\Keyed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * "Forgot your password?" (AUT-01). The answer is always the same, whether or not the details match an account
 * (§18.5 enumeration protection). Limited to 5 requests per minute per IP address.
 */
#[Layout('identity::layouts.auth')]
#[Title('Reset your password')]
final class ForgotPassword extends Component
{
    public const SENT = 'If the details match an account, we have sent a link to reset the password. It works for 30 minutes. Check your email or phone messages.';

    #[Locked]
    public string $side = 'platform';

    public string $schoolCode = '';

    public string $identifier = '';

    public bool $sent = false;

    public function mount(string $side): void
    {
        $this->side = AuthGuard::from($side)->value;
    }

    public function submit(PasswordResets $resets): void
    {
        $side = AuthGuard::from($this->side);
        $this->validate([
            'schoolCode' => $side->isCentral() ? ['nullable'] : ['required', 'string', 'max:16'],
            'identifier' => ['required', 'string', 'max:191'],
        ], [], ['schoolCode' => 'school code', 'identifier' => $side->isCentral() ? 'email address' : 'username, email or phone']);

        $key = 'password-reset:'.Keyed::ip(request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('form', 'Too many requests. Wait a minute and try again.');

            return;
        }

        RateLimiter::hit($key, 60);
        $resets->request($side, $side->isCentral() ? null : $this->schoolCode, $this->identifier);
        $this->sent = true;
        $this->identifier = '';
    }

    public function render(): View
    {
        $side = AuthGuard::from($this->side);

        return view('identity::livewire.forgot-password', [
            'isSchool' => ! $side->isCentral(),
            'loginUrl' => route($side->loginRoute()),
        ]);
    }
}
