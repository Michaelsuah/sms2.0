<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Browser-test fixtures for Prompt 06 (tests/e2e/auth-mfa.spec.ts), seeded by `make e2e` into the throw-away test
 * stack only. One platform user and one school administrator per Playwright project and retry, so a retried test
 * never meets an account that is already enrolled. The password is a published test value, valid nowhere else.
 */
final class E2eIdentitySeeder extends Seeder
{
    public const PASSWORD = 'e2e only passphrase';

    public const SCHOOL_CODE = 'E2E001';

    public function run(RegisterTenant $register, TenantProvisioner $provisioner, TenantDatabaseResolver $resolver): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Browser-test identities are seeded only in the test stack.');
        }

        // Prompt 09: the feature catalog, so the Dashboard (pilot) and Feature Management widgets are evaluated as in a
        // real installation.
        app(FeatureCatalogSync::class)->sync();

        $tenant = Tenant::findByKey('e2e-school') ?? $register('e2e-school');
        $provisioner->provision($tenant);
        $tenant->forceFill(['school_code' => self::SCHOOL_CODE])->save();

        foreach (['desktop-chromium', 'mobile'] as $project) {
            foreach ([0, 1] as $retry) {
                CentralUser::query()->firstOrCreate(['email' => "platform.{$project}.r{$retry}@e2e.test"], [
                    'domain' => 'platform', 'name' => 'E2E Platform '.$project, 'password' => self::PASSWORD, 'status' => 'active',
                ]);
            }
        }

        $resolver->run($tenant, ResolutionPurpose::Provisioning, function () {
            $role = Role::query()->firstOrCreate(['key' => 'school_administrator'], ['name' => 'School Administrator']);

            foreach (['desktop-chromium', 'mobile'] as $project) {
                foreach ([0, 1] as $retry) {
                    $user = SchoolUser::query()->firstOrCreate(['username' => "admin-{$project}-r{$retry}"], [
                        'user_type' => 'staff', 'name' => 'E2E School Admin', 'password' => self::PASSWORD, 'status' => 'active',
                    ]);
                    $user->roles()->syncWithoutDetaching([$role->id]);
                }
            }
        });
    }
}
