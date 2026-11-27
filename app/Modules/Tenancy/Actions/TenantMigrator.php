<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;

/**
 * Runs database/migrations/tenant on one school database through the resolver, with that school's own credentials
 * (TEN-04, TEN-01), and records the schema version in the registry. Re-running is safe: applied migrations are
 * skipped, so an interrupted rollout resumes where it stopped.
 */
final class TenantMigrator
{
    public function __construct(private readonly TenantDatabaseResolver $resolver, private readonly Migrator $migrator) {}

    /** The newest tenant migration in the code base: the version every school should reach. */
    public static function latestVersion(): ?string
    {
        $files = glob(base_path((string) config('alt.tenancy.migrations_path')).'/*.php') ?: [];
        sort($files);

        return $files === [] ? null : basename((string) end($files), '.php');
    }

    /**
     * Migrates one school. A per-school lock stops two runs overlapping. A school left in "migrating" by a run that
     * died (crash, kill, deploy) is treated like "ready": the run migrates it and sets it back to ready.
     *
     * @return list<string> Migrations applied in this run.
     */
    public function migrate(Tenant $tenant, ResolutionPurpose $purpose = ResolutionPurpose::Migration): array
    {
        return Cache::lock('tenancy:migrate:'.$tenant->id, 3600)->block(60, fn () => $this->migrateLocked($tenant, $purpose));
    }

    /** @return list<string> */
    private function migrateLocked(Tenant $tenant, ResolutionPurpose $purpose): array
    {
        $database = $tenant->database()->firstOrFail();
        $restore = $purpose === ResolutionPurpose::Migration
            && in_array($database->status, [TenantDatabaseStatus::Ready, TenantDatabaseStatus::Migrating], true);

        if ($restore) {
            $database->forceFill(['status' => TenantDatabaseStatus::Migrating])->save();
        }

        [$applied, $version] = $this->resolver->run($tenant, $purpose, function () {
            return $this->migrator->usingConnection(TenantDatabaseResolver::CONNECTION, function () {
                if (! $this->migrator->repositoryExists()) {
                    $this->migrator->getRepository()->createRepository();
                }

                $applied = $this->migrator->run([base_path((string) config('alt.tenancy.migrations_path'))]);
                $ran = $this->migrator->getRepository()->getRan();
                sort($ran);

                return [array_map(fn (string $path) => basename($path, '.php'), $applied), $ran === [] ? null : end($ran)];
            });
        });

        // Only a successful run returns the school to ready. After a failure the school stays "migrating" (refused
        // to users, never half-migrated in use) until a re-run of tenants:migrate finishes it.
        $database->refresh()->forceFill([
            'schema_version' => $version,
            'migrated_at' => CarbonImmutable::now('UTC'),
            ...($restore ? ['status' => TenantDatabaseStatus::Ready] : []),
        ])->save();

        return $applied;
    }
}
