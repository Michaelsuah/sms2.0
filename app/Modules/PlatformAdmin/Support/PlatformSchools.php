<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Support;

use App\Modules\Registry\Actions\CurrentDistrict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Platform search over schools on the platform (§8.5 "search and filter schools by county, district, category, level,
 * tenant status, and subscription status", GEO-05, PLT-01, AC3; P10-F6). Central data only: registry, tenant
 * registry and onboarding profile. No school database is opened and no school record is exposed.
 *
 * Filters are validated here (codes must have their exact form, ids must exist), never passed through raw.
 * Subscription status has no data until Prompt 26 (subscription billing): the filter is not offered yet.
 */
final class PlatformSchools
{
    /** @param array<string, string> $filters county (2 digits), district (5 digits), category (key), level (key), tenant_status */
    public function query(array $filters, string $search = ''): Builder
    {
        $county = preg_match('/^\d{2}$/', $filters['county'] ?? '') === 1 ? $filters['county'] : null;
        $district = preg_match('/^\d{5}$/', $filters['district'] ?? '') === 1 ? $filters['district'] : null;
        $category = preg_match('/^[a-z0-9_]{1,32}$/', $filters['category'] ?? '') === 1 ? $filters['category'] : null;
        $level = preg_match('/^[a-z0-9_]{1,32}$/', $filters['level'] ?? '') === 1 ? $filters['level'] : null;
        $status = preg_match('/^[a-z_]{1,32}$/', $filters['tenant_status'] ?? '') === 1 ? $filters['tenant_status'] : null;
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));

        return DB::connection('central')->table('schools as s')
            ->join('tenants as t', 't.school_code', '=', 's.code')
            ->joinSub(CurrentDistrict::asOf(CarbonImmutable::now('UTC')), 'cur', 'cur.school_id', '=', 's.id')
            ->join('districts as d', 'd.id', '=', 'cur.district_id')
            ->join('counties as c', 'c.id', '=', 'd.county_id')
            ->leftJoin('school_profiles as p', 'p.school_id', '=', 's.id')
            ->leftJoin('school_categories as cat', 'cat.id', '=', 'p.category_id')
            ->when($county !== null, fn ($q) => $q->where('c.code', $county))
            ->when($district !== null, fn ($q) => $q->where('d.code', $district))
            ->when($category !== null, fn ($q) => $q->where('cat.key', $category))
            ->when($level !== null, fn ($q) => $q->whereExists(fn ($e) => $e->from('school_profile_levels as spl')->join('school_levels as l', 'l.id', '=', 'spl.school_level_id')
                ->whereColumn('spl.school_profile_id', 'p.id')->where('l.key', $level)))
            ->when($status !== null, fn ($q) => $q->where('t.status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.name', 'like', '%'.$search.'%')->orWhere('s.code', 'like', $search.'%')));
    }

    /**
     * Platform-level aggregates by county and district (§8.5 reporting, Q-064 safe default: school counts and the
     * planning estimate are shown to platform roles unsuppressed; they are not counts of persons from school data).
     *
     * @param  array<string, string>  $filters
     * @return array{schools: int, estimated_enrolment: int, by_area: list<array{county: string, district: string, schools: int, estimated_enrolment: int}>}
     */
    public function aggregates(array $filters, string $search = ''): array
    {
        $rows = $this->query($filters, $search)
            ->groupBy('c.code', 'c.name', 'd.code', 'd.name')->orderBy('d.code')
            ->selectRaw('c.code as county_code, c.name as county_name, d.code as district_code, d.name as district_name, count(*) as schools, coalesce(sum(p.estimated_enrolment), 0) as enrolment')
            ->get();

        return [
            'schools' => (int) $rows->sum('schools'),
            'estimated_enrolment' => (int) $rows->sum('enrolment'),
            'by_area' => $rows->map(fn ($r) => ['county' => $r->county_code.' '.$r->county_name, 'district' => $r->district_code.' '.$r->district_name,
                'schools' => (int) $r->schools, 'estimated_enrolment' => (int) $r->enrolment])->all(),
        ];
    }
}
