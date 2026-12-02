<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Provisioning;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs a school provisioning run on the "default" queue (Prompt 12 task 4, D5-2). A platform job: the school does
 * not exist yet, so it carries only the run id (P04-F6) and ProvisionSchool resolves the new school itself. A failure
 * is recorded on the run by ProvisionSchool and resumed by a person, so the job is not retried automatically.
 */
final class ProvisionSchoolJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** Below the queue's retry_after (90 s) and the 900 s run lock (see ProvisionTenantDatabase). */
    public int $timeout = 85;

    public function __construct(public readonly string $runId)
    {
        $this->onQueue('default');
    }

    public function handle(ProvisionSchool $provisioning): void
    {
        $provisioning->run($this->runId);
    }

    /** The worker killed the job (timeout, restart): record it on the run so a person can resume (code review C12-1). */
    public function failed(?\Throwable $e): void
    {
        app(ProvisionSchool::class)->recordKilled($this->runId, $e);
    }
}
