<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use Illuminate\Support\Facades\DB;

/**
 * Who holds a permission or role, for addressing notices (Prompt 18, §12.6 "to authorized identity reviewers", D-31
 * "the school's authorized administrator"). Only active, activated accounts are returned, never suspended ones. Ids
 * only: the Notification Engine reads the contact details itself.
 */
final class PermissionHolders
{
    /**
     * Staff accounts of the RESOLVED school holding any of the permissions or roles.
     *
     * @param  list<string>  $permissions
     * @param  list<string>  $roles  role keys (school_administrator, principal, …)
     * @return list<string> user ids
     */
    public function inSchool(array $permissions = [], array $roles = []): array
    {
        if ($permissions === [] && $roles === []) {
            return [];
        }
        $byPermission = $permissions === [] ? [] : DB::connection('tenant')->table('users as u')
            ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('u.user_type', 'staff')->where('u.status', 'active')->where('u.activation_required', false)
            ->whereNull('p.retired_at')->whereIn('p.key', $permissions)
            ->distinct()->pluck('u.id')->all();
        $byRole = $roles === [] ? [] : DB::connection('tenant')->table('users as u')
            ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('u.user_type', 'staff')->where('u.status', 'active')->where('u.activation_required', false)
            ->whereIn('r.key', $roles)
            ->distinct()->pluck('u.id')->all();

        return array_values(array_unique(array_map('strval', [...$byPermission, ...$byRole])));
    }

    /**
     * Central accounts (platform or governance) holding any of the permissions.
     *
     * @param  list<string>  $permissions
     * @return list<string> central user ids
     */
    public function central(array $permissions, ?string $domain = null): array
    {
        if ($permissions === []) {
            return [];
        }

        return array_values(array_map('strval', DB::connection('central')->table('central_users as u')
            ->join('central_user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('central_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('central_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('u.status', 'active')->where('u.activation_required', false)
            ->when($domain !== null, fn ($q) => $q->where('u.domain', $domain))
            ->whereNull('p.retired_at')->whereIn('p.key', $permissions)
            ->distinct()->pluck('u.id')->all()));
    }
}
