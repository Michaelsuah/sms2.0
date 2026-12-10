<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * A room the timetable can place lessons in (§10.3 "by class/subject/teacher/room/period").
 *
 * @property string $id
 * @property string $name
 * @property int|null $capacity
 * @property CarbonImmutable|null $retired_at
 */
final class Room extends TenantModel
{
    protected $table = 'rooms';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['capacity' => 'integer', 'retired_at' => 'immutable_datetime'];
    }
}
