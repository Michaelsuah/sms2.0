<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Passwords\PasswordPolicy;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\Keyed;
use App\Modules\Identity\Support\SchoolScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Opens a single-use activation link (D6-5, P06-F6/F11/F17, ADR 0017 §5). An invitation lets the person choose a
 * password; a factor-reset link only confirms it reached the owner. Either way this browser session is then allowed
 * to set up two-step login after sign-in. One message for unknown, used and expired links.
 */
#[Layout('identity::layouts.auth')]
#[Title('Activate your account')]
final class Activate extends Component
{
    #[Locked]
    public string $side = 'platform';

    #[Locked]
    public string $token = '';

    #[Locked]
    public ?string $school = null;

    #[Locked]
    public ?string $purpose = null;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $side, string $token, ?string $school = null): void
    {
        $this->side = AuthGuard::from($side)->value;
        $this->token = $token;
        $this->school = $school;
        $found = $this->inContext(fn () => app(AccountActivations::class)->peek(AuthGuard::from($this->side), $this->token));
        $this->purpose = is_array($found) ? $found['purpose'] : null;
    }

    public function submit(): void
    {
        $key = 'activation-use:'.Keyed::ip(request()->ip());
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('form', 'Too many attempts. Wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);

        $password = null;
        if ($this->purpose === AccountActivations::INVITATION) {
            $data = ['password' => $this->password, 'password_confirmation' => $this->password_confirmation];
            $this->password = '';
            $this->password_confirmation = '';
            validator($data, ['password' => PasswordPolicy::rules()], [], ['password' => 'new password'])->validate();
            $password = $data['password'];
        }

        $side = AuthGuard::from($this->side);
        $ok = (bool) $this->inContext(fn () => app(AccountActivations::class)->consume($side, $this->token, request(), $password));
        if (! $ok) {
            $this->purpose = null;
            $this->addError('form', 'This activation link is not valid or has expired. Ask your administrator to send a new one.');

            return;
        }

        session()->flash('status', $password !== null
            ? 'Your password is set. Sign in now; you will then set up two-step login.'
            : 'Thank you. Sign in with your password; you will then set up two-step login again.');
        $this->redirectRoute($side->loginRoute());
    }

    public function render(): View
    {
        return view('identity::livewire.activate', ['minLength' => (int) config('alt.auth.password.min_length')]);
    }

    /** School links are read inside the school named by its code; an unknown code behaves like an invalid link. */
    private function inContext(\Closure $work): mixed
    {
        if (AuthGuard::from($this->side) !== AuthGuard::School) {
            return $work();
        }

        $schools = app(SchoolScope::class);
        $tenant = $schools->tenantForCode((string) $this->school);

        return $tenant === null ? null : $schools->run($tenant, $work);
    }
}
