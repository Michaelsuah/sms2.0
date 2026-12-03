<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;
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

    /** Prompt 12 (P10-F1): a real registry code; the first school of the first district of the first county. */
    public const SCHOOL_CODE = '01001001';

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
        if (! School::query()->where('code', self::SCHOOL_CODE)->exists()) {
            $actor = RegistryActor::console('e2e-seeder');
            $registry = app(RegistryService::class);
            $county = County::query()->where('name', 'E2E County')->first() ?? $registry->registerCounty($actor, 'E2E County')->record;
            $district = District::query()->where('name', 'E2E District')->first() ?? $registry->registerDistrict($actor, $county->id, 'E2E District')->record;
            $code = $registry->registerSchool($actor, $district->id, 'E2E School')->record->code;
            if ($code !== self::SCHOOL_CODE) {
                throw new RuntimeException("The E2E school was given code {$code}; the browser tests expect ".self::SCHOOL_CODE.' (seed an empty registry).');
            }
        }
        $tenant->forceFill(['school_code' => self::SCHOOL_CODE])->save();

        foreach (['desktop-chromium', 'mobile'] as $project) {
            foreach ([0, 1] as $retry) {
                CentralUser::query()->firstOrCreate(['email' => "platform.{$project}.r{$retry}@e2e.test"], [
                    'domain' => 'platform', 'name' => 'E2E Platform '.$project, 'password' => self::PASSWORD, 'status' => 'active',
                ]);
            }
        }

        // Prompt 12: onboarding staff for the onboarding journey. A preparer (manage, contacts, provision) and a different
        // approver (D12-1), one pair per browser project and retry so parallel runs never share a record.
        app(CatalogSync::class)->syncCentral();
        $roles = [
            'e2e_onboarding' => ['E2E onboarding preparer', ['onboarding.manage', 'onboarding.contacts_view', 'tenant.provision']],
            'e2e_onboarding_approver' => ['E2E onboarding approver', ['onboarding.approve']],
            // Prompt 13: lifecycle staff for the lifecycle screens journey.
            'e2e_lifecycle' => ['E2E lifecycle operator', ['tenant.lifecycle', 'tenant.export', 'onboarding.manage']],
        ];
        foreach ($roles as $key => [$name, $permissions]) {
            $role = CentralRole::query()->firstOrCreate(['key' => $key], ['domain' => 'platform', 'name' => $name, 'admin_level' => null]);
            $role->permissions()->sync(CentralPermission::query()->where('domain', 'platform')->whereIn('key', $permissions)->pluck('id')->all());
            foreach (['desktop-chromium', 'mobile'] as $project) {
                foreach ([0, 1] as $retry) {
                    $prefix = match ($key) {
                        'e2e_onboarding' => 'onboarding',
                        'e2e_lifecycle' => 'lifecycle',
                        default => 'approver',
                    };
                    $user = CentralUser::query()->firstOrCreate(['email' => "{$prefix}.{$project}.r{$retry}@e2e.test"], [
                        'domain' => 'platform', 'name' => $name.' '.$project, 'password' => self::PASSWORD, 'status' => 'active',
                    ]);
                    $user->roles()->syncWithoutDetaching([$role->id]);
                }
            }
        }

        $resolver->run($tenant, ResolutionPurpose::Provisioning, function () {
            $role = Role::query()->firstOrCreate(['key' => 'school_administrator'], ['name' => 'School Administrator']);

            foreach (['desktop-chromium', 'mobile'] as $project) {
                foreach ([0, 1] as $retry) {
                    // Prompt 13: a second administrator per run for the offboarding page journey (own MFA enrolment).
                    foreach (['admin', 'offboard'] as $prefix) {
                        $user = SchoolUser::query()->firstOrCreate(['username' => "{$prefix}-{$project}-r{$retry}"], [
                            'user_type' => 'staff', 'name' => 'E2E School Admin', 'password' => self::PASSWORD, 'status' => 'active',
                        ]);
                        $user->roles()->syncWithoutDetaching([$role->id]);
                    }
                }
            }
        });
    }
}
