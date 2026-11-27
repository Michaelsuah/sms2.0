<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\TenantMigrator;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

/** tenants:list — registry status and schema versions. Never shows credentials or the internal tenant_id. */
final class ListTenantsCommand extends Command
{
    protected $signature = 'tenants:list';

    protected $description = 'List schools in the tenant registry with status, database state and schema version';

    public function handle(): int
    {
        $latest = TenantMigrator::latestVersion();

        $rows = Tenant::query()->with('database')->orderBy('key')->get()->map(fn (Tenant $t) => [
            $t->key,
            $t->status->value,
            $t->database === null ? '-' : $t->database->database,
            $t->database === null ? 'not provisioned' : $t->database->status->value,
            $t->database === null ? '-' : $t->database->host.':'.$t->database->port,
            $t->database === null ? '-' : ($t->database->schema_version ?? '-'),
            $t->database !== null && $t->database->schema_version === $latest ? 'yes' : 'no',
        ])->all();

        $this->table(['Key', 'Status', 'Database', 'DB status', 'Host', 'Schema version', 'Current'], $rows);

        return self::SUCCESS;
    }
}
