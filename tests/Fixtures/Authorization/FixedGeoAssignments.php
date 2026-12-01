<?php

declare(strict_types=1);

namespace Tests\Fixtures\Authorization;

use App\Modules\Authorization\Geo\GeoAssignment;
use App\Modules\Authorization\Geo\GeoAssignmentSource;
use App\Modules\Identity\Models\CentralUser;

/** In-memory governance assignments for tests, until Prompt 10 creates the assignment records. */
final class FixedGeoAssignments implements GeoAssignmentSource
{
    /** @var array<string, list<GeoAssignment>> */
    public array $byUser = [];

    public static function install(): self
    {
        $source = new self;
        app()->instance(GeoAssignmentSource::class, $source);

        return $source;
    }

    public function give(CentralUser $user, GeoAssignment ...$assignments): void
    {
        $this->byUser[$user->id] = [...($this->byUser[$user->id] ?? []), ...$assignments];
    }

    public function assignmentsOf(CentralUser $user): array
    {
        return $this->byUser[$user->id] ?? [];
    }
}
