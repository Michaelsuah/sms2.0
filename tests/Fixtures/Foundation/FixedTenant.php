<?php

declare(strict_types=1);

namespace Tests\Fixtures\Foundation;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;

/** Test double for the Prompt 05 resolver: a fixed resolved school (or none). */
final class FixedTenant implements CurrentTenant
{
    public function __construct(private readonly ?TenantKey $key) {}

    public function key(): ?TenantKey
    {
        return $this->key;
    }
}
