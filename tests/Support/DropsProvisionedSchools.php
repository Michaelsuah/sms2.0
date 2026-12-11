<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Events\TenantProvisioningStep;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;

/**
 * Test-only teardown for P17-F6 (Prompt 18 first task, ADR 0003 §13 addendum): every school database a test provisions
 * through the production TenantProvisioner is dropped after that test, with its MySQL user. Without it the suite
 * left several hundred school databases on the test MySQL tmpfs and filled it.
 *
 * Only the names this process provisioned are dropped: the listener records each school when its "database" step
 * starts, so parallel workers never touch each other's schools, and the fixture databases alt_tenant_testing_a / _b
 * (created by docker/mysql/04-test-tenant-dbs.sql) are never in the list. Runs only in the testing environment
 * against the testing central database (TestCase::createApplication refuses anything else). This is not a tenant
 * deletion path: production deletion is the D-21 two-person workflow and nothing in app/ calls this.
 */
trait DropsProvisionedSchools
{
    /** @var array<string, array{database: string, username: string}> */
    private array $provisionedSchools = [];

    /**
     * The provisioning connection as the test started. A test may break it on purpose (Prompt 05 AC1 S-1 sets a wrong
     * password to inject a failure); the teardown restores it, so cleanup never depends on what the test did.
     *
     * @var array<string, mixed>
     */
    private array $provisionerConfig = [];

    protected function setUpDropsProvisionedSchools(): void
    {
        $this->provisionedSchools = [];
        $this->provisionerConfig = (array) config('database.connections.provisioner');

        Event::listen(TenantProvisioningStep::class, function (TenantProvisioningStep $event): void {
            if ($event->step !== 'database' || isset($this->provisionedSchools[$event->tenantKey])) {
                return;
            }
            $tenant = Tenant::query()->where('key', $event->tenantKey)->first();
            if ($tenant !== null) {
                $this->provisionedSchools[$event->tenantKey] = [
                    'database' => TenantProvisioner::databaseName($tenant),
                    'username' => TenantProvisioner::username($tenant),
                ];
            }
        });

        $this->beforeApplicationDestroyed(fn () => $this->dropProvisionedSchools());
    }

    private function dropProvisionedSchools(): void
    {
        if ($this->provisionedSchools === [] || ! app()->environment('testing')) {
            return;
        }

        DB::purge('tenant');
        config(['database.connections.provisioner' => $this->provisionerConfig]);
        DB::purge('provisioner');
        $connection = DB::connection('provisioner');
        $host = (string) config('alt.tenancy.user_host');
        $prefix = (string) config('alt.tenancy.database_prefix');

        foreach ($this->provisionedSchools as $school) {
            if (! str_starts_with($school['database'], $prefix) || str_starts_with($school['database'], $prefix.'testing')
                || preg_match('/^[a-z][a-z0-9_]{1,63}$/', $school['database']) !== 1
                || preg_match('/^[a-z][a-z0-9_]{1,31}$/', $school['username']) !== 1
                || preg_match('/^[A-Za-z0-9.%_-]{1,255}$/', $host) !== 1) {
                throw new LogicException('Refusing to drop an unexpected school database name in the test teardown.');
            }
            $connection->statement('DROP DATABASE IF EXISTS `'.$school['database'].'`');
            $connection->statement("DROP USER IF EXISTS '{$school['username']}'@'{$host}'");
        }

        DB::purge('provisioner');
        $this->provisionedSchools = [];
    }
}
