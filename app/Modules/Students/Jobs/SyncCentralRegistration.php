<?php

declare(strict_types=1);

namespace App\Modules\Students\Jobs;

use App\Modules\Students\Actions\CentralRegistrationSync;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The queued retry of CentralRegistrationSync (reviews C16-4, C16-9). Runs inside its school (TEN-05) and fails
 * closed without it; reads the student's CURRENT state when it runs, so retries in any order converge. Ids only.
 */
final class SyncCentralRegistration implements ShouldQueue, TenantAwareJob
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly string $studentId) {}

    public function handle(CentralRegistrationSync $sync): void
    {
        $student = Student::query()->find($this->studentId);
        if ($student !== null) {
            $sync->now($student);
        }
    }
}
