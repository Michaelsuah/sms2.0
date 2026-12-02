<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Directory;

use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Tenancy\Models\TenantStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The school directory other schools see when choosing a sending school for a transfer (§8.5 "shows only school
 * name, school code, county, and district", PLT-03; consumed by Prompt 28). Central data only: no school database is
 * opened. Only active schools on the platform are listed, with their CURRENT district (D-39).
 */
final class TransferDirectory
{
    /** The only fields ever returned. */
    public const FIELDS = ['name', 'code', 'county', 'district'];

    /** @return list<array{name: string, code: string, county: string, district: string}> */
    public function search(string $term, int $limit = 20): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return DB::connection('central')->table('schools as s')
            ->join('tenants as t', 't.school_code', '=', 's.code')
            ->joinSub(CurrentDistrict::asOf(CarbonImmutable::now('UTC')), 'cur', 'cur.school_id', '=', 's.id')
            ->join('districts as d', 'd.id', '=', 'cur.district_id')
            ->join('counties as c', 'c.id', '=', 'd.county_id')
            ->where('s.status', 'active')
            ->whereIn('t.status', array_map(fn (TenantStatus $s) => $s->value, array_filter(TenantStatus::cases(), fn (TenantStatus $s) => $s->allowsNormalAccess())))
            ->where(fn ($q) => $q->where('s.name', 'like', '%'.$like.'%')->orWhere('s.code', 'like', $like.'%'))
            ->orderBy('s.name')->limit(max(1, min($limit, 50)))
            ->get(['s.name', 's.code', 'c.name as county', 'd.name as district'])
            ->map(fn ($r) => ['name' => (string) $r->name, 'code' => (string) $r->code, 'county' => (string) $r->county, 'district' => (string) $r->district])
            ->all();
    }
}
