<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Public;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;

/**
 * What still works for a school whose access is suspended (Prompt 13 task 6; §13.5, §9.10.6, D-26, D-27). The modules
 * that own these functions call this one place:
 *
 * - viewing and paying the AfroLandTech subscription (Prompt 26): Active, Cancellation Requested, Suspended, Archived
 *   (§13.5 "can always view and pay its outstanding charges"; the resolver's SubscriptionOnly purpose matches)
 * - public document verification (Prompt 27): always, through the central index, also after deletion (D-26)
 * - verifying an unexpired transfer code (Prompt 28): through grace and retention (D-27)
 * - issuing a new transfer code: only with normal access; never while suspended (D-27)
 */
final class LifecycleCapabilities
{
    public function mayUseSubscription(Tenant $tenant): bool
    {
        return in_array($tenant->status, [TenantStatus::Active, TenantStatus::CancellationRequested, TenantStatus::Suspended, TenantStatus::Archived], true);
    }

    public function mayVerifyDocuments(Tenant $tenant): bool
    {
        return true;
    }

    /** D-26: the verification result says the issuing school is no longer active on the platform. */
    public function issuerNoLongerActive(Tenant $tenant): bool
    {
        return ! $tenant->status->allowsNormalAccess();
    }

    public function mayVerifyTransferCodes(Tenant $tenant): bool
    {
        return in_array($tenant->status, [TenantStatus::Active, TenantStatus::CancellationRequested, TenantStatus::Suspended, TenantStatus::Archived], true);
    }

    public function mayIssueTransferCodes(Tenant $tenant): bool
    {
        return $tenant->status->allowsNormalAccess();
    }

    /** The school's restricted offboarding page (notices, structured export, parent template). */
    public function mayOpenOffboardingPage(Tenant $tenant): bool
    {
        return $this->mayUseSubscription($tenant);
    }
}
