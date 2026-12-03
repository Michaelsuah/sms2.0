<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A school's own proposal to correct its location (§8.8.2 "A school can submit a correction (new coordinates,
 * reason, optional photo) but never overwrite an approved location"). The coordinates and status live on the linked
 * school_locations row.
 *
 * @property string $id
 * @property string $school_profile_id
 * @property string $tenant_id
 * @property string $school_location_id
 * @property string $requested_by
 * @property string $reason
 * @property string|null $photo_file_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read SchoolLocation $location
 */
final class LocationCorrectionRequest extends CentralModel
{
    protected $table = 'location_correction_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<SchoolLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(SchoolLocation::class, 'school_location_id');
    }
}
