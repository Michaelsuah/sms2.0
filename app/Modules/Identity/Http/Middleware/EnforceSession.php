<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Identity\Support\AuthGuard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session rules of AUT-03 (§18.3, §18.5). Alias "identity.session:<guard>". On every request of a signed-in user:
 *
 * - a suspended account is signed out (account suspension is separate from device blocking, §14.6.3);
 * - idle timeout: 30 minutes, 15 for MFA-required (privileged) identities (IMPL-REC, Q-072);
 * - absolute timeout: 12 hours, 8 for privileged identities;
 * - a session ended from elsewhere ("sign out other sessions", password reset, MFA reset) is signed out.
 *
 * For school guards it runs after the "tenant" middleware: the session list lives in the school's database.
 */
final class EnforceSession
{
    public function __construct(private readonly SignOut $signOut, private readonly SessionTracker $sessions) {}

    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $guard = AuthGuard::from($guard);
        $user = auth($guard->value)->user();

        if (! $user instanceof Identity) {
            return $next($request);
        }

        $state = AuthSession::for(RequestSession::of($request));
        $now = CarbonImmutable::now('UTC')->getTimestamp();
        $privileged = $state->get($guard, 'privileged') === true;
        $idle = 60 * (int) config($privileged ? 'alt.auth.session.privileged_idle_minutes' : 'alt.auth.session.idle_minutes');
        $absolute = 60 * (int) config($privileged ? 'alt.auth.session.privileged_absolute_minutes' : 'alt.auth.session.absolute_minutes');
        $tracked = $this->sessions->find($user, is_string($ref = $state->get($guard, 'session_ref')) ? $ref : null);

        $reason = match (true) {
            ! $state->exists($guard) || $tracked === null => ['unknown', 'Please sign in.'],
            $user->isSuspended() => ['suspended', 'Your account is suspended. Contact your administrator.'],
            $now - (int) $state->get($guard, 'last_seen_at') > $idle => ['idle', 'You were signed out because you were inactive for a while. Please sign in again.'],
            $now - (int) $state->get($guard, 'started_at') > $absolute || $tracked->getAttribute('expires_at')->getTimestamp() <= $now => ['absolute', 'Your session has ended. Please sign in again.'],
            $tracked->getAttribute('ended_at') !== null => ['ended', 'You were signed out from another session. Please sign in again.'],
            default => null,
        };

        if ($reason !== null) {
            $this->signOut->run($request, $guard, $reason[0], $reason[0] === 'suspended' ? LoginEvents::SUSPENDED : LoginEvents::SESSION_EXPIRED);

            return Refuse::to($request, route($guard->loginRoute()), $reason[1], 401);
        }

        $state->set($guard, 'last_seen_at', $now);

        if ($now - $tracked->getAttribute('last_activity_at')->getTimestamp() >= (int) config('alt.auth.session.touch_interval_seconds')) {
            $this->sessions->touch($tracked);
        }

        return $next($request);
    }
}
