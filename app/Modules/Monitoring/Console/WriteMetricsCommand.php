<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Console;

use App\Modules\Monitoring\AppMetrics;
use Illuminate\Console\Command;

/** Writes the application metrics textfile atomically for node-exporter (scheduled every minute; ADR 0015). */
final class WriteMetricsCommand extends Command
{
    protected $signature = 'monitoring:write-metrics';

    protected $description = 'Write the application metrics textfile read by node-exporter';

    public function handle(AppMetrics $metrics): int
    {
        $dir = (string) (config('alt.monitoring.textfile_dir') ?: storage_path('app/monitoring'));

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $this->error('The metrics directory cannot be created.');

            return self::FAILURE;
        }

        $tmp = $dir.'/.alt_app.prom.'.getmypid();
        file_put_contents($tmp, $metrics->render());
        rename($tmp, $dir.'/alt_app.prom');

        return self::SUCCESS;
    }
}
