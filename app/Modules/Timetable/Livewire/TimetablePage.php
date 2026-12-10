<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Livewire\RecordsPage;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Students\Models\Student;
use App\Modules\Timetable\Actions\Timetable;
use App\Modules\Timetable\Models\Room;
use App\Modules\Timetable\Models\TimetableEntry;
use App\Modules\Timetable\Models\TimetableSlot;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The weekly timetable (§10.3; CLS-03): views by class, teacher and student; slots, rooms and lessons with clash
 * detection for those who hold timetable.manage. timetable.view opens the page. Who sees what:
 *   - timetable.manage or academic.school_wide_scope: every class, teacher and student of the school;
 *   - anyone else (a Teacher): their own timetable and the classes they hold an active assignment for (§16.2).
 */
#[Layout('platform-admin::layout')]
#[Title('Timetable')]
final class TimetablePage extends Component
{
    use RecordsPage;

    public string $year = '';

    /** class | teacher | student | mine */
    public string $view = 'mine';

    public string $section = '';

    public string $teacher = '';

    public string $student_search = '';

    public string $student = '';

    /** Lesson form (class view, manager). */
    public string $slot_id = '';

    public string $subject_id = '';

    public string $room_id = '';

    /** Slot and room forms. */
    public string $day = '1';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $label = '';

    public bool $is_break = false;

    public string $room_name = '';

    public string $room_capacity = '';

    protected function pagePermission(): string
    {
        return Authority::TIMETABLE_VIEW;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
        $this->view = $this->seesAll() ? 'class' : 'mine';
    }

    public function updatedView(string $value): void
    {
        if (! in_array($value, ['class', 'teacher', 'student', 'mine'], true) || (! $this->seesAll() && ! in_array($value, ['class', 'mine'], true))) {
            $this->view = 'mine';
        }
    }

    public function addSlot(Timetable $timetable): void
    {
        if ($this->attempt(fn () => $timetable->addSlot($this->user(), $this->year, (int) $this->day, $this->starts_at, $this->ends_at, $this->label, $this->is_break), 'The slot is added.')) {
            $this->reset(['starts_at', 'ends_at', 'label', 'is_break']);
        }
    }

    public function copyMonday(Timetable $timetable): void
    {
        $n = 0;
        $this->attempt(function () use ($timetable, &$n) {
            $n = $timetable->copyDay($this->user(), $this->year, 1, [2, 3, 4, 5]);
        });
        $this->notice = "{$n} slots copied from Monday to Tuesday–Friday.";
    }

    public function removeSlot(string $id, Timetable $timetable): void
    {
        $this->attempt(fn () => $timetable->removeSlot($this->user(), TimetableSlot::query()->findOrFail($id)), 'The slot is removed.');
    }

    public function addRoom(Timetable $timetable): void
    {
        if ($this->attempt(fn () => $timetable->addRoom($this->user(), $this->room_name, $this->room_capacity === '' ? null : (int) $this->room_capacity), 'The room is added.')) {
            $this->reset(['room_name', 'room_capacity']);
        }
    }

    public function place(Timetable $timetable): void
    {
        $ok = $this->attempt(function () use ($timetable) {
            $section = ClassSection::query()->findOrFail($this->section);
            $assignment = ClassSubjectAssignment::query()->where('class_section_id', $section->id)->where('subject_id', $this->subject_id)->whereNull('effective_to')->first();
            if ($assignment === null) {
                throw RecordRefused::fields(['subject_id' => 'Choose a subject that has a teacher in this class.']);
            }
            $timetable->place($this->user(), TimetableSlot::query()->findOrFail($this->slot_id), $section, $assignment->subject, $assignment->staff,
                $this->room_id === '' ? null : Room::query()->findOrFail($this->room_id));
        }, 'The lesson is placed.');
        if ($ok) {
            $this->reset(['slot_id', 'subject_id', 'room_id']);
        }
    }

    public function removeLesson(string $id, Timetable $timetable): void
    {
        $this->attempt(fn () => $timetable->remove($this->user(), TimetableEntry::query()->findOrFail($id)), 'The lesson is removed.');
    }

    public function moveLessons(string $assignmentId, Timetable $timetable): void
    {
        $this->attempt(fn () => $timetable->moveLessons($this->user(), ClassSubjectAssignment::query()->findOrFail($assignmentId)), 'The lessons now show the current teacher.');
    }

