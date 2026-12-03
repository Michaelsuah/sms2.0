<?php

declare(strict_types=1);

namespace App\Modules\TenantExport;

use App\Modules\TenantExport\Console\ExpireExportsCommand;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Tenant export: manual exports with D-45 approval and D-46 notice, the encrypted single-use download (D13-1), the
 * disabled raw-export-to-school release (D-47, EV-16) and the school's structured export (Prompt 13; EXP-01–EXP-04).
 * Routes are in routes/lifecycle.php.
 */
final class TenantExportServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'tenant-export';
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/tenant-export'), 'tenant-export');

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireExportsCommand::class]);
        }
    }
}
