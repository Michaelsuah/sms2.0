<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditSubject;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A signed-in identity of any domain (ADR 0009): a central user (platform, governance) or a school user (staff,
 * student, parent). Services work through this contract so central and school identities follow the same rules.
 */
interface Identity extends Authenticatable
{
    public function authGuard(): AuthGuard;

    public function identityId(): string;

    public function displayName(): string;

    /** Opaque reference for the central device registry (§14.6.1); never the user ID or name. */
    public function opaqueRef(): string;

    public function isSuspended(): bool;

    /** D6-5 (Prompt 12): the account's two-step set-up needs a session opened by its activation link. */
    public function activationRequired(): bool;

    public function smsFallbackAllowed(): bool;

    public function phoneNumber(): ?string;

    public function emailAddress(): ?string;

    /** The school's tenant_id for school identities, null for central ones. */
    public function schoolTenantId(): ?string;

    /** What audit events about this account name as their subject. */
    public function auditSubject(): AuditSubject;

    /**
     * Sets and saves attributes of the account (status, password, password_changed_at).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function saveIdentityAttributes(array $attributes): void;

    public function mfaFactors(): HasMany;

    public function recoveryCodes(): HasMany;

    public function userSessions(): HasMany;

    public function passwordResets(): HasMany;

    public function roles(): BelongsToMany;
}
