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
 * Identity work uses the subscription-only gate, so staff of a Suspended school can still sign in to view and pay the
 * subscription (§13.5); ResolveTenant decides route by route what they may then reach. Archived, Pending Deletion
 * and Deleted schools cannot be signed in to.
 */
final class SchoolScope
{
    public function __construct(private readonly TenantDatabaseResolver $resolver) {}

    /** The school with this code that may be signed in to, or null. Never says why (no enumeration). */
    public function tenantForCode(string $code): ?Tenant
    {
        $code = strtoupper(trim($code));

        if ($code === '' || preg_match('/^[A-Z0-9-]{1,8}$/', $code) !== 1) {
            return null;
        }

        $tenant = Tenant::query()->where('school_code', $code)->first();

        return $tenant !== null && ResolutionPurpose::SubscriptionOnly->allowsTenant($tenant->status) ? $tenant : null;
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
            return $this->resolver->run($tenant, ResolutionPurpose::SubscriptionOnly, $work);
        } catch (TenantAccessDenied|TenantNotResolved) {
            return null;
        }
    }
}
