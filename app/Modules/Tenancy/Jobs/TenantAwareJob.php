<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Support\ResolutionPurpose;

/** A queued job that runs against one school's database (TEN-05). Use the TenantAware trait to implement it. */
interface TenantAwareJob
{
    public function tenantId(): ?string;

    public function tenantPurpose(): ResolutionPurpose;
}
