<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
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

        return $this->memo[$memoKey] = array_intersect_key($keys, $catalog);
    }

    /** The authorization domain an identity belongs to (§16.3). */
    public static function domainOf(Identity $user): AuditDomain
    {
        return $user instanceof CentralUser ? AuditDomain::from($user->domain) : AuditDomain::School;
    }
}
