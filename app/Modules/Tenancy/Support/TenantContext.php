<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Exceptions\SupportAccessExpired;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;

/**
 * The resolved school of the current request, job, command or scheduled run (TEN-03). Bound as CurrentTenant, so
 * audit, files and idempotency (Prompt 04) learn the school from here. Only TenantDatabaseResolver sets it.
 */
final class TenantContext implements CurrentTenant
{
    private ?ActiveTenant $active = null;

    public function key(): ?TenantKey
    {
        return $this->active()?->key;
    }

    /** The active school, or null. A time-limited context that has expired throws instead of answering. */
    public function active(): ?ActiveTenant
    {
        if ($this->active !== null && $this->active->hasExpired()) {
            throw new SupportAccessExpired;
        }

        return $this->active;
    }

    public function tenantId(): ?string
    {
        return $this->active()?->tenantId;
    }

    public function requireTenantId(): string
    {
        return $this->tenantId() ?? throw new MissingTenantContext('This operation needs a resolved school.');
    }

    /** @internal Called only by TenantDatabaseResolver. */
    public function set(?ActiveTenant $active): void
    {
        $this->active = $active;
    }

    /** @internal The raw value, without the expiry check (the resolver needs it to clean up an expired context). */
    public function raw(): ?ActiveTenant
    {
        return $this->active;
    }
}
