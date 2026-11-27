<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\Concerns\IdentityRecord;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Database\TenantModel;
use App\Support\Tenancy\HasTenantMembership;
use Database\Factories\SchoolUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school identity: staff, student or parent (ADR 0009, §16.3 domain 3). Stored only in the school's own database.
 * The school it belongs to is the school that was resolved when the row was loaded or created (P05-F1), so
 * ResolveTenant always reads the school from the identity, never from request input (TEN-03).
 *
 * @property string $id
 * @property string $user_type
 * @property string $name
 * @property string|null $username
 * @property string $status
 */
final class SchoolUser extends TenantModel implements HasTenantMembership, Identity
{
    /** @use HasFactory<SchoolUserFactory> */
    use HasFactory;

    use IdentityRecord;

    protected $table = 'users';

    /** @var list<string> */
    protected $fillable = ['user_type', 'name', 'username', 'email', 'phone', 'password', 'status', 'sms_fallback_allowed', 'password_changed_at'];

    private ?string $boundTenantId = null;

    protected static function newFactory(): SchoolUserFactory
    {
        return SchoolUserFactory::new();
    }

    protected static function booted(): void
    {
        $bind = function (self $user): void {
            $user->boundTenantId = app(TenantContext::class)->tenantId();
        };
        self::retrieved($bind);
        self::creating($bind);
    }

    public function tenantId(): ?string
    {
        return $this->boundTenantId;
    }

    public function schoolTenantId(): ?string
    {
        return $this->boundTenantId;
    }

    public function authGuard(): AuthGuard
    {
        return AuthGuard::forUserType($this->user_type);
    }

    public function mfaFactors(): HasMany
    {
        return $this->hasMany(MfaFactor::class, 'user_id');
    }

    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(RecoveryCode::class, 'user_id');
    }

    public function userSessions(): HasMany
    {
        return $this->hasMany(UserSession::class, 'user_id');
    }

    public function passwordResets(): HasMany
    {
        return $this->hasMany(PasswordReset::class, 'user_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')->withTimestamps();
    }
}
