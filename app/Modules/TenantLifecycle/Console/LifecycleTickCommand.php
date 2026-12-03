<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Console;

use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Runs the lifecycle timers once (scheduled hourly, routes/console.php). Never deletes anything.
 *
 * --as-of runs the tick as if the clock showed that time, for the §13 manual walk-through in a disposable local
 * environment ("time travel"). It is refused in every environment except local and testing.
 */
final class LifecycleTickCommand extends Command
{
    protected $signature = 'lifecycle:tick {--as-of= : Local/testing only: run as if it were this UTC time (e.g. "2027-05-04 10:00")}';

    protected $description = 'Apply due cancellations, archive after grace, send final warnings and raise deletion requests (§9.10, D-20)';

    public function handle(LifecycleScheduler $scheduler): int
    {
        $asOf = $this->option('as-of');
        $travelled = false;
        if (is_string($asOf) && $asOf !== '') {
            if (! app()->environment(['local', 'testing'])) {
                $this->error('--as-of is only available in a local or testing environment.');

                return self::FAILURE;
            }
            try {
                $when = CarbonImmutable::parse($asOf, 'UTC');
            } catch (Throwable) {
                $this->error('--as-of must be a date and time, for example "2027-05-04 10:00".');

                return self::FAILURE;
            }
            CarbonImmutable::setTestNow($when);
            Carbon::setTestNow($when);
            $travelled = true;
            $this->warn('Running as of '.$when->toIso8601String().' (local time travel).');
        }

        try {
            foreach ($scheduler->tick() as $step => $count) {
                $this->line(sprintf('%-22s %d', $step, $count));
            }
        } finally {
            if ($travelled) {
                CarbonImmutable::setTestNow();
                Carbon::setTestNow();
            }
        }

        return self::SUCCESS;
    }
}
