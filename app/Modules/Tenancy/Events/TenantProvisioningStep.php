<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

/** Dispatched before each provisioning step. Monitoring (Prompt 39) and the resumability tests listen to it. */
final readonly class TenantProvisioningStep
{
    public function __construct(public string $tenantKey, public string $step) {}
}
