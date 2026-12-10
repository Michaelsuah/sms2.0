<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Models;

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Models\Subject;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lesson in the weekly timetable: class × subject × teacher × room × slot (§10.3; CLS-03). The database refuses a
 * second entry in the same slot for the same class, teacher or room (clash detection that holds under concurrency).
 *
 * @property string $id
 * @property string $academic_year_id
 * @property string $timetable_slot_id
 * @property string $class_section_id
 * @property string $subject_id
 * @property string $staff_id
 * @property string|null $room_id
 * @property-read TimetableSlot $slot
 * @property-read ClassSection $section
 * @property-read Subject $subject
 * @property-read StaffMember $staff
 * @property-read Room|null $room
 */
final class TimetableEntry extends TenantModel
{
    protected $table = 'timetable_entries';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return BelongsTo<TimetableSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(TimetableSlot::class, 'timetable_slot_id');
    }

    /** @return BelongsTo<ClassSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_id');
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
