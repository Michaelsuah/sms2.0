<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Append-only location history (§8.8.2 "Every change keeps the previous coordinates, reviewer, timestamp, and
 * reason"; database triggers refuse UPDATE and DELETE).
 *
 * @property string $id
 * @property string $school_profile_id
 * @property string|null $school_location_id
 * @property string $event
 * @property string|null $from_latitude
 * @property string|null $from_longitude
 * @property string|null $to_latitude
 * @property string|null $to_longitude
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string $actor_domain
 * @property string|null $actor_id
 * @property string|null $reason
 * @property CarbonImmutable $occurred_at
 */
final class SchoolLocationHistory extends CentralModel
{
    public $timestamps = false;

    protected $table = 'school_location_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}
