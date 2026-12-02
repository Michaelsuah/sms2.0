<?php

declare(strict_types=1);

namespace App\Modules\Monitoring;

use App\Modules\Monitoring\Console\WriteMetricsCommand;
use App\Support\Modules\ModuleServiceProvider;

/** Application metrics for the monitoring stack (Prompt 11; INF-02, §19.2.4; ADR 0015). No HTTP endpoint. */
final class MonitoringServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'monitoring';
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([WriteMetricsCommand::class]);
        }
    }
}
