<?php

declare(strict_types=1);

namespace App\Modules\Registry\Governance;

use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Geo\GeoScopedRepository;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Actions\CurrentDistrict;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Governance list of schools within the user's scope (§8.6.1, §16.4, AUZ-04), on real registry data. The district
 * and county of a school are its ADMINISTRATIVE assignment on the date (D-39), so a DEO sees the schools assigned to
 * the district on that date, including schools registered elsewhere, and a report dated before a redistricting
 * resolves the old district. Only name, code, district and county are returned (no personal data).
 */
final class ScopedSchools extends GeoScopedRepository
{
    /**
     * The scope is built here from the user's assignments on the SAME date as the listing, so a caller can never pair
     * one date's scope with another date's assignments (security review S10-5).
     */
    public function __construct(CentralUser $user, private readonly CarbonImmutable $on)
    {
        parent::__construct(GeoScope::for($user, $on));
    }

    protected function geoColumns(): array
    {
        return ['school' => 's.code', 'district' => 'cur.district_code', 'county' => 'cur.county_code'];
    }

    /** @return Collection<int, object{code: string, name: string, district_code: string, county_code: string}> */
    public function schools(): Collection
    {
        $query = DB::connection('central')->table('schools as s')
            ->joinSub(CurrentDistrict::asOf($this->on), 'cur', 'cur.school_id', '=', 's.id')
            ->orderBy('s.code')
            ->select(['s.code', 's.name', 'cur.district_code', 'cur.county_code']);

        /** @var Collection<int, object{code: string, name: string, district_code: string, county_code: string}> */
        return $this->scoped($query)->get();
    }
}
