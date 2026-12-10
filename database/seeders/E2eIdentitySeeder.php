<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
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
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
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
            // Prompt 14: School Network Map viewer who can also capture locations.
            'e2e_map' => ['E2E map operator', ['map.view', 'onboarding.manage', 'onboarding.contacts_view']],
        ];
        foreach ($roles as $key => [$name, $permissions]) {
            $role = CentralRole::query()->firstOrCreate(['key' => $key], ['domain' => 'platform', 'name' => $name, 'admin_level' => null]);
            $role->permissions()->sync(CentralPermission::query()->where('domain', 'platform')->whereIn('key', $permissions)->pluck('id')->all());
            foreach (['desktop-chromium', 'mobile'] as $project) {
                foreach ([0, 1] as $retry) {
                    $prefix = match ($key) {
                        'e2e_onboarding' => 'onboarding',
                        'e2e_lifecycle' => 'lifecycle',
                        'e2e_map' => 'map',
                        default => 'approver',
                    };
                    $user = CentralUser::query()->firstOrCreate(['email' => "{$prefix}.{$project}.r{$retry}@e2e.test"], [
                        'domain' => 'platform', 'name' => $name.' '.$project, 'password' => self::PASSWORD, 'status' => 'active',
                    ]);
                    $user->roles()->syncWithoutDetaching([$role->id]);
                }
            }
        }

        // Prompt 15: the e2e school takes part in the pilot of the academic set-up and school configuration features.
        $this->pilot($tenant, ['academic_year', 'school_configuration', 'users_roles']);
        // Prompt 16: and in the pilot of students, guardians, admissions and the central Learner Identity Service.
        $this->pilot($tenant, ['students', 'guardians', 'admissions', 'platform.learner_identity']);

        // Prompt 14: one onboarding record with coordinates, so the map and its list have a point (fictional school).
        $this->locatedOnboardingRecord();

        $resolver->run($tenant, ResolutionPurpose::Provisioning, function () {
            $role = Role::query()->firstOrCreate(['key' => 'school_administrator'], ['name' => 'School Administrator']);

            foreach (['desktop-chromium', 'mobile'] as $project) {
                foreach ([0, 1] as $retry) {
                    // Prompt 13: a second administrator per run for the offboarding page journey (own MFA enrolment).
                    // Prompt 15: a third one for the academic structure builder journey.
                    foreach (['admin', 'offboard', 'academic'] as $prefix) {
                        $user = SchoolUser::query()->firstOrCreate(['username' => "{$prefix}-{$project}-r{$retry}"], [
                            'user_type' => 'staff', 'name' => 'E2E School Admin', 'password' => self::PASSWORD, 'status' => 'active',
                        ]);
                        $user->roles()->syncWithoutDetaching([$role->id]);
                    }
                    // Prompt 16: a registrar per run for the registration journey (the baseline Registrar template).
                    $registrar = Role::query()->where('key', 'registrar')->firstOrFail();
                    SchoolUser::query()->firstOrCreate(['username' => "registrar-{$project}-r{$retry}"], [
                        'user_type' => 'staff', 'name' => 'E2E Registrar', 'password' => self::PASSWORD, 'status' => 'active',
                    ])->roles()->syncWithoutDetaching([$registrar->id]);
                    // Prompt 17: the Phase 1 exit journey: an administrator who builds the school records and a teacher
                    // account the administrator links to a new staff record.
                    SchoolUser::query()->firstOrCreate(['username' => "records-{$project}-r{$retry}"], [
                        'user_type' => 'staff', 'name' => 'E2E Records Admin', 'password' => self::PASSWORD, 'status' => 'active',
                    ])->roles()->syncWithoutDetaching([$role->id]);
                    SchoolUser::query()->firstOrCreate(['username' => "teacher-{$project}-r{$retry}"], [
                        'user_type' => 'staff', 'name' => "E2E Teacher {$project} r{$retry}", 'email' => "teacher.{$project}.r{$retry}@e2e.test",
                        'password' => self::PASSWORD, 'status' => 'active',
                    ])->roles()->syncWithoutDetaching([Role::query()->where('key', 'teacher')->firstOrFail()->id]);
                }
            }

            // Prompt 17: the academic year and level of the Phase 1 exit journey are seeded next by the AcademicCalendar
            // module itself (its Testing/E2eCalendarSeeder, run next by make e2e), because only that
            // module writes its tables (§9.11.6).
        });
    }

    /**
     * Test stack only: grants pilot features to the e2e school directly, as tests/Fixtures/FeatureManagement does. In a
     * real installation a pilot grant is a platform override with its own approval (Prompt 08).
     *
     * @param  list<string>  $keys
     */
    private function pilot(Tenant $tenant, array $keys): void
    {
        $catalog = app(CatalogRepository::class);
        $all = [];
        $stack = $keys;
        while ($stack !== []) {
            $key = array_pop($stack);
            $feature = $catalog->find($key);
            if (isset($all[$key]) || $feature === null) {
                continue;
            }
            $all[$key] = true;
            $stack = [...$stack, ...$catalog->requires($key), ...($feature->parent_key !== null ? [$feature->parent_key] : [])];
        }
        foreach (array_keys($all) as $key) {
            if ($catalog->find($key)?->activation_class !== ActivationClass::Central) {
                continue;
            }
            TenantFeatureOverride::query()->firstOrCreate(['tenant_id' => $tenant->id, 'feature_key' => $key, 'effect' => OverrideEffect::Grant], [
                'reason' => 'E2E pilot school', 'starts_at' => CarbonImmutable::now()->subMinute(), 'approved_by' => (string) Str::ulid(),
            ]);
            TenantFeatureState::query()->updateOrCreate(['tenant_id' => $tenant->id, 'feature_key' => $key], ['state' => FeatureState::Active, 'version' => 1]);
        }
        app(FeatureStateCache::class)->forgetTenant($tenant->id);
    }

    private function locatedOnboardingRecord(): void
    {
        if (OnboardingRecord::query()->where('school_name', 'E2E Mapped Academy')->exists()) {
            return;
        }
        $maker = CentralUser::query()->where('email', 'map.desktop-chromium.r0@e2e.test')->firstOrFail();
        $district = District::query()->where('name', 'E2E District')->firstOrFail();
        $service = app(OnboardingService::class);
        $record = $service->createDraft($maker, [
            'school_name' => 'E2E Mapped Academy', 'county_id' => $district->county_id, 'district_id' => $district->id,
            'category_id' => SchoolCategory::query()->where('key', 'mission')->value('id'),
            'level_ids' => SchoolLevel::query()->where('key', 'primary')->pluck('id')->all(),
            'address' => 'Market road, Gbarnga', 'latitude' => '6.995600', 'longitude' => '-9.472100', 'location_method' => 'manual',
            'estimated_enrolment' => 300, 'operating_currency' => 'LRD', 'plan_key' => null,
            'principal_name' => 'E2E Principal', 'principal_phone' => '+231 770 000 009', 'principal_email' => 'principal@e2e.test',
            'admin_name' => 'E2E Admin', 'admin_email' => 'mapped.admin@e2e.test', 'admin_phone' => null,
        ]);
        $service->submit($maker, $record);
    }
}
