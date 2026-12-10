<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Actions;

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Timetable\Models\Room;
use App\Modules\Timetable\Models\TimetableEntry;
use App\Modules\Timetable\Models\TimetableSlot;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Timetable Management (§10.3 "weekly class schedule by class/subject/teacher/room/period"; CLS-03). timetable.manage,
 * audited.
 *
 *  - Slots are school-defined per academic year; slots of the same day never overlap, so two lessons clash exactly when
 *    they share a slot.
 *  - Clash detection for class, teacher and room: checked first for a plain message naming the clash, and enforced by
 *    the database (clash_class, clash_teacher, clash_room) so two people saving at once still cannot double-book.
 *  - A lesson's teacher must hold the open class-subject assignment for that class and subject. After a change of
 *    teacher, lessonsNeedingAttention() lists the lessons still under the previous teacher; moveLessons() hands them over.
 */
final class Timetable
{
    public function __construct(private readonly Authority $authority, private readonly AuditLogger $audit) {}

    public function addSlot(?Identity $actor, string $yearId, int $day, string $startsAt, string $endsAt, string $label, bool $isBreak): TimetableSlot
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($yearId);
        $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');
        $errors = [];
        if (! isset(TimetableSlot::DAYS[$day])) {
            $errors['day'] = 'Choose the day.';
        }
        $start = $this->time($startsAt);
        $end = $this->time($endsAt);
        if ($start === null) {
            $errors['starts_at'] = 'Enter the start time as HH:MM, for example 08:00.';
        }
        if ($end === null) {
            $errors['ends_at'] = 'Enter the end time as HH:MM.';
        } elseif ($start !== null && $end <= $start) {
            $errors['ends_at'] = 'The slot must end after it starts.';
        }
        if ($label === '' || mb_strlen($label) > 40) {
            $errors['label'] = 'Enter a label of at most 40 characters, for example Period 1.';
        }
        if ($errors !== []) {
            throw RecordRefused::fields($errors);
        }

