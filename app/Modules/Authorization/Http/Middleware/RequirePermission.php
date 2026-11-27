<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Http\Middleware;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Contracts\Identity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission check (§16, AUZ-02): authz.permission:<guard>,<permission key>. Runs after the identity chain
 * (auth, tenant, session, device, MFA) of the same guard. Policies still check permission, scope and feature state
 * for the record; this is the coarse gate that makes the permission matrix (tests/Authorization) explicit per route.
 */
final class RequirePermission
{
    public function __construct(private readonly Permissions $permissions) {}

    public function handle(Request $request, Closure $next, string $guard, string $permission): Response
    {
        $user = auth($guard)->user();

        if (! $user instanceof Identity || ! $this->permissions->has($user, $permission)) {
            abort(403, 'You do not have permission to do this.');
        }

        return $next($request);
    }
}
