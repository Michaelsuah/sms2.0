<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

/**
 * The internal School Network Map data for AfroLandTech platform staff (§8.8.1 "all participating schools at their
 * approved coordinates, with filters ..."). Platform scope is every school, so the scope hash is constant. Provisioned
 * schools show their location in force (verified, or unverified when nothing was verified yet); onboarding records not
 * yet provisioned show the coordinates typed during onboarding, marked unverified.
 */
final class PlatformSchoolGeo
{
    public const SCOPE = 'platform:all';

    public function __construct(private readonly CarbonImmutable $on) {}

    public function rows(GeoFilters $filters, bool $located): Builder
    {
        $rows = SchoolGeoRows::profiles($this->on, $filters);
        if ($filters->onboarding === null || $filters->onboarding !== 'provisioned') {
            $rows->unionAll(SchoolGeoRows::onboarding($filters));
        }

        return SchoolGeoRows::filter($rows, $filters, $located);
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
        return $this->rows($filters, false)->paginate($perPage);
    }
}
