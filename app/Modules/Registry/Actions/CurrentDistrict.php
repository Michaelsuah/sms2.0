<?php

declare(strict_types=1);

namespace App\Modules\Registry\Actions;

use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;
use App\Modules\Registry\Models\SchoolDistrictAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The administrative district of a school on a date (D-39, GEO-03): governance scope, reports, the directory and the
 * map use the assignment as of their date, never the code prefix (which is the district of registration).
 */
final class CurrentDistrict
{
    public function currentDistrictOn(School $school, ?CarbonImmutable $on = null): ?District
    {
        $assignment = $this->assignmentOn($school, $on);

        return $assignment === null ? null : District::query()->find($assignment->district_id);
    }

    public function assignmentOn(School $school, ?CarbonImmutable $on = null): ?SchoolDistrictAssignment
    {
        $day = ($on ?? CarbonImmutable::now('UTC'))->toDateString();

        return SchoolDistrictAssignment::query()->where('school_id', $school->id)
            ->where('effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->first();
    }

    /**
     * A query of (school_id, district_id, district_code, county_id, county_code) for every school's assignment on $on,
     * to join in reports and governance repositories.
     */
    public static function asOf(CarbonImmutable $on): Builder
    {
        $day = $on->toDateString();

        return DB::connection('central')->table('school_district_assignments as sda')
            ->join('districts as ad', 'ad.id', '=', 'sda.district_id')
            ->join('counties as ac', 'ac.id', '=', 'ad.county_id')
            ->where('sda.effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('sda.effective_to')->orWhere('sda.effective_to', '>=', $day))
            ->select(['sda.school_id', 'sda.district_id', 'ad.code as district_code', 'ad.county_id', 'ac.code as county_code']);
    }
}
