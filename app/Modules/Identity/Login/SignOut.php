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
 * elsewhere, a blocked device). Ends the session-list row, records a login event, signs the guard out and
 * invalidates the whole session with a new CSRF token.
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
        $user = $this->auth->guard($guard->value)->user();

        if ($user instanceof Identity) {
            $ref = AuthSession::for(RequestSession::of($request))->get($guard, 'session_ref');
            $finish = function () use ($user, $ref, $reason, $guard, $outcome, $request) {
                $tracked = $this->sessions->find($user, is_string($ref) ? $ref : null);

                if ($tracked !== null) {
                    $this->sessions->end($tracked, $reason);
                }

                $this->events->record($guard, $user->identityId(), $outcome, $request, null);
            };

            $tenant = $user->schoolTenantId();

            if ($tenant === null || $this->context->raw()?->tenantId === $tenant) {
                $finish();
            } elseif (($school = $this->schools->tenantById($tenant)) !== null) {
                $this->schools->run($school, $finish);
            }
        }

        $this->auth->guard($guard->value)->logout();
        RequestSession::of($request)->invalidate();
        RequestSession::of($request)->regenerateToken();
    }
}
