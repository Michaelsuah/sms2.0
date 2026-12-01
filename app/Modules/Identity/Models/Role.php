<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Authorization\Models\Permission;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A school role: a baseline template (§16.1) or a custom role, which starts with no permissions (§16.2). Grants are
 * changed only through App\Modules\Authorization\Access\RoleManager (authorized, audited; ADR 0010).
 *
 * requires_mfa is the flag mechanism of D-61 (Prompt 06 task 4): any role flagged requires MFA from its holders.
 * The D-61 baseline roles (config('alt.auth.mfa.d61_school_role_keys')) are always flagged; neither the school nor
 * the user can switch it off (§22.1). Prompt 07 also flags every role that holds a privileged permission (Q-073).
 *
 * @property string $key
 * @property bool $requires_mfa
 * @property int|null $admin_level
 */
final class Role extends TenantModel
{
    protected $table = 'roles';

    /** @var list<string> */
    protected $fillable = ['key', 'name', 'description', 'requires_mfa', 'admin_level', 'is_template'];

    protected static function booted(): void
    {
        self::saving(function (self $role) {
            if (self::isD61Key($role->key)) {
                $role->requires_mfa = true;
            }
        });
    }

    public static function isD61Key(string $key): bool
    {
        return in_array($key, (array) config('alt.auth.mfa.d61_school_role_keys'), true);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')->withPivot('granted_by')->withTimestamps();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'admin_level' => 'integer', 'is_template' => 'boolean'];
    }
}
