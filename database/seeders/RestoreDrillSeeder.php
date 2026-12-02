<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Restore-drill fixtures (Prompt 11, tests/backup/drill.sh). Test and local stacks only.
 *
 * DRILL_STEP=setup provisions three schools (drill-a, drill-b, drill-c) and a staff account in drill-a whose password
 * is a published test value. Every later step adds one marker account to drill-a, so the drill can prove exactly which
 * writes a restore contains: "after-backup" (after the nightly dump, recoverable only from binary logs), "after-target"
 * (after the chosen point in time, must NOT be in a point-in-time restore) and "unshipped" (after the last binlog
 * shipment, the data-loss window). The marker accounts are suspended and can never sign in.
 */
final class RestoreDrillSeeder extends Seeder
{
    public const PASSWORD = 'restore drill only passphrase';

    public const SMOKE_USER = 'drill.staff';

    public const SCHOOLS = ['drill-a', 'drill-b', 'drill-c'];

    /**
     * A school's own text that looks like a MySQL definer clause, with backquotes spanning what would be two rows of a
     * dump. A restore must reproduce it byte for byte (security review S11-1 regression).
     */
    public const TRICKY_NAME = 'Remark `x`@`y` DEFINER=`a`@`b` and `c`';

    public function run(RegisterTenant $register, TenantProvisioner $provisioner, TenantDatabaseResolver $resolver): void
    {
        if (! app()->environment(['testing', 'local'])) {
            throw new RuntimeException('Restore-drill fixtures are seeded only in the test or local stack.');
        }

        $step = (string) (getenv('DRILL_STEP') ?: 'setup');

        if ($step === 'setup') {
            foreach (self::SCHOOLS as $key) {
                $tenant = Tenant::findByKey($key) ?? $register($key);
                $provisioner->provision($tenant);
                $resolver->run($tenant, ResolutionPurpose::Provisioning, function () use ($key) {
                    SchoolUser::query()->firstOrCreate(['username' => self::SMOKE_USER], [
                        'user_type' => 'staff', 'name' => 'Restore Drill Staff '.$key, 'password' => self::PASSWORD, 'status' => 'active',
                    ]);
                    SchoolUser::query()->firstOrCreate(['username' => 'drill.tricky'], [
                        'user_type' => 'staff', 'name' => self::TRICKY_NAME, 'password' => bin2hex(random_bytes(16)), 'status' => 'suspended',
                    ]);
                    SchoolUser::query()->firstOrCreate(['username' => 'drill.tricky2'], [
                        'user_type' => 'staff', 'name' => 'second `row` closes it', 'password' => bin2hex(random_bytes(16)), 'status' => 'suspended',
                    ]);
                });
            }

            return;
        }

        if (! in_array($step, ['after-backup', 'after-target', 'unshipped'], true)) {
            throw new RuntimeException('DRILL_STEP is setup, after-backup, after-target or unshipped.');
        }

        $tenant = Tenant::findByKey('drill-a') ?? throw new RuntimeException('Run DRILL_STEP=setup first.');
        $resolver->run($tenant, ResolutionPurpose::Provisioning, fn () => SchoolUser::query()->create([
            'username' => 'drill.'.$step, 'user_type' => 'staff', 'name' => 'Restore drill marker '.$step,
            'password' => bin2hex(random_bytes(16)), 'status' => 'suspended',
        ]));
    }
}