        // Slots of one day never overlap: the class, teacher and room clash indexes are per slot, so this rule is what
        // makes them per time (ADR 0022 §5). The year row is locked so two parallel requests cannot both pass the
        // overlap check (chief-architect review A17-5); the lock is the only one taken, so it cannot form a cycle.
        return DB::connection('tenant')->transaction(function () use ($yearId, $day, $start, $end, $label, $isBreak) {
            // Locked through the AcademicCalendar API (§9.11.6) and checked again: the year may have closed meanwhile.
            $year = OpenYear::lock($yearId);
            OpenYear::require($year);
            if (TimetableSlot::query()->where('academic_year_id', $year->id)->where('day_of_week', $day)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw RecordRefused::fields(['starts_at' => 'This time overlaps another slot on '.TimetableSlot::DAYS[$day].'.']);
            }
            $slot = new TimetableSlot;
            $slot->forceFill(['academic_year_id' => $year->id, 'day_of_week' => $day, 'starts_at' => $start, 'ends_at' => $end, 'label' => $label, 'is_break' => $isBreak])->save();
            $this->audit->record('timetable.slot_added', $slot, after: ['day' => $day, 'from' => $start, 'to' => $end, 'label' => $label, 'break' => $isBreak], domain: AuditDomain::School);

            return $slot;
        });
    }

    /** Copies Monday's slots to the other given days (a school day usually repeats). Existing overlaps are skipped. */
    /** @param list<int> $toDays */
    public function copyDay(?Identity $actor, string $yearId, int $fromDay, array $toDays): int
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($yearId);
        $copied = 0;
        foreach (TimetableSlot::query()->where('academic_year_id', $yearId)->where('day_of_week', $fromDay)->orderBy('starts_at')->get() as $slot) {
            foreach ($toDays as $day) {
                try {
                    $this->addSlot($actor, $yearId, (int) $day, $slot->starts_at, $slot->ends_at, $slot->label, $slot->is_break);
                    $copied++;
                } catch (RecordRefused) {
                    // already there or overlapping: kept as it is
                }
            }
        }

        return $copied;
    }

    public function removeSlot(?Identity $actor, TimetableSlot $slot): void
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($slot->academic_year_id);
        if (TimetableEntry::query()->where('timetable_slot_id', $slot->id)->exists()) {
            throw new RecordRefused('Lessons are placed in this slot. Remove them first.');
        }
        $this->audit->record('timetable.slot_removed', $slot, before: ['day' => $slot->day_of_week, 'from' => $slot->starts_at, 'label' => $slot->label], domain: AuditDomain::School);
        $slot->delete();
    }

    public function addRoom(?Identity $actor, string $name, ?int $capacity): Room
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 60) {
            throw RecordRefused::fields(['room_name' => 'Enter the room name, at most 60 characters.']);
        }
        if (Room::query()->where('name', $name)->exists()) {
            throw RecordRefused::fields(['room_name' => 'A room with this name exists.']);
        }
        if ($capacity !== null && ($capacity < 1 || $capacity > 999)) {
            throw RecordRefused::fields(['room_capacity' => 'Enter 1 to 999, or leave it empty.']);
        }
        $room = new Room;
        $room->forceFill(['name' => $name, 'capacity' => $capacity])->save();
        $this->audit->record('timetable.room_added', $room, after: ['name' => $name], domain: AuditDomain::School);

        return $room;
    }

    public function retireRoom(?Identity $actor, Room $room, bool $retired): void
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        if ($retired && TimetableEntry::query()->where('room_id', $room->id)->exists()) {
            throw new RecordRefused('Lessons are placed in this room. Move them first.');
        }
        $room->forceFill(['retired_at' => $retired ? CarbonImmutable::now('UTC') : null])->save();
        $this->audit->record($retired ? 'timetable.room_retired' : 'timetable.room_restored', $room, domain: AuditDomain::School);
    }

    public function place(?Identity $actor, TimetableSlot $slot, ClassSection $section, Subject $subject, StaffMember $staff, ?Room $room): TimetableEntry
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($section->academic_year_id);
        if ($slot->academic_year_id !== $section->academic_year_id) {
            throw RecordRefused::fields(['slot_id' => 'Choose a slot of the same academic year as the class.']);
        }
        if ($slot->is_break) {
            throw RecordRefused::fields(['slot_id' => "{$slot->label} is a break. Choose a lesson slot."]);
        }
        if ($room?->retired_at !== null) {
            throw RecordRefused::fields(['room_id' => 'This room is no longer used.']);
        }
        if (! $this->teaches($section, $subject, $staff)) {
            throw RecordRefused::fields(['staff_id' => "{$staff->fullName()} is not the assigned teacher of {$subject->name} in {$section->name}. Assign the teacher first."]);
        }
        $this->assertNoClash($slot, $section, $staff, $room, null);

        try {
            return DB::connection('tenant')->transaction(function () use ($actor, $slot, $section, $subject, $staff, $room) {
                $entry = new TimetableEntry;
                $entry->forceFill(['academic_year_id' => $section->academic_year_id, 'timetable_slot_id' => $slot->id, 'class_section_id' => $section->id,
                    'subject_id' => $subject->id, 'staff_id' => $staff->id, 'room_id' => $room?->id, 'created_by' => $actor->identityId()])->save();
                $this->audit->record('timetable.lesson_placed', $entry, after: ['slot' => $slot->id, 'class' => $section->name, 'subject' => $subject->code,
                    'staff' => $staff->employee_number, 'room' => $room?->name], domain: AuditDomain::School);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            // Someone placed a lesson in the same slot at the same moment: report it as a clash.
            $this->assertNoClash($slot, $section, $staff, $room, null);

            throw new RecordRefused('This slot was just taken by another lesson. Reload the timetable.');
        }
    }

    public function remove(?Identity $actor, TimetableEntry $entry): void
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($entry->section->academic_year_id);
        $this->audit->record('timetable.lesson_removed', $entry, before: ['slot' => $entry->timetable_slot_id, 'class' => $entry->class_section_id,
            'subject' => $entry->subject_id, 'staff' => $entry->staff_id], domain: AuditDomain::School);
        $entry->delete();
    }

    /** Hands the lessons of one class and subject to its current teacher (after a change of teacher). */
    public function moveLessons(?Identity $actor, ClassSubjectAssignment $current): int
    {
        $this->authority->require($actor, Authority::TIMETABLE_MANAGE);
        OpenYear::require($current->section->academic_year_id);
        if ($current->effective_to !== null) {
            throw new RecordRefused('This assignment has ended.');
        }
        // The timetable is a weekly plan, not dated: the lessons move once the new teacher has started (C17-10).
        if ($current->effective_from->gt(CarbonImmutable::now('UTC')->startOfDay())) {
            throw new RecordRefused('The new teacher starts on '.$current->effective_from->toDateString().'. Hand over the lessons from that day.');
        }
        $staff = $current->staff;

        try {
            return DB::connection('tenant')->transaction(function () use ($current, $staff) {
                ClassSection::query()->whereKey($current->class_section_id)->lockForUpdate()->first();
                $entries = TimetableEntry::query()->where('class_section_id', $current->class_section_id)->where('subject_id', $current->subject_id)
                    ->where('staff_id', '!=', $current->staff_id)->with('slot')->get();
                foreach ($entries as $entry) {
                    $this->assertNoClash($entry->slot, $current->section, $staff, null, $entry->id);
                }
                foreach ($entries as $entry) {
                    $before = $entry->staff_id;
                    $entry->forceFill(['staff_id' => $staff->id])->save();
                    $this->audit->record('timetable.lesson_teacher_changed', $entry, before: ['staff' => $before], after: ['staff' => $staff->id],
                        domain: AuditDomain::School);
                }

                return $entries->count();
            });
        } catch (UniqueConstraintViolationException) {
            // A lesson for this teacher was placed in one of the slots at the same moment (C17-11).
            throw new RecordRefused('Teacher clash: '.$staff->fullName().' was just given another lesson at one of these times. Check the timetable and try again.');
        }
    }

    /** @return Collection<int, TimetableEntry> lessons whose teacher's class-subject assignment ended before today */
    public function lessonsNeedingAttention(string $yearId): Collection
    {
        return TimetableEntry::query()->where('academic_year_id', $yearId)->with(['slot', 'section', 'subject', 'staff'])->get()
            ->reject(fn (TimetableEntry $e) => $this->teaches($e->section, $e->subject, $e->staff))->values();
    }

    /**
     * The weekly grid for a class, a teacher or a student's class: slots by day, with the lessons in them.
     *
     * @return array{slots: Collection<int, TimetableSlot>, lessons: Collection<string, TimetableEntry>}
     */
    public function grid(string $yearId, ?string $sectionId = null, ?string $staffId = null): array
    {
        $slots = TimetableSlot::query()->where('academic_year_id', $yearId)->orderBy('day_of_week')->orderBy('starts_at')->get();
        $lessons = TimetableEntry::query()->where('academic_year_id', $yearId)
            ->when($sectionId !== null, fn ($q) => $q->where('class_section_id', $sectionId))
            ->when($staffId !== null, fn ($q) => $q->where('staff_id', $staffId))
            ->with(['section', 'subject', 'staff', 'room'])->get()->keyBy('timetable_slot_id');

        return ['slots' => $slots, 'lessons' => $lessons];
    }

    private function teaches(ClassSection $section, Subject $subject, StaffMember $staff): bool
    {
        return ClassSubjectAssignment::query()->where('class_section_id', $section->id)->where('subject_id', $subject->id)
            ->where('staff_id', $staff->id)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', CarbonImmutable::now('UTC')->toDateString()))->exists();
    }

    private function assertNoClash(TimetableSlot $slot, ClassSection $section, StaffMember $staff, ?Room $room, ?string $ignore): void
    {
        $at = "{$slot->dayName()} {$slot->label} ({$slot->timeRange()})";
        $in = fn () => TimetableEntry::query()->where('timetable_slot_id', $slot->id)->when($ignore !== null, fn ($q) => $q->whereKeyNot($ignore))->with(['section', 'subject', 'staff']);
        if ($ignore === null && ($e = $in()->where('class_section_id', $section->id)->first()) !== null) {
            throw new RecordRefused("Class clash: {$section->name} already has {$e->subject->name} on {$at}.", ['slot_id' => 'Class clash']);
        }
        if (($e = $in()->where('staff_id', $staff->id)->first()) !== null) {
            throw new RecordRefused("Teacher clash: {$staff->fullName()} already teaches {$e->section->name} on {$at}.", ['staff_id' => 'Teacher clash']);
        }
        if ($room !== null && ($e = $in()->where('room_id', $room->id)->first()) !== null) {
            throw new RecordRefused("Room clash: {$room->name} is used by {$e->section->name} on {$at}.", ['room_id' => 'Room clash']);
        }
    }

    private function time(string $value): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:00)?$/', trim($value), $m) === 1 ? "{$m[1]}:{$m[2]}:00" : null;
    }
}
