<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use App\Modules\Identity\Models\CentralUser;

/** Fail-closed default until Prompt 10 binds the governance assignment records (§8.6.4). Tracked in the register. */
final class NoGeoAssignments implements GeoAssignmentSource
{
    public function assignmentsOf(CentralUser $user): array
    {
        return [];
    }
}
