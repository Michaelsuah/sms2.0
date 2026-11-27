<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Exceptions\TenantProvisioningFailed;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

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

    /**
     * Below the queue's retry_after (90 s) so a slow run is never handed to a second worker while it still runs, and
     * well below the 900 s provisioning lock. If later prompts make provisioning slower, move it to its own queue with
     * a longer retry_after (Prompt 39).
     */
    public int $timeout = 80;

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

    /**
     * The final failure, including a run killed by the worker timeout (where TenantProvisioner could not record it).
     * The registry keeps the step reached, so a new dispatch resumes; this adds the alert (Prompt 05 task 5).
     */
    public function failed(?Throwable $e): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            Log::critical('tenancy.provisioning_failed', ['tenant_key' => null, 'step' => 'job', 'error' => $e === null ? null : $e::class]);

            return;
        }

        if ($e instanceof TenantProvisioningFailed) {
            return; // Already recorded with its step by TenantProvisioner.
        }

        app(TenantProvisioner::class)->recordFailure($tenant, $tenant->database()->first(), 'job', $e ?? new \RuntimeException('Provisioning job failed.'));
    }
}
