<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/** Default binding before Prompt 05: no school is ever resolved. */
final class NoResolvedTenant implements CurrentTenant
{
    public function key(): ?TenantKey
    {
        return null;
    }
}
