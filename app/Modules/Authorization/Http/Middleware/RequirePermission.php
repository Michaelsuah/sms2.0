<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Http\Middleware;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Identity\Contracts\Identity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission check (§16, AUZ-02): authz.permission:<guard>,<permission key>. Runs after the identity chain
 * (auth, tenant, session, device, MFA) of the same guard. Policies still check permission, scope and feature state
 * for the record; this is the coarse gate that makes the permission matrix (tests/Authorization) explicit per route.
 *
 * Prompt 08 (P07-F4, §8.7.3): the route is also feature-aware. The feature state of the permission's feature must
 * permit the request: GET/HEAD need "view" (Read-only is enough), every other method needs "write". Refused: 404 when
 * the feature is not usable at all for this school, 403 when it is read-only. Foundation permissions always pass.
 */
final class RequirePermission
{
    public function __construct(private readonly Permissions $permissions, private readonly FeatureGate $features) {}

    public function handle(Request $request, Closure $next, string $guard, string $permission): Response
    {
        $user = auth($guard)->user();

        if (! $user instanceof Identity || ! $this->permissions->has($user, $permission)) {
            abort(403, 'You do not have permission to do this.');
        }

        $definition = PermissionCatalog::find($user->authGuard()->auditDomain(), $permission);
        $action = $request->isMethodSafe() ? 'view' : 'write';

        if ($definition === null || ! $this->features->allows($definition->featureKey, $action)) {
            if ($definition !== null && $action === 'write' && $this->features->allows($definition->featureKey, 'view')) {
                abort(403, 'This part of the system is read-only for your school.');
            }
            abort(404, 'This part of the system is not active for your school.');
        }

        return $next($request);
    }
}
