<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\AuthGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-authentication for sensitive actions (§18.5, AUT-03, Q-078: approvals, exports, MFA resets, role grants,
 * signing out other sessions). Alias "identity.recent:<guard>". The user must have given their password (and
 * second factor, when they have one) within the last 10 minutes (IMPL-REC); otherwise they are asked to confirm.
 */
final class RequiresRecentAuth
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $guard = AuthGuard::from($guard);

        if (AuthSession::for(RequestSession::of($request))->recentlyConfirmed($guard)) {
            return $next($request);
        }

        $session = RequestSession::of($request);
        $session->put('url.intended', Refuse::isPageRequest($request) ? $request->fullUrl() : url()->previous());
        $message = 'For your security, confirm it is you before continuing.';

        // A form post from a page is sent to the confirmation page too; only API and Livewire calls get 423.
        if (! $request->expectsJson() && ! $request->hasHeader('X-Livewire')) {
            return redirect()->route($guard->route('confirm'))->with('status', $message);
        }

        return Refuse::to($request, route($guard->route('confirm')), $message, 423);
    }
}
