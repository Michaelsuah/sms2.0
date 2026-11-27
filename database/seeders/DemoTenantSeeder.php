<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Local development only (TEN-07, §9.5): registers three demo schools and provisions them into alt_tenant_demo1,
 * alt_tenant_demo2 and alt_tenant_demo3, each with its own MySQL user. Safe to run again.
 */
final class DemoTenantSeeder extends Seeder
{
    public const KEYS = ['demo1', 'demo2', 'demo3'];

    public function run(RegisterTenant $register, TenantProvisioner $provisioner): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo schools are seeded in local development only.');
        }

        foreach (self::KEYS as $key) {
            $tenant = Tenant::findByKey($key) ?? $register($key);
            $provisioner->provision($tenant);
        }
    }
}
