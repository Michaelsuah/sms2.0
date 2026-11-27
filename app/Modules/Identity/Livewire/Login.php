<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Devices\DeviceInfo;
use App\Modules\Identity\Login\Authenticator;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Sign-in page of one domain (AUT-01, Q-074): platform and governance by email; schools by school code plus
 * username, email or (for parents, when enabled) phone number. The browser sends its installation ID (§14.6.1).
 */
#[Layout('identity::layouts.auth')]
#[Title('Sign in')]
final class Login extends Component
{
    #[Locked]
    public string $side = 'platform';

    public string $schoolCode = '';

    public string $identifier = '';

    public string $password = '';

    public string $installationId = '';

    public string $deviceMode = 'browser';

    public ?string $appVersion = null;

    public function mount(string $side): void
    {
        $this->side = AuthGuard::from($side)->value;
    }

    public function login(Authenticator $authenticator): void
    {
        $side = AuthGuard::from($this->side);
        // The password never goes back to the browser in the component state, even when validation fails.
        $password = $this->password;
        $this->password = '';
        validator(
            ['schoolCode' => $this->schoolCode, 'identifier' => $this->identifier, 'password' => $password],
            [
                'schoolCode' => $side->isCentral() ? ['nullable'] : ['required', 'string', 'max:16'],
                'identifier' => ['required', 'string', 'max:191'],
                'password' => ['required', 'string', 'max:128'],
            ],
            [],
            ['schoolCode' => 'school code', 'identifier' => $side->isCentral() ? 'email address' : 'username or email'],
        )->validate();

        $result = $authenticator->attempt(
            $side,
            $side->isCentral() ? null : $this->schoolCode,
            $this->identifier,
            $password,
            DeviceInfo::from($this->installationId, $this->deviceMode, $this->appVersion, request()->userAgent()),
            request(),
        );

        if (! $result->ok) {
            if ($result->resetDevice) {
                $this->dispatch('alt-device-reset');
            }
            $this->addError('form', (string) $result->message);

            return;
        }

        $this->redirect((string) $result->redirectTo);
    }

    public function render(): View
    {
        $side = AuthGuard::from($this->side);

        return view('identity::livewire.login', [
            'isSchool' => ! $side->isCentral(),
            'title' => match ($side) {
                AuthGuard::Platform => 'AfroLandTech platform sign in',
                AuthGuard::Governance => 'Education governance sign in',
                default => 'School sign in',
            },
            'forgotUrl' => route($side->isCentral() ? $side->route('password.request') : 'school.password.request'),
        ]);
    }
}
