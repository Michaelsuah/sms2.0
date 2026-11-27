<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Tenancy\HasTenantMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the school of a school-domain request (TEN-03, TEN-06, §9.1, §18.1). Alias: "tenant".
 *
 *   tenant               the user must belong to a school with normal access, otherwise 404 / 403
 *   tenant:subscription  also lets a Suspended school in, for viewing and paying the subscription (§13.5, Prompt 26)
 *   tenant:optional      resolves the user's school when there is one, and continues without one otherwise
 *
 * The school comes only from the authenticated user's membership. A school named in the URL, a header, a form field
 * or a cookie is never used to pick a database. Host-based resolution for public school sites comes in Prompt 33.
 * The session is bound to the school it was first used with: a session that arrives for a different school is
 * invalidated and refused.
 */
final class ResolveTenant
{
    public const SESSION_KEY = 'alt.tenant_id';

    public function __construct(private readonly TenantDatabaseResolver $resolver) {}

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $user = $request->user();
        $tenantId = $user instanceof HasTenantMembership ? $user->tenantId() : null;

        if ($tenantId === null) {
            if ($mode === 'optional') {
                return $next($request);
            }

            throw new TenantNotResolved;
        }

        $tenant = Tenant::query()->find($tenantId) ?? throw new TenantNotResolved;

        if ($request->hasSession()) {
            $session = $request->session();
            $bound = $session->get(self::SESSION_KEY);

            if ($bound !== null && $bound !== $tenant->id) {
                $session->invalidate();
                abort(403);
            }

            $session->put(self::SESSION_KEY, $tenant->id);
        }

        $purpose = $mode === 'subscription' ? ResolutionPurpose::SubscriptionOnly : ResolutionPurpose::Request;

        return $this->resolver->run($tenant, $purpose, fn () => $next($request));
    }
}
