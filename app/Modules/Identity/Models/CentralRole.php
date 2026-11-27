<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Database\CentralModel;

/**
 * A platform or governance role (minimal form; Prompt 07 adds permissions and seeds the §16.1.1 roles).
 * Every central role requires MFA (D-61: platform staff and governance officers); it cannot be switched off.
 *
 * @property string $key
 * @property string $domain
 * @property bool $requires_mfa
 * @property int|null $admin_level
 */
final class CentralRole extends CentralModel
{
    protected $table = 'central_roles';

    /** @var list<string> */
    protected $fillable = ['key', 'domain', 'name', 'admin_level'];

    protected static function booted(): void
    {
        self::saving(function (self $role) {
            $role->requires_mfa = true;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'admin_level' => 'integer'];
    }
}
