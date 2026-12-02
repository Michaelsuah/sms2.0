<?php

declare(strict_types=1);

namespace App\Modules\Backup;

use App\Modules\Backup\Console\AssertRecentBackupCommand;
use App\Modules\Backup\Console\BackupStatusCommand;
use App\Modules\Backup\Console\RestoreTenantCommand;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Backup, restore and the tenant export pipeline: application side (Prompt 11; BAK-01, BAK-02, EXP-01; §19; ADR 0014).
 * The data plane is the backup agent in infra/backup. Console only: no route, menu or manual export exists until
 * Prompt 13 adds the D-45 approval workflow.
 */
final class BackupServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'backup';
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RestoreTenantCommand::class, BackupStatusCommand::class, AssertRecentBackupCommand::class]);
        }
    }
}
