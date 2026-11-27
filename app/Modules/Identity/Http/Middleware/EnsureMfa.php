<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\AuthGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * D-61 enforcement (§18.5, §33.6, AUT-02, AC1). Alias "identity.mfa:<guard>". Until the second factor has been
 * passed in this session:
 *
 * - a user who must use MFA (every central identity; any school role flagged requires_mfa) and has no factor yet is
 *   sent to enrolment; one who has a factor is sent to the challenge;
 * - a user who enrolled voluntarily is challenged too;
 * - page requests are redirected there; every other request (form posts, JSON, Livewire actions) gets 403.
 *
 * Applied to every route of every guard except sign-in, MFA enrolment and challenge, password reset and sign-out
 * (checked by tests/Feature/Identity/RouteProtectionTest.php). Teachers and other optional users without a factor
 * pass (they may skip enrolment).
 */
final class EnsureMfa
{
    public function __construct(private readonly MfaRequirement $mfa) {}

    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $guard = AuthGuard::from($guard);
        $user = auth($guard->value)->user();

        if (! $user instanceof Identity || AuthSession::for(RequestSession::of($request))->mfaVerified($guard)) {
            return $next($request);
        }

        if (! $this->mfa->mustChallenge($user)) {
            return $next($request);
        }

        $target = $this->mfa->hasConfirmedFactor($user) ? 'mfa.challenge' : 'mfa.enrol';

        if (Refuse::isPageRequest($request)) {
            return redirect()->route($guard->route($target));
        }

        return Refuse::to($request, route($guard->route($target)), 'Complete two-step login first.', 403);
    }
}
