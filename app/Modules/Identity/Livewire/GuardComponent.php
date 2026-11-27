<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Auth\AuthenticationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Base of the identity screens that act for a signed-in user of one guard. The guard comes from the route and is
 * locked, so a Livewire update can never point the component at another guard (ADR 0009). Every action re-reads the
 * user from the guard: the route's persistent middleware (auth, tenant, session, device) has run again before it.
 */
abstract class GuardComponent extends Component
{
    #[Locked]
    public string $guard = 'platform';

    protected function authGuard(): AuthGuard
    {
        return AuthGuard::from($this->guard);
    }

    protected function user(): Identity
    {
        $user = auth($this->guard)->user();

        return $user instanceof Identity ? $user : throw new AuthenticationException;
    }

    protected function state(): AuthSession
    {
        return AuthSession::for(session()->driver());
    }
}
