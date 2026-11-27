<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Jobs\ProvisionTenantDatabase;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

/**
 * tenants:provision {tenant} — provisions a school database (TEN-04). For local and development use: there, an
 * unknown key is registered first. In other environments the school must already be in the registry (Prompt 12
 * creates it from an approved onboarding application, PLT-02).
 */
final class ProvisionTenantCommand extends Command
{
    protected $signature = 'tenants:provision {tenant : The tenant key, e.g. demo4} {--queue : Dispatch to the default queue instead of running now}';

    protected $description = 'Provision a school database, its own MySQL user and its schema (idempotent, resumable)';

    public function handle(RegisterTenant $register, TenantProvisioner $provisioner): int
    {
        $key = (string) $this->argument('tenant');
        $tenant = Tenant::findByKey($key);

        if ($tenant === null) {
            if (! app()->environment(['local', 'testing'])) {
                $this->error("No school with key {$key} is in the registry. Register it through onboarding first.");

                return self::FAILURE;
            }

            $tenant = $register($key);
            $this->line("Registered {$key}.");
        }

        if ($this->option('queue')) {
            ProvisionTenantDatabase::dispatch($tenant->id);
            $this->info("Provisioning of {$key} queued on the default queue.");

            return self::SUCCESS;
        }

        $database = $provisioner->provision($tenant);
        $this->info("{$key}: database {$database->database} is {$database->status->value}, schema {$database->schema_version}.");

        return self::SUCCESS;
    }
}
