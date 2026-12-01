<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Console;

use App\Modules\FeatureManagement\Activation\ActivationService;
use Illuminate\Console\Command;

/** Applies due scheduled activations and deactivations (§8.7.2, D-66). Scheduled every minute (routes/console.php). */
final class ApplySchedulesCommand extends Command
{
    protected $signature = 'features:apply-schedules';

    protected $description = 'Apply due scheduled feature activations and deactivations';

    public function handle(ActivationService $service): int
    {
        $counts = $service->applyDueSchedules();
        $this->info("Activated {$counts['activated']}, blocked {$counts['blocked']}, deactivations queued {$counts['deactivations_queued']}.");

        return self::SUCCESS;
    }
}
