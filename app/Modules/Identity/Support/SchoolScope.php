<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Closure;

/**
 * Opens one school's database for identity work (sign-in, password reset, loading the signed-in user), always
 * through the Tenant Database Resolver (TEN-03). The school comes from the school code typed on the sign-in page
 * (Q-074) or from the session binding set at sign-in, never from any other request input.
 *
 * Staff (school guard) use the offboarding gate (Prompt 13): staff of a Suspended school can still sign in to view and
 * pay the subscription (§13.5), and staff of a Suspended or Archived school to reach the restricted offboarding page
 * (notices, structured export offered during grace and at the final warning, §9.10.5). [IMPL-REC, architecture review
 * A-3] Students and parents keep the subscription-only gate: they can never sign in to an Archived school (§9.10.1
 * "login access suspended"). ResolveTenant decides route by route what may then be reached. Pending Deletion and
 * Deleted schools cannot be signed in to.
 */
final class SchoolScope
{
    public function __construct(private readonly TenantDatabaseResolver $resolver) {}

    /** The school with this code that may be signed in to, or null. Never says why (no enumeration). */
    public function tenantForCode(string $code, AuthGuard $guard = AuthGuard::School): ?Tenant
    {
        $code = strtoupper(trim($code));

        if ($code === '' || preg_match('/^[A-Z0-9-]{1,8}$/', $code) !== 1) {
            return null;
        }

        $tenant = Tenant::query()->where('school_code', $code)->first();

        return $tenant !== null && self::signInPurpose($guard)->allowsTenant($tenant->status) ? $tenant : null;
    }

    /** Staff reach the offboarding page of a cancelled school; students and parents only what Prompt 06 allowed. */
    public static function signInPurpose(AuthGuard $guard): ResolutionPurpose
    {
        return $guard === AuthGuard::School ? ResolutionPurpose::Offboarding : ResolutionPurpose::SubscriptionOnly;
    }

    public function tenantById(?string $tenantId): ?Tenant
    {
        return $tenantId === null ? null : Tenant::query()->find($tenantId);
    }

    /**
     * Runs $work inside the school, or returns null when the school cannot be opened (status, database state).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T|null
     */
    public function run(Tenant $tenant, Closure $work): mixed
    {
        try {
            return $this->resolver->run($tenant, ResolutionPurpose::Offboarding, $work);
        } catch (TenantAccessDenied|TenantNotResolved) {
            return null;
        }
    }
}
