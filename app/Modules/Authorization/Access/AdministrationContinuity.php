<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use App\Modules\Authorization\Models\Permission;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A school never locks itself out of administration (Q-147 option (a), proposed; Prompt 15 security review S15-3,
 * follow-up P15-F10; §16.2, §16.3). Removing a role, revoking a permission from a role or suspending an account is
 * refused when afterwards no account of the school would still hold roles.manage, or users.manage.
 *
 * "Still holds" means an active (not suspended) staff account that has finished its activation (D6-5): an invitation
 * nobody accepted cannot administer the school. The check and the change run under a lock on the two permission rows
 * (guarded()), so two administrators removing each other at the same moment cannot both succeed.
 *
 * School domain only. Platform and governance administration are AfroLandTech's own staff and are out of scope here.
 */
final class AdministrationContinuity
{
    /** The permissions a school must always have at least one holder of. */
    public const KEYS = ['roles.manage', 'users.manage'];

    /**
     * Runs $change inside a transaction that first locks the guarded permission rows, so the checks it makes and the
     * change itself are serialised against every other change of the same kind.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function guarded(Closure $change): mixed
    {
        return DB::connection('tenant')->transaction(function () use ($change) {
            Permission::query()->whereIn('key', self::KEYS)->orderBy('id')->lockForUpdate()->get();

            return $change();
        });
    }

    /** Refuses when removing $roleId from user $userId would leave a guarded permission without a holder. */
    public function requireAfterRoleRemoval(string $userId, string $roleId): void
    {
        $this->require(fn (Builder $q) => $q->whereNot(fn (Builder $w) => $w->where('ur.user_id', $userId)->where('ur.role_id', $roleId)),
            'This is the last account that can manage the school\'s roles or staff accounts. Give the role to another active administrator first.');
    }

    /** Refuses when revoking $key from role $roleId would leave it without a holder. */
    public function requireAfterPermissionRevoke(string $roleId, string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            return;
        }

        $this->require(fn (Builder $q) => $q->where('ur.role_id', '!=', $roleId),
            'No other active account would still be able to manage the school\'s roles or staff accounts. Give this permission to another role an active administrator holds first.',
            [$key]);
    }

    /** Refuses when suspending user $userId would leave a guarded permission without a holder. */
    public function requireAfterSuspension(string $userId): void
    {
        $this->require(fn (Builder $q) => $q->where('u.id', '!=', $userId),
            'This is the last active account that can manage the school\'s roles or staff accounts. Another administrator must be in place before it is suspended.');
    }

    /** Does the account hold any guarded permission (an administrator, for the suspension alert)? */
    /**
     * Resetting two-step login marks the account "activation required" until it sets up again, and such an account
     * does not count as an administrator. When no activation link can reach the account, the reset must leave another
     * activated holder (security review S17-5); the caller decides that under guarded().
     */
    public function requireAfterSecondFactorReset(string $userId): void
    {
        $this->require(fn (Builder $q) => $q->where('u.id', '!=', $userId),
            'This is the last activated account that can manage the school\'s roles or staff accounts. Ask AfroLandTech support to help this administrator set up two-step login again.');
    }

    public function isAdministrator(string $userId): bool
    {
        return $this->holders(fn (Builder $q) => $q->where('u.id', $userId), self::KEYS) !== [];
    }

    /**
     * @param  Closure(Builder): mixed  $excluding
     * @param  list<string>  $keys
     */
    private function require(Closure $excluding, string $message, array $keys = self::KEYS): void
    {
        $held = $this->holders($excluding, $keys);

        foreach ($keys as $key) {
            if (! in_array($key, $held, true)) {
                throw new LastAdministrator($message);
            }
        }
    }

    /**
     * The guarded keys that at least one qualifying account still holds, after the exclusion.
     *
     * @param  Closure(Builder): mixed  $excluding
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function holders(Closure $excluding, array $keys): array
    {
        $query = DB::connection('tenant')->table('users as u')
            ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('u.user_type', 'staff')
            ->where('u.status', 'active')
            ->where('u.activation_required', false)
            ->whereNull('p.retired_at')
            ->whereIn('p.key', $keys);

        $excluding($query);

        return array_values(array_map('strval', $query->distinct()->pluck('p.key')->all()));
    }
}
