<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;

/**
 * Makes a queued job tenant-aware (TEN-05, P04-F6, ADR 0008). The serialized payload carries only the internal
 * tenant_id; on handle, WithTenantContext re-resolves the school from the registry and fails closed if it is
 * missing. Jobs carry record IDs, never school records or personal data.
 *
 *   SendReminder::dispatch($id)->... is wrong: construct with ->forCurrentTenant() or ->forTenant($tenant).
 *
 * A job that defines its own middleware() must include new WithTenantContext first.
 */
trait TenantAware
{
    public ?string $tenantId = null;

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function tenantPurpose(): ResolutionPurpose
    {
        return ResolutionPurpose::Job;
    }

    /** Binds the job to the school resolved right now. Throws when none is resolved. */
    public function forCurrentTenant(): static
    {
        $this->tenantId = app(TenantContext::class)->tenantId() ?? throw MissingTenantContext::forJob(static::class);

        return $this;
    }

    public function forTenant(Tenant $tenant): static
    {
        $this->tenantId = $tenant->id;

        return $this;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithTenantContext];
    }
}
