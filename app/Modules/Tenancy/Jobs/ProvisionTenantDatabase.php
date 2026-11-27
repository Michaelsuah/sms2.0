<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Provisions a school's database on the "default" queue (TEN-04). The payload carries only the internal tenant_id
 * (P04-F6). It is a platform job: the school cannot be resolved until its database is ready, so it does not use
 * WithTenantContext; TenantProvisioner resolves the school itself once the schema exists. Idempotent and resumable,
 * so a retry continues from the step reached.
 */
final class ProvisionTenantDatabase implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $tenantId)
    {
        $this->onQueue('default');
    }

    public function handle(TenantProvisioner $provisioner): void
    {
        $tenant = Tenant::query()->find($this->tenantId) ?? throw new TenantNotResolved;
        $provisioner->provision($tenant);
    }
}
