<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\TenantMigrator;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\DeploymentAuthorization;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * tenants:migrate [--tenant=] [--batch=] — runs database/migrations/tenant on school databases (TEN-04).
 *
 * Schools whose recorded schema version is behind the code are migrated one at a time; --batch limits how many in
 * this run, so a large rollout can be spread out and resumed by running the command again. Refuses to run in
 * production without an AfroLandTech authorization record (--authorization=).
 */
final class MigrateTenantsCommand extends Command
{
    protected $signature = 'tenants:migrate
        {--tenant= : Only this tenant key}
        {--batch= : At most this many schools in this run}
        {--authorization= : Production only: path of the AfroLandTech authorization record}';

    protected $description = 'Run tenant migrations on each school database and record its schema version';

    public function handle(TenantMigrator $migrator): int
    {
        try {
            DeploymentAuthorization::assertAuthorized('tenants:migrate', $this->option('authorization'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $latest = TenantMigrator::latestVersion();
        $batch = $this->option('batch');
        $batch = $batch === null ? null : max(1, (int) $batch);

        $query = Tenant::query()
            ->where('status', '!=', TenantStatus::Deleted->value)
            // Ready schools behind the code, and every school left "migrating" by a run that died part-way, so the
            // next run finishes it (resumable), even if its migrations had already been applied.
            ->whereHas('database', fn ($q) => $q->where(fn ($q) => $q
                ->where('status', TenantDatabaseStatus::Migrating->value)
                ->orWhere(fn ($q) => $q->where('status', TenantDatabaseStatus::Ready->value)
                    ->where(fn ($q) => $q->whereNull('schema_version')->orWhere('schema_version', '!=', $latest)))))
            ->orderBy('id');

        if (($key = $this->option('tenant')) !== null) {
            $query->where('key', $key);
        }

        $tenants = $batch === null ? $query->get() : $query->limit($batch)->get();
        $failures = 0;

        foreach ($tenants as $tenant) {
            try {
                $applied = $migrator->migrate($tenant);
                $this->line("{$tenant->key}: ".count($applied).' migration(s) applied.');
            } catch (Throwable $e) {
                $failures++;
                $this->error("{$tenant->key}: failed (".$e::class.'). Re-run to resume.');
                report($e);
            }
        }

        $this->info($tenants->count()." school(s) processed, {$failures} failed. Target version: {$latest}.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
