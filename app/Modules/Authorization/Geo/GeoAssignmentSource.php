<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use App\Modules\Identity\Models\CentralUser;

/**
 * Where a governance identity's assignments come from (§8.6.4). The central assignment records (Principal of school,
 * DEO of district, County Education Officer of county, Ministry) are created with the registries in Prompt 10, which
 * binds the real source. Until then NoGeoAssignments returns none, so every governance query returns nothing.
 */
interface GeoAssignmentSource
{
    /** @return list<GeoAssignment> */
    public function assignmentsOf(CentralUser $user): array;
}