    private function seesAll(): bool
    {
        return $this->can(Authority::TIMETABLE_MANAGE) || app(Permissions::class)->has($this->user(), 'academic.school_wide_scope');
    }

    /** Class sections this user may look at: all for managers, else those of their active assignments. @return list<string> */
    private function visibleSections(): array
    {
        if ($this->seesAll()) {
            return ClassSection::query()->where('academic_year_id', $this->year)->pluck('id')->all();
        }

        return array_values(array_unique(array_map(fn ($a) => $a->classRef, array_filter(app(ScopeEvaluator::class)->activeAssignments($this->user()),
            fn ($a) => $a->academicYearRef === $this->year))));
    }

    public function render(Timetable $timetable, TeachingStaff $teaching): View
    {
        $all = $this->seesAll();
        $manage = $this->can(Authority::TIMETABLE_MANAGE) && $this->featureIsWritable();
        $visible = $this->year === '' ? [] : $this->visibleSections();
        $sectionId = in_array($this->section, $visible, true) ? $this->section : null;
        $me = TeachingStaff::forUser($this->user());

        $grid = ['slots' => collect(), 'lessons' => collect()];
        $studentRecord = null;
        if ($this->year !== '') {
            $grid = match ($this->view) {
                'class' => $sectionId === null ? $grid : $timetable->grid($this->year, sectionId: $sectionId),
                'teacher' => $all && $this->teacher !== '' ? $timetable->grid($this->year, staffId: $this->teacher) : $grid,
                'student' => $grid,
                default => $me === null ? $grid : $timetable->grid($this->year, staffId: $me->id),
            };
            if ($this->view === 'student' && $all && $this->student !== '') {
                $studentRecord = Student::query()->find($this->student);
                $enrolment = $studentRecord === null ? null : Enrollment::query()->where('student_id', $studentRecord->id)->where('academic_year_id', $this->year)->whereNull('effective_to')->first();
                $grid = $enrolment === null ? $grid : $timetable->grid($this->year, sectionId: $enrolment->class_section_id);
            }
        }
        $term = trim($this->student_search);

        return view('school-records::timetable', [
            'years' => $this->years(),
            'all' => $all,
            'manage' => $manage,
            'sections' => ClassSection::query()->whereIn('id', $visible)->orderBy('name')->pluck('name', 'id')->all(),
            'teachers' => $all ? $teaching->all()->mapWithKeys(fn (StaffMember $s) => [$s->id => $s->listName()])->all() : [],
            'students' => $all && mb_strlen($term) >= 2 ? Student::query()->where(fn ($w) => $w->where('last_name', 'like', "%{$term}%")->orWhere('student_id', 'like', "%{$term}%"))
                ->orderBy('last_name')->limit(10)->get() : collect(),
            'studentRecord' => $studentRecord,
            'grid' => $grid,
            'days' => $grid['slots']->groupBy('day_of_week'),
            'me' => $me,
            'subjects' => $manage && $sectionId !== null ? ClassSubjectAssignment::query()->where('class_section_id', $sectionId)->whereNull('effective_to')
                ->with(['subject', 'staff'])->get()->mapWithKeys(fn ($a) => [$a->subject_id => $a->subject->name.' — '.$a->staff->fullName()])->all() : [],
            'freeSlots' => $manage && $sectionId !== null ? $grid['slots']->where('is_break', false)->reject(fn ($s) => $grid['lessons']->has($s->id))
                ->mapWithKeys(fn ($s) => [$s->id => $s->dayName().' '.$s->label.' ('.$s->timeRange().')'])->all() : [],
            'rooms' => Room::query()->whereNull('retired_at')->orderBy('name')->pluck('name', 'id')->all(),
            'attention' => $manage && $this->year !== '' ? $timetable->lessonsNeedingAttention($this->year) : collect(),
            'currentTeachers' => $manage ? ClassSubjectAssignment::query()->where('academic_year_id', $this->year)->whereNull('effective_to')->get()
                ->keyBy(fn ($a) => $a->class_section_id.'|'.$a->subject_id) : collect(),
            'dayNames' => TimetableSlot::DAYS,
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
