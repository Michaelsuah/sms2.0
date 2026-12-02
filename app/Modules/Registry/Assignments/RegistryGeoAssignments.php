<?php

declare(strict_types=1);

namespace App\Modules\Registry\Assignments;

use App\Modules\Authorization\Geo\GeoAssignment;
use App\Modules\Authorization\Geo\GeoAssignmentSource;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Identity\Models\CentralUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The real source of governance scope (§8.6.4, §16.4, AUZ-04), replacing Prompt 07's fail-closed NoGeoAssignments.
 * Reads the user's assignment rows on every call (no cache), so a reassignment or an ended assignment changes scope
 * immediately. GeoScope keeps only those active on its date.
 *
 * Registry references: school → the 8-digit school code, district → the 5-digit district code, county → the 2-digit
 * county code. A district or county reference covers the schools ADMINISTRATIVELY assigned to it on the date
 * (D-39), not the schools whose code starts with it: see ScopedSchools / CurrentDistrict::asOf().
 */
final class RegistryGeoAssignments implements GeoAssignmentSource
{
    public function assignmentsOf(CentralUser $user): array
    {
        if ($user->domain !== 'governance') {
            return [];
        }

        $rows = DB::connection('central')->table('governance_assignments as ga')
            ->leftJoin('schools as s', 's.id', '=', 'ga.school_id')
            ->leftJoin('districts as d', 'd.id', '=', 'ga.district_id')
            ->leftJoin('counties as c', 'c.id', '=', 'ga.county_id')
            ->where('ga.central_user_id', $user->id)
            // A row ending the day before it starts was cancelled before it took effect: it never grants scope.
            ->where(fn ($q) => $q->whereNull('ga.effective_to')->orWhereColumn('ga.effective_to', '>=', 'ga.effective_from'))
            ->orderBy('ga.effective_from')
            ->get(['ga.level', 'ga.effective_from', 'ga.effective_to', 'ga.is_acting', 's.code as school_code', 'd.code as district_code', 'c.code as county_code']);

        $assignments = [];
        foreach ($rows as $row) {
            $level = GeoLevel::from((string) $row->level);
            $ref = match ($level) {
                GeoLevel::School => $row->school_code,
                GeoLevel::District => $row->district_code,
                GeoLevel::County => $row->county_code,
                GeoLevel::National => null,
            };

            $assignments[] = new GeoAssignment(
                $level,
                $ref === null ? null : (string) $ref,
                CarbonImmutable::parse((string) $row->effective_from, 'UTC')->startOfDay(),
                $row->effective_to === null ? null : CarbonImmutable::parse((string) $row->effective_to, 'UTC')->startOfDay(),
                (bool) $row->is_acting,
            );
        }

        return $assignments;
    }
}
