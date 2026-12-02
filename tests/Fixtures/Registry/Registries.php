<?php

declare(strict_types=1);

namespace Tests\Fixtures\Registry;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;
use Carbon\CarbonImmutable;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

/**
 * Registry test helpers (Prompt 10). Records are created through the real RegistryService, so codes always come from
 * the locked counters. Names are fictional (never an official list, EV-05).
 */
final class Registries
{
    /** A platform administrator with registry.manage and governance.users_manage; the real catalog is seeded. */
    public static function admin(array $permissions = ['registry.manage', 'governance.users_manage']): CentralUser
    {
        Features::catalog();

        return Features::platformUser($permissions);
    }

    public static function actor(?CentralUser $admin = null): RegistryActor
    {
        return RegistryActor::user($admin ?? self::admin());
    }

    public static function service(): RegistryService
    {
        return app(RegistryService::class);
    }

    public static function county(RegistryActor $actor, string $name): County
    {
        /** @var County */
        return self::service()->registerCounty($actor, $name)->record;
    }

    public static function district(RegistryActor $actor, County $county, string $name): District
    {
        /** @var District */
        return self::service()->registerDistrict($actor, $county->id, $name)->record;
    }

    public static function school(RegistryActor $actor, District $district, string $name, ?CarbonImmutable $on = null): School
    {
        /** @var School */
        return self::service()->registerSchool($actor, $district->id, $name, $on)->record;
    }

    /** Counties "Example 01" … "Example NN" so that the next county gets code $n + 1. */
    public static function counties(RegistryActor $actor, int $n): County
    {
        $last = null;
        for ($i = 1; $i <= $n; $i++) {
            $last = self::county($actor, sprintf('Example County %02d', $i));
        }

        return $last ?? throw new \LogicException('n must be at least 1');
    }

    public static function governanceUser(string $name = 'Officer'): CentralUser
    {
        return Identities::central('governance', attributes: ['name' => $name]);
    }
}
