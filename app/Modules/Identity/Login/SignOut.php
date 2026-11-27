<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/**
 * Ends a signed-in session for any reason (sign-out, idle or absolute timeout, suspension, a session ended from
 * elsewhere, a blocked device). The whole browser session is invalidated, so the session-list row of EVERY guard
 * signed in on it is ended too (code review C-8), each with a login event; then a new CSRF token is issued.
 */
final class SignOut
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly SessionTracker $sessions,
        private readonly LoginEvents $events,
        private readonly SchoolScope $schools,
        private readonly TenantContext $context,
    ) {}

    public function run(Request $request, AuthGuard $guard, string $reason, string $outcome = LoginEvents::LOGGED_OUT): void
    {
        $session = RequestSession::of($request);
        $state = AuthSession::for($session);

        foreach (AuthGuard::cases() as $each) {
            if ($each !== $guard && ! $state->exists($each)) {
                continue;
            }

            $user = $this->auth->guard($each->value)->user();

            if ($user instanceof Identity) {
                $ref = $state->get($each, 'session_ref');
                $primary = $each === $guard;
                $this->finish($user, $each, is_string($ref) ? $ref : null, $primary ? $reason : 'signed_out_with_session', $primary ? $outcome : LoginEvents::LOGGED_OUT, $request);
            }

            $this->auth->guard($each->value)->logout();
        }

        $session->invalidate();
        $session->regenerateToken();
    }

    private function finish(Identity $user, AuthGuard $guard, ?string $ref, string $reason, string $outcome, Request $request): void
    {
        $work = function () use ($user, $guard, $ref, $reason, $outcome, $request) {
            $tracked = $this->sessions->find($user, $ref);

            if ($tracked !== null) {
                $this->sessions->end($tracked, $reason);
            }

            $this->events->record($guard, $user->identityId(), $outcome, $request, null);
        };

        $tenant = $user->schoolTenantId();

        if ($tenant === null || $this->context->raw()?->tenantId === $tenant) {
            $work();
        } elseif (($school = $this->schools->tenantById($tenant)) !== null) {
            $this->schools->run($school, $work);
        }
    }
}
