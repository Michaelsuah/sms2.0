<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Console;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Tenancy\Support\ForEachTenant;
use Illuminate\Console\Command;

/**
 * Brings the central catalog (and, with --tenants, every ready school) to the current catalog version (ADR 0010).
 * Idempotent; never changes a school's existing roles. New schools get the catalog at provisioning.
 */
final class SyncCatalogCommand extends Command
{
    protected $signature = 'authorization:sync {--tenants : Also sync every ready school database}';

    protected $description = 'Write the platform-defined permission catalogs and role templates (Prompt 07)';

    public function handle(CatalogSync $sync): int
    {
        $sync->syncCentral();
        $this->info('Central catalog at version '.PermissionCatalog::VERSION.'.');

        if ($this->option('tenants')) {
            $visited = app(ForEachTenant::class)->run('authorization.sync', fn () => $sync->syncSchool());
            $this->info(count($visited).' school(s) synced.');
        }

        return self::SUCCESS;
    }
}
