<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

/**
 * Tenant status (§9.10.1, §9.10.7, OFF-01, SUB-08). It drives the Tenant Database Resolver (ADR 0008).
 */
enum TenantStatus: string
{
    case Active = 'active';
    case CancellationRequested = 'cancellation_requested';
    case Suspended = 'suspended';
    case Archived = 'archived';
    case PendingDeletion = 'pending_deletion';
    case Deleted = 'deleted';

    /**
     * Normal school access. Cancellation Requested keeps normal access: access is suspended only when Cancelled
     * takes effect, and the status then flips to Suspended (§9.10.1 Table 19).
     */
    public function allowsNormalAccess(): bool
    {
        return $this === self::Active || $this === self::CancellationRequested;
    }

    /**
     * Allowed transitions (§9.10.1 Table 19, §9.10.3 reactivation, §13.5 suspension for non-payment). Prompt 13
     * adds the timed lifecycle (grace, retention, warning, two-person deletion approval, D-20, D-21).
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Active => [self::CancellationRequested, self::Suspended],
            self::CancellationRequested => [self::Active, self::Suspended],
            self::Suspended => [self::Active, self::Archived],
            self::Archived => [self::Active, self::PendingDeletion],
            self::PendingDeletion => [self::Deleted],
            self::Deleted => [],
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
