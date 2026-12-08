<?php

declare(strict_types=1);

namespace Tests\Fixtures\Mapping;

use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Onboarding\Onboarding;
use Tests\Fixtures\Registry\Registries;

/**
 * Prompt 14 fixtures: provisioned schools with a location (pending, or verified by a different person, D-60), platform
 * staff with chosen permissions, and governance officers holding map.view with a real assignment (D-39). Fictional,
 * Liberian-plausible names and coordinates only.
 */
final class Maps
{
    /** @param list<string> $permissions */
    public static function staff(array $permissions): CentralUser
    {
        return Onboarding::staff($permissions);
    }

    /**
     * A provisioned school. Its onboarding coordinates become a pending capture; with $verify a separate verifier
     * verifies it.
     *
     * @return array{record: OnboardingRecord, profile: SchoolProfile, tenant: Tenant, code: string}
     */
    public static function school(District $district, string $name, string $latitude = '6.995600', string $longitude = '-9.472100', bool $verify = true): array
    {
        $record = Onboarding::provisioned($district, ['school_name' => $name, 'latitude' => $latitude, 'longitude' => $longitude]);
        $profile = SchoolProfile::query()->where('school_id', $record->school_id)->firstOrFail();
        if ($verify) {
            $pending = app(SchoolLocations::class)->pendingFor($profile) ?? throw new \LogicException('No pending capture');
            app(SchoolLocations::class)->verify(self::staff(['location.verify']), $pending, 'Checked against the visit report');
        }

        return ['record' => $record, 'profile' => $profile->refresh(), 'tenant' => Onboarding::tenant($record), 'code' => $profile->school->code];
    }

    public static function pending(SchoolProfile $profile): SchoolLocation
    {
        return app(SchoolLocations::class)->pendingFor($profile) ?? throw new \LogicException('No pending capture');
    }

    /**
     * A governance officer holding exactly $permissions (governance domain) with an assignment of $role on $targetId
     * (null for Ministry level) from today.
     *
     * @param  list<string>  $permissions
     */
    public static function officer(GovernanceRole $role, ?string $targetId, array $permissions = ['map.view']): CentralUser
    {
        Identities::centralCatalog();
        $user = Registries::governanceUser('Officer '.Str::upper(Str::random(4)));
        $grant = CentralRole::query()->create(['key' => 'p14_'.Str::lower(Str::random(8)), 'domain' => 'governance', 'name' => 'Map reader', 'admin_level' => null]);
        $grant->permissions()->attach(CentralPermission::query()->where('domain', 'governance')->whereIn('key', $permissions)->pluck('id')->all());
        $user->roles()->attach($grant->id);
        app(GovernanceAssignments::class)->assign(Registries::actor(), $user, $role, $targetId, CarbonImmutable::now('UTC')->startOfDay(), null, false,
            'Appointed for the map tests', $role === GovernanceRole::Ministry ? 'MOE/TEST/001' : null);

        return $user;
    }
}
