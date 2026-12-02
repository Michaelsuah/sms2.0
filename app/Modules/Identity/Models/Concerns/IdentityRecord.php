<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use App\Support\Audit\AuditSubject;
use Illuminate\Support\Str;

/**
 * Shared behaviour of CentralUser and SchoolUser (ADR 0009). Passwords are hashed by the "hashed" cast; the opaque
 * device-registry reference is generated once and never changes. There is no remember-me token (ADR 0009 A6).
 */
trait IdentityRecord
{
    public static function bootIdentityRecord(): void
    {
        static::creating(function (self $user) {
            if (($user->attributes['opaque_ref'] ?? null) === null) {
                $user->attributes['opaque_ref'] = (string) Str::ulid();
            }
        });
    }

    public function initializeIdentityRecord(): void
    {
        $this->mergeCasts([
            'password' => 'hashed',
            'sms_fallback_allowed' => 'boolean',
            'activation_required' => 'boolean',
            'password_changed_at' => 'immutable_datetime',
        ]);
        $this->makeHidden(['password', 'opaque_ref']);
    }

    public function auditSubject(): AuditSubject
    {
        return AuditSubject::fromModel($this);
    }

    public function activationRequired(): bool
    {
        return $this->getAttribute('activation_required') === true;
    }

    /** @param array<string, mixed> $attributes */
    public function saveIdentityAttributes(array $attributes): void
    {
        $this->forceFill($attributes)->save();
    }

    public function identityId(): string
    {
        return (string) $this->getKey();
    }

    public function displayName(): string
    {
        return (string) $this->getAttribute('name');
    }

    public function opaqueRef(): string
    {
        return (string) $this->getAttribute('opaque_ref');
    }

    public function isSuspended(): bool
    {
        return $this->getAttribute('status') !== 'active';
    }

    public function smsFallbackAllowed(): bool
    {
        return (bool) $this->getAttribute('sms_fallback_allowed');
    }

    public function phoneNumber(): ?string
    {
        $phone = $this->getAttribute('phone');

        return is_string($phone) && $phone !== '' ? $phone : null;
    }

    public function emailAddress(): ?string
    {
        $email = $this->getAttribute('email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    public function getAuthIdentifierName(): string
    {
        return $this->getKeyName();
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->getAttribute('password');
    }

    /** Remember-me is disabled on every guard (ADR 0009 A6). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}
}
