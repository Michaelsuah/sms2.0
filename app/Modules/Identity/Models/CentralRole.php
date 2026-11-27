<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Authorization\Models\CentralPermission;
use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A platform or governance role (§16.1.1). Grants are changed only through RoleManager (ADR 0010).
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
    protected $fillable = ['key', 'domain', 'name', 'description', 'admin_level', 'is_template'];

    protected static function booted(): void
    {
        self::saving(function (self $role) {
            $role->requires_mfa = true;
        });
    }

    /** @return BelongsToMany<CentralPermission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(CentralPermission::class, 'central_role_permissions', 'role_id', 'permission_id')->withPivot('granted_by')->withTimestamps();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'admin_level' => 'integer', 'is_template' => 'boolean'];
    }
}
