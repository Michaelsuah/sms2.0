<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use App\Modules\Registry\Actions\CurrentDistrict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the central queries behind the map and the list (§8.8.1, §8.8.4). Only registry and profile fields that a
 * map may show are ever selected: no contacts, enrolment, tenant ids, database details or anything from a school
 * database (§8.8.1 "Map responses never contain student, staff, financial, tenant credential, or other restricted
 * information"). District and county are the ADMINISTRATIVE assignment on the date (D-39), never the code prefix.
 */
final class SchoolGeoRows
{
    /** Provisioned schools, from their central profile (the location in force). */
    public static function profiles(CarbonImmutable $on, GeoFilters $filters): Builder
    {
        $query = DB::connection('central')->table('school_profiles as p')
            ->join('schools as s', 's.id', '=', 'p.school_id')
            ->join('tenants as t', 't.id', '=', 'p.tenant_id')
            ->joinSub(CurrentDistrict::asOf($on), 'cur', 'cur.school_id', '=', 's.id')
            ->join('districts as d', 'd.id', '=', 'cur.district_id')
            ->join('counties as c', 'c.id', '=', 'cur.county_id')
            ->join('school_categories as cat', 'cat.id', '=', 'p.category_id')
            ->select([
                's.code as id', DB::raw("'school' as kind"), 's.name', 'cur.county_code', 'cur.district_code', 'c.name as county_name', 'd.name as district_name',
                'cat.key as category', 'cat.name as category_name', 'p.id as profile_id', DB::raw('NULL as record_id'), 'p.latitude', 'p.longitude',
                DB::raw("CASE WHEN p.latitude IS NULL AND p.location_status = 'pending' THEN 'none' ELSE p.location_status END as verification"), 't.status as tenant_status', DB::raw("'provisioned' as onboarding"),
                DB::raw("EXISTS (SELECT 1 FROM school_locations sl WHERE sl.school_profile_id = p.id AND sl.status = 'pending') as correction_pending"),
            ]);
        if ($filters->level !== null) {
            $query->whereExists(fn ($q) => $q->from('school_profile_levels as spl')->join('school_levels as lv', 'lv.id', '=', 'spl.school_level_id')
                ->whereColumn('spl.school_profile_id', 'p.id')->where('lv.key', $filters->level));
        }

        return $query;
    }

    /** Onboarding records not yet provisioned, with coordinates (internal map only, unverified, §8.8.1 "onboarding status"). */
    public static function onboarding(GeoFilters $filters): Builder
    {
        $query = DB::connection('central')->table('onboarding_records as r')
            ->leftJoin('counties as c', 'c.id', '=', 'r.county_id')
            ->leftJoin('districts as d', 'd.id', '=', 'r.district_id')
            ->leftJoin('school_categories as cat', 'cat.id', '=', 'r.category_id')
            ->whereIn('r.status', ['submitted', 'approved', 'provisioning'])
            ->whereNotExists(fn ($q) => $q->from('school_profiles as px')->whereColumn('px.onboarding_record_id', 'r.id'))
            ->select([
                'r.reference as id', DB::raw("'onboarding' as kind"), 'r.school_name as name', 'c.code as county_code', 'd.code as district_code',
                'c.name as county_name', 'd.name as district_name', 'cat.key as category', 'cat.name as category_name', DB::raw('NULL as profile_id'), 'r.id as record_id',
                'r.latitude', 'r.longitude', DB::raw("CASE WHEN r.latitude IS NULL THEN 'none' ELSE 'pending' END as verification"), DB::raw('NULL as tenant_status'), 'r.status as onboarding', DB::raw('0 as correction_pending'),
            ]);
        if ($filters->level !== null) {
            $levelId = DB::connection('central')->table('school_levels')->where('key', $filters->level)->value('id');
            $levelId === null ? $query->whereRaw('1 = 0') : $query->whereRaw('JSON_CONTAINS(r.level_ids, JSON_QUOTE(?))', [$levelId]);
        }

        return $query;
    }

    /** The outer filters shared by every map and list query. */
    public static function filter(Builder $rows, GeoFilters $filters, bool $located): Builder
    {
        $query = DB::connection('central')->query()->fromSub($rows, 'm');
        if ($located || $filters->bbox !== null) {
            $query->whereNotNull('m.latitude')->whereNotNull('m.longitude');
        }
        if ($filters->bbox !== null) {
            [$minLon, $minLat, $maxLon, $maxLat] = $filters->bbox;
            $query->whereBetween('m.longitude', [$minLon, $maxLon])->whereBetween('m.latitude', [$minLat, $maxLat]);
        }
        foreach (['county_code' => $filters->county, 'district_code' => $filters->district, 'category' => $filters->category,
            'onboarding' => $filters->onboarding, 'tenant_status' => $filters->tenantStatus, 'verification' => $filters->verification] as $column => $value) {
            if ($value !== null) {
                $query->where('m.'.$column, $value);
            }
        }
        if ($filters->search !== null) {
            $like = '%'.addcslashes($filters->search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('m.name', 'like', $like)->orWhere('m.id', 'like', addcslashes($filters->search, '%_\\').'%'));
        }

        return $query->orderBy('m.name')->orderBy('m.id');
    }

    /**
     * Level names per row (profiles through school_profile_levels; onboarding records through level_ids).
     *
     * @param  iterable<object>  $rows
     * @return array<string, list<string>> row id => names
     */
    public static function levels(iterable $rows): array
    {
        $profileIds = [];
        $recordIds = [];
        foreach ($rows as $row) {
            if ($row->profile_id !== null) {
                $profileIds[(string) $row->profile_id] = (string) $row->id;
            } elseif ($row->record_id !== null) {
                $recordIds[(string) $row->record_id] = (string) $row->id;
            }
        }
        $out = [];
        if ($profileIds !== []) {
            foreach (DB::connection('central')->table('school_profile_levels as spl')->join('school_levels as lv', 'lv.id', '=', 'spl.school_level_id')
                ->whereIn('spl.school_profile_id', array_keys($profileIds))->orderBy('lv.position')->get(['spl.school_profile_id', 'lv.name']) as $level) {
                $out[$profileIds[$level->school_profile_id]][] = (string) $level->name;
            }
        }
        if ($recordIds !== []) {
            $names = DB::connection('central')->table('school_levels')->orderBy('position')->pluck('name', 'id');
            foreach (DB::connection('central')->table('onboarding_records')->whereIn('id', array_keys($recordIds))->get(['id', 'level_ids']) as $record) {
                $ids = json_decode((string) $record->level_ids, true) ?: [];
                $out[$recordIds[$record->id]] = array_values(array_filter(array_map(fn ($id) => $names[$id] ?? null, $ids)));
            }
        }

        return $out;
    }
}
