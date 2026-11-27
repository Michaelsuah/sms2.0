<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Http\Middleware;

use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditDomain;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domain separation (§16.3, D-03, §8.6.5, §33.6, AUZ-01). Alias authz.domain:<platform|governance|school>; first in
 * every domain route group (including sign-in pages) and persistent for Livewire updates.
 *
 * A browser that holds a signed-in identity of ANOTHER domain gets 403 on every route of this domain, typed URL or
 * not: a governance officer never reaches /platform/* (not even its sign-in page), a platform session never reaches
 * /school/*. Moving between domains is only the Principal's explicit, audited switch, which signs the source identity
 * out (ADR 0009 A-5). The check reads only the session's guard keys, so it never opens a school database.
 * The policies are the second, independent control (Permissions only answers from the identity's own domain).
 */
final class EnsureDomain
{
    public function handle(Request $request, Closure $next, string $domain): Response
    {
        $domain = AuditDomain::from($domain);

        if ($request->hasSession()) {
            foreach (AuthGuard::cases() as $guard) {
                $sessionGuard = auth()->guard($guard->value);
                $signedIn = $sessionGuard instanceof SessionGuard && $request->session()->has($sessionGuard->getName());

                if ($signedIn && $guard->auditDomain() !== $domain) {
                    Log::info('authorization.cross_domain_refused', ['from' => $guard->auditDomain()->value, 'to' => $domain->value, 'route' => $request->route()?->getName()]);

                    abort(403, 'This page belongs to another part of AfroLandTech SMS. Sign out of your current account first.');
                }
            }
        }

        return $next($request);
    }
}
