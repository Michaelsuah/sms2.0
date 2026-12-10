<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Models;

use App\Modules\AcademicCalendar\Api\YearRef;
use App\Modules\Classes\Support\OpenYear;
use App\Support\Database\TenantModel;

/**
 * A school-defined weekly time slot of one academic year (§10.3 "period"; CLS-03): day of the week, start and end
 * time, label, and whether it is a break. Slots of the same day never overlap, so two lessons clash exactly when they
 * share a slot.
 *
 * @property string $id
 * @property string $academic_year_id
 * @property int $day_of_week
 * @property string $starts_at
 * @property string $ends_at
 * @property string $label
 * @property bool $is_break
 */
final class TimetableSlot extends TenantModel
{
    protected $table = 'timetable_slots';

    /** @var list<string> */
    protected $guarded = ['*'];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** The academic year, read through the AcademicCalendar API (§9.11.6). */
    public function year(): YearRef
    {
        return OpenYear::find($this->academic_year_id);
    }

    public function dayName(): string
    {
        return self::DAYS[$this->day_of_week] ?? '?';
    }

    public function timeRange(): string
    {
        return substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'is_break' => 'boolean'];
    }
}
