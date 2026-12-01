<?php

declare(strict_types=1);

namespace Tests\Fixtures\Authorization\Governance;

use App\Modules\Authorization\Geo\GeoScopedRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A governance repository written the way Prompts 14/34 must write them: every query goes through scoped().
 * Also the positive control of tests/Arch/GovernanceGeoScopeTest.php.
 */
final class SchoolStatisticsRepository extends GeoScopedRepository
{
    public const TABLE = 'p07_school_statistics';

    protected function geoColumns(): array
    {
        return ['school' => 'tenant_id', 'district' => 'district_code', 'county' => 'county_code'];
    }

    /** @return Collection<int, string> */
    public function schoolNames(): Collection
    {
        return $this->scoped(DB::connection('central')->table(self::TABLE))->orderBy('name')->pluck('name');
    }
}
