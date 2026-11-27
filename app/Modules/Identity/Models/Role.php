<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Database\TenantModel;

/**
 * A school role (minimal form; Prompt 07 adds permissions, templates and custom roles).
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
    protected $fillable = ['key', 'name', 'requires_mfa', 'admin_level'];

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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'admin_level' => 'integer'];
    }
}
