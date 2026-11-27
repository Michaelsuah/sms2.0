<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\Concerns\IdentityRecord;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Database\CentralModel;
use Database\Factories\CentralUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platform staff member or governance officer (ADR 0009, §16.3 domains 1 and 2). Every central identity is a
 * D-61 identity: MFA is always required (§18.5).
 *
 * @property string $id
 * @property string $domain
 * @property string $name
 * @property string $email
 * @property string $status
 */
final class CentralUser extends CentralModel implements Identity
{
    /** @use HasFactory<CentralUserFactory> */
    use HasFactory;

    use IdentityRecord;

    protected $table = 'central_users';

    /** @var list<string> */
    protected $fillable = ['domain', 'name', 'email', 'phone', 'password', 'status', 'sms_fallback_allowed', 'password_changed_at'];

    protected static function newFactory(): CentralUserFactory
    {
        return CentralUserFactory::new();
    }

    public function authGuard(): AuthGuard
    {
        return AuthGuard::from($this->domain);
    }

    public function schoolTenantId(): ?string
    {
        return null;
    }

    public function mfaFactors(): HasMany
    {
        return $this->hasMany(CentralMfaFactor::class, 'user_id');
    }

    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(CentralRecoveryCode::class, 'user_id');
    }

    public function userSessions(): HasMany
    {
        return $this->hasMany(CentralUserSession::class, 'user_id');
    }

    public function passwordResets(): HasMany
    {
        return $this->hasMany(CentralPasswordReset::class, 'user_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(CentralRole::class, 'central_user_roles', 'user_id', 'role_id')->withTimestamps();
    }
}
