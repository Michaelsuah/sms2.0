<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A tenant-aware job for the isolation suite: renames one record of its own school. Carries IDs only. */
final class RecordLabelJob implements ShouldQueue, TenantAwareJob
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    /** @var list<string> Database names the job's queries ran on (filled by the test's DB listener). */
    public static array $seen = [];

    public function __construct(public readonly string $recordId, public readonly string $label) {}

    public function handle(): void
    {
        IsoRecord::query()->whereKey($this->recordId)->update(['label' => $this->label]);
    }
}
