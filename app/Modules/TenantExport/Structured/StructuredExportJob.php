<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Structured;

use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Generates one structured export inside its school (TEN-05). The purpose is Offboarding: the export must work while
 * the school is suspended or archived (§9.10.5 offer during grace and at the final warning).
 */
final class StructuredExportJob implements ShouldQueue, TenantAwareJob
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 2;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue('reports');
    }

    public function tenantPurpose(): ResolutionPurpose
    {
        return ResolutionPurpose::Offboarding;
    }

    public function handle(StructuredExports $exports): void
    {
        $exports->generate($this->exportId);
    }

    /** The row never stays queued or running after the job failed for good (code review C13-5). */
    public function failed(?\Throwable $e): void
    {
        StructuredExports::markFailed($this->exportId);
    }
}
