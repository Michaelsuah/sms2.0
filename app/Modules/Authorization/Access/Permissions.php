<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\GovernanceIdentityLink;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;

/**
 * "Does this identity hold this permission?" (§16, §16.2, §16.3, AUZ-01, AUZ-02, ADR 0010). The one place that answers it.
 *
 * - The key is looked up ONLY in the catalog of the identity's own domain: a governance officer is asked about the
 *   governance catalog, so a platform permission can never be held by a governance identity (D-03, §8.6.5), even if
 *   a row were mis-assigned. Central roles count only when their own domain equals the identity's domain.
 * - No wildcard, no inheritance, no "administrator holds everything": a permission is held only when a role of the
 *   identity holds exactly that key (segregated permissions are never implied, §16.2).
 * - Unknown or retired keys, suspended accounts and school identities outside their resolved school → false.
 * - Answers are memoised per request/job (scoped binding) and dropped whenever a grant changes (RoleManager).
 */
final class Permissions
{
    /**
     * Students and parents use only their portals (§16.1, §16.2): whatever roles they are given, they hold at most
     * these permissions (code review S2). Modules that open more portal functions add their keys here.
     */
    public const USER_TYPE_PERMISSIONS = [
        'student' => ['portal.own_records', 'subscription.initiate', 'learning.participate', 'live.join'],
        'parent' => ['portal.linked_students', 'subscription.initiate'],
    ];

    /** Governance permissions of the Principal's school-reporting function (§16.3, §8.6.3). */
    public const SCHOOL_REPORTING_PERMISSIONS = ['reports.prepare', 'reports.submit', 'reports.respond'];

    /** @var array<string, array<string, true>> */
    private array $memo = [];

    public function __construct(private readonly TenantContext $context) {}

    public function has(Identity $user, string $key): bool
    {
        $domain = $user->authGuard()->auditDomain();

        if ($user->isSuspended() || PermissionCatalog::find($domain, $key) === null) {
            return false;
        }

        return isset($this->keysOf($user)[$key]);
    }

    /** @param list<string> $keys */
    public function hasAny(Identity $user, array $keys): bool
    {
        foreach ($keys as $key) {
            if ($this->has($user, $key)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> every current catalog key the identity holds, sorted */
    public function keys(Identity $user): array
    {
        if ($user->isSuspended()) {
            return [];
        }

        $keys = array_keys($this->keysOf($user));
        sort($keys);

        return $keys;
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    /** @return array<string, true> */
    private function keysOf(Identity $user): array
    {
        $central = $user->authGuard()->isCentral();

        // A school identity is answered only inside its own resolved school (TEN-03); anything else holds nothing.
        if (! $central && ($user->schoolTenantId() === null || $user->schoolTenantId() !== $this->context->tenantId())) {
            return [];
        }

        $memoKey = $user::class.':'.$user->identityId().':'.($user->schoolTenantId() ?? 'central');

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        $domain = $user->authGuard()->auditDomain();
        $roles = $user->roles();

        if ($central) {
            $roles->where('central_roles.domain', $domain->value);
        }

        $keys = [];

        foreach ($roles->with(['permissions' => function ($q) use ($central, $domain) {
            $q->whereNull('retired_at');

            if ($central) {
                $q->where('central_permissions.domain', $domain->value);
            }
        }])->get() as $role) {
            foreach ($role->getRelation('permissions') as $permission) {
                $keys[(string) $permission->getAttribute('key')] = true;
            }
        }

        // Only keys of the current catalog count (a stale row of an older catalog never grants anything).
        $catalog = array_flip(array_map(fn ($d) => $d->key, PermissionCatalog::forDomain($domain)));
        $type = $user->authGuard()->userType();

        // §16.3: school reporting is the Principal's function, held only while the link to their school account is
        // verified. Whatever role carries these permissions, they count only with a currently verified link
        // (architecture review R-1, security review S7-2); a revoked link withdraws them at once.
        if ($domain === AuditDomain::Governance && ! self::hasVerifiedSchoolLink($user)) {
            $catalog = array_diff_key($catalog, array_flip(self::SCHOOL_REPORTING_PERMISSIONS));
        }

        if (isset(self::USER_TYPE_PERMISSIONS[$type])) {
            $catalog = array_intersect_key($catalog, array_flip(self::USER_TYPE_PERMISSIONS[$type]));
        }

        return $this->memo[$memoKey] = array_intersect_key($keys, $catalog);
    }

    public static function hasVerifiedSchoolLink(Identity $user): bool
    {
        return GovernanceIdentityLink::query()->where('central_user_id', $user->identityId())
            ->where('status', GovernanceIdentityLink::VERIFIED)->exists();
    }

    /** The authorization domain an identity belongs to (§16.3). */
    public static function domainOf(Identity $user): AuditDomain
    {
        return $user instanceof CentralUser ? AuditDomain::from($user->domain) : AuditDomain::School;
    }
}
