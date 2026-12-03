<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Models\TenantStatus;

/**
 * Why a school's database is being opened. Each purpose allows a fixed set of tenant and database statuses
 * (§9.10.1 status gate, ADR 0008). Anything not listed is refused: the resolver fails closed.
 */
enum ResolutionPurpose: string
{
    /** A school user's normal request. */
    case Request = 'request';
    /** Viewing and paying the AfroLandTech subscription while Suspended (§13.5, SUB-08; screens in Prompt 26). */
    case SubscriptionOnly = 'subscription_only';
    /**
     * Prompt 13 (§9.10.5, OFF-05): sign-in, the identity pages and the school's restricted offboarding page (lifecycle
     * notices, the structured export offered during grace and at the final warning, the parent notice template) and
     * the structured export job. Also Archived: the final warning falls inside the retention (archive) period.
     */
    case Offboarding = 'offboarding';
    /** Prompt 13 (§9.10.8, OFF-06): the approved permanent deletion of ONE school, only while Pending Deletion. */
    case Deletion = 'deletion';
    /** A tenant-aware queued job (TEN-05). */
    case Job = 'job';
    /** A scheduled task run once per school by ForEachTenant. */
    case Scheduler = 'scheduler';
    /** Creating the school's database and schema (TEN-04). */
    case Provisioning = 'provisioning';
    /** Running tenant schema migrations (TEN-04). */
    case Migration = 'migration';
    /** Audited, time-limited AfroLandTech support access (AUZ-05). */
    case Support = 'support';
    /** One of the four allow-listed cross-tenant services (TEN-11); statuses come from the service. */
    case CrossTenantService = 'cross_tenant_service';

    public function allowsTenant(TenantStatus $status): bool
    {
        return match ($this) {
            self::Request, self::Job, self::Scheduler => $status->allowsNormalAccess(),
            self::SubscriptionOnly, self::Support => $status->allowsNormalAccess() || $status === TenantStatus::Suspended,
            self::Offboarding => $status->allowsNormalAccess() || $status === TenantStatus::Suspended || $status === TenantStatus::Archived,
            self::Deletion => $status === TenantStatus::PendingDeletion,
            // The school database is untouched until deletion (§9.10.1), so its schema is kept current until then.
            self::Provisioning, self::Migration => $status !== TenantStatus::Deleted,
            self::CrossTenantService => false,
        };
    }

    public function allowsDatabase(TenantDatabaseStatus $status): bool
    {
        return match ($this) {
            self::Provisioning => $status === TenantDatabaseStatus::Provisioning || $status === TenantDatabaseStatus::Ready,
            self::Migration => $status === TenantDatabaseStatus::Ready || $status === TenantDatabaseStatus::Migrating,
            default => $status === TenantDatabaseStatus::Ready,
        };
    }
}
