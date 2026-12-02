<?php

declare(strict_types=1);

namespace Tests\Fixtures\Onboarding;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;
use Tests\Fixtures\FeatureManagement\Features;

/**
 * Prompt 12 fixtures: a registry county and district, platform staff with chosen permissions, valid (fictional,
 * Liberian-plausible) onboarding data, and the approve → provision path. Never real personal data.
 */
final class Onboarding
{
    public const ALL = ['onboarding.manage', 'onboarding.approve', 'onboarding.contacts_view', 'tenant.provision', 'support.access', 'audit.view'];

    public static function district(string $county = 'Test County', string $district = 'Test District'): District
    {
        Features::catalog();
        // Registry codes restart in every test (fresh central database) and tests run in parallel: a random tenant key
        // prefix keeps each test's school databases apart (N12-7).
        if (config('alt.onboarding.tenant_key_prefix') === 's') {
            config(['alt.onboarding.tenant_key_prefix' => 't'.Str::lower(Str::random(6)).'-s']);
        }
        $actor = RegistryActor::console('test-fixture');
        $registry = app(RegistryService::class);
        $c = County::query()->where('name', $county)->first() ?? $registry->registerCounty($actor, $county)->record;

        return District::query()->where('name', $district)->where('county_id', $c->id)->first() ?? $registry->registerDistrict($actor, $c->id, $district)->record;
    }

    /** @param list<string> $permissions */
    public static function staff(array $permissions = self::ALL): CentralUser
    {
        Features::catalog();

        return Features::platformUser($permissions);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function data(District $district, array $overrides = []): array
    {
        return [
            'school_name' => 'Demo Mission School '.Str::upper(Str::random(4)),
            'county_id' => $district->county_id,
            'district_id' => $district->id,
            'category_id' => SchoolCategory::query()->where('key', 'mission')->value('id'),
            'level_ids' => SchoolLevel::query()->whereIn('key', ['primary', 'junior_high'])->pluck('id')->all(),
            'address' => 'Old Road community, near the market',
            'latitude' => '6.995600',
            'longitude' => '-9.472100',
            'estimated_enrolment' => 420,
            'operating_currency' => 'LRD',
            'plan_key' => null,
            'principal_name' => 'Musu Kollie',
            'principal_phone' => '+231 770 000 001',
            'principal_email' => 'principal@demo-mission.example',
            'admin_name' => 'Varney Flomo',
            'admin_email' => 'admin.'.Str::lower(Str::random(6)).'@demo-mission.example',
            'admin_phone' => null,
            ...$overrides,
        ];
    }

    /** A submitted record (prepared by $maker) approved by a different person ($checker). */
    public static function approved(?District $district = null, array $overrides = [], ?CentralUser $maker = null, ?CentralUser $checker = null): OnboardingRecord
    {
        $district ??= self::district();
        $maker ??= self::staff(['onboarding.manage', 'onboarding.contacts_view']);
        $checker ??= self::staff(['onboarding.approve']);
        $service = app(OnboardingService::class);
        $record = $service->createDraft($maker, self::data($district, $overrides));
        $service->submit($maker, $record);

        return $service->approve($checker, $record);
    }

    /** Approves and provisions (the test queue is synchronous, so the run finishes inside the call). */
    public static function provisioned(?District $district = null, array $overrides = [], ?CentralUser $provisioner = null): OnboardingRecord
    {
        $record = self::approved($district, $overrides);
        app(OnboardingService::class)->startProvisioning($provisioner ?? self::staff(['tenant.provision']), $record);
        $run = $record->run()->firstOrFail();
        if (! $run->finished()) {
            app(ProvisionSchool::class)->run($run->id);
        }

        return $record->refresh();
    }

    public static function tenant(OnboardingRecord $record): Tenant
    {
        return Tenant::query()->findOrFail((string) $record->tenant_id);
    }

    public static function run(OnboardingRecord $record): ProvisioningRun
    {
        return ProvisioningRun::query()->where('onboarding_record_id', $record->id)->firstOrFail();
    }
}
