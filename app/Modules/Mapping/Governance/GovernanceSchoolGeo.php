<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Governance;

use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Geo\GeoScopedRepository;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Geo\GeoFilters;
use App\Modules\Mapping\Geo\SchoolGeoRows;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

/**
 * Governance maps within the assigned scope (§8.8.1 "a Principal sees the assigned school; a DEO the assigned district;
 * a County Education Officer the assigned county; Ministry-level users the authorized national summaries", §16.4,
 * AUZ-04). Only VERIFIED locations (Table 13 "Eligible for governance ... maps") of schools that are not Deleted, with
 * the minimum fields: code, name, county, district, category, levels. The scope comes from the user's assignments on
 * the SAME date as the administrative districts (D-39, security review S10-5), and is applied on the server.
 */
final class GovernanceSchoolGeo extends GeoScopedRepository
{
    public function __construct(CentralUser $user, private readonly CarbonImmutable $on)
    {
        parent::__construct(GeoScope::for($user, $on));
    }

    protected function geoColumns(): array
    {
        return ['school' => 'm.id', 'district' => 'm.district_code', 'county' => 'm.county_code'];
    }

    /** A stable hash of the scope for the cache key: two users with the same scope share entries, others never do. */
    public function scopeHash(): string
    {
        $parts = ['national' => $this->scope->isNational()];
        foreach ([GeoLevel::School, GeoLevel::District, GeoLevel::County] as $level) {
            $refs = $this->scope->refs($level);
            sort($refs);
            $parts[$level->value] = $refs;
        }

        return 'governance:'.hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    public function rows(GeoFilters $filters, bool $located): Builder
    {
        $rows = SchoolGeoRows::profiles($this->on, $filters)->where('p.location_status', 'verified')->where('t.status', '!=', 'deleted');
        // Governance never filters by tenant, onboarding or verification status: those are platform facts (§8.8.1).
        $limited = new GeoFilters($filters->bbox, $filters->county, $filters->district, $filters->category, $filters->level, search: $filters->search);

        return $this->scoped(SchoolGeoRows::filter($rows, $limited, $located));
    }

    /** @return array{total: int, rows: list<object>} */
    public function located(GeoFilters $filters, int $cap): array
    {
        $query = $this->rows($filters, true);
        $total = (clone $query)->count();

        return ['total' => $total, 'rows' => array_values($query->limit($cap)->get()->all())];
    }

    public function page(GeoFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->rows($filters, true)->paginate($perPage);
    }
}
