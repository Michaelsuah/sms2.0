<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use App\Modules\Identity\Models\CentralUser;

/**
 * Where a governance identity's assignments come from (§8.6.4). Bound by the Registry module (Prompt 10) to
 * RegistryGeoAssignments, which reads the central governance_assignments records (Principal of school, DEO of
 * district, County Education Officer of county, Ministry).
 */
interface GeoAssignmentSource
{
    /** @return list<GeoAssignment> */
    public function assignmentsOf(CentralUser $user): array;
}
