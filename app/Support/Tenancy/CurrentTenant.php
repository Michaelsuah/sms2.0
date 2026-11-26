<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * The school the current request or job runs for. Prompt 05 binds the Tenant Database Resolver's implementation.
 * Until then NoResolvedTenant is bound, which always answers "no school", so tenant-only paths fail closed.
 */
interface CurrentTenant
{
    public function key(): ?TenantKey;
}
