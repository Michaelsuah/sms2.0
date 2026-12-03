<?php

declare(strict_types=1);

namespace App\Modules\TenantExport;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;

/**
 * D-47 / EV-16 (§19.1, OFF-05): a raw database export is not a standard deliverable to a school. It may only be
 * released at offboarding, on written request, under the contract terms AfroLandTech management has not yet recorded
 * (EV-16). Until then the release is DISABLED: schools receive the structured export only. Every attempt is refused
 * and audited. When EV-16 closes, the release workflow (written request, two-person approval, encrypted delivery) is
 * built by a later prompt against the recorded terms (follow-up P13-F4); nothing here pretends it exists.
 */
final class RawExportRelease
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function enabled(): bool
    {
        return false;
    }

    public function release(CentralUser $by, Tenant $tenant, string $reason): never
    {
        $this->audit->record('tenant_export.raw_release_refused', $tenant, reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($by));
        $gateClosed = in_array((string) config('alt.tenant_export.raw_to_school_gate'), (array) config('alt.features.closed_external_gates'), true);

        throw new LifecycleRefused($gateClosed
            ? 'The raw export release workflow has not been built yet; schools receive the structured export.'
            : 'Raw database exports to schools are disabled until AfroLandTech records the contract terms (D-47, EV-16). Offer the structured export instead.');
    }
}
