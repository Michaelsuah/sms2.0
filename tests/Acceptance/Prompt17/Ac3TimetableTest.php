<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Timetable\Actions\Timetable;
use App\Modules\Timetable\Actions\Workload;
use App\Modules\Timetable\Livewire\TimetablePage;
use App\Modules\Timetable\Models\TimetableEntry;
use App\Modules\Timetable\Models\TimetableSlot;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;

// Prompt 17 AC3 (§10.3, §21; CLS-01, CLS-02): the timetable works, with clash detection. A school defines its periods,
// places lessons of assigned teachers, and is refused any lesson that would put a class, a teacher or a room in two
// places at once, by the service and, for simultaneous requests, by the database. Teachers see their own timetable.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC'));
    $this->school = Records::school('p17-ac3');
    $this->admin = Records::admin($this->school);
    [$this->kollieUser, $this->kollie] = Records::teacher($this->school, $this->admin, 'Comfort', 'Kollie');
    [$this->toeUser, $this->toe] = Records::teacher($this->school, $this->admin, 'Joseph', 'Toe');
    Identities::in($this->school, function () {
        $this->g10a = Records::section($this->admin, 'Grade 10A', 'Grade 10');
        $this->g10b = Records::section($this->admin, 'Grade 10B', 'Grade 10');
        $this->math = Records::subject($this->admin, 'MATH', 'Mathematics');
        $this->english = Records::subject($this->admin, 'ENG', 'English');
        $classes = app(ClassSubjects::class);
        $classes->assign($this->admin, $this->g10a, $this->math, $this->kollie, '2026-09-01', 'Timetable 2026/2027');
        $classes->assign($this->admin, $this->g10b, $this->math, $this->kollie, '2026-09-01', 'Timetable 2026/2027');
        $classes->assign($this->admin, $this->g10a, $this->english, $this->toe, '2026-09-01', 'Timetable 2026/2027');
        $classes->assign($this->admin, $this->g10b, $this->english, $this->toe, '2026-09-01', 'Timetable 2026/2027');
        $tt = app(Timetable::class);
        $this->p1 = $tt->addSlot($this->admin, $this->g10a->academic_year_id, 1, '08:00', '08:45', 'Period 1', false);
        $this->p2 = $tt->addSlot($this->admin, $this->g10a->academic_year_id, 1, '08:45', '09:30', 'Period 2', false);
        $this->recess = $tt->addSlot($this->admin, $this->g10a->academic_year_id, 1, '10:15', '10:30', 'Recess', true);
        $this->lab = $tt->addRoom($this->admin, 'Science lab', 40);
    });
});

test('AC3: lessons are placed in periods; a week can be copied from Monday', function () {
    Identities::in($this->school, function () {
        $tt = app(Timetable::class);
        $tt->place($this->admin, $this->p1, $this->g10a, $this->math, $this->kollie, $this->lab);
        $tt->place($this->admin, $this->p1, $this->g10b, $this->english, $this->toe, null);
        $tt->place($this->admin, $this->p2, $this->g10a, $this->english, $this->toe, $this->lab);

        $copied = $tt->copyDay($this->admin, $this->g10a->academic_year_id, 1, [2, 3, 4, 5]);
        $grid = $tt->grid($this->g10a->academic_year_id, sectionId: $this->g10a->id);

        expect($copied)->toBe(12)
            ->and($grid['lessons'])->toHaveCount(2)
            ->and(app(Workload::class)->periodsPerWeek($this->kollie->id, $this->g10a->academic_year_id))->toBe(1);
    });
});

test('AC3: class, teacher and room clashes are refused with a plain explanation', function () {
    Identities::in($this->school, function () {
        $tt = app(Timetable::class);
        $tt->place($this->admin, $this->p1, $this->g10a, $this->math, $this->kollie, $this->lab);

        $refusal = function (callable $place): string {
            try {
                $place();
            } catch (RecordRefused $e) {
                return $e->getMessage().' '.implode(' ', $e->errors);
            }

            return 'placed';
        };

        expect($refusal(fn () => $tt->place($this->admin, $this->p1, $this->g10a, $this->english, $this->toe, null)))->toStartWith('Class clash: Grade 10A')
            ->and($refusal(fn () => $tt->place($this->admin, $this->p1, $this->g10b, $this->math, $this->kollie, null)))->toStartWith('Teacher clash: Comfort Kollie')
            ->and($refusal(fn () => $tt->place($this->admin, $this->p1, $this->g10b, $this->english, $this->toe, $this->lab)))->toStartWith('Room clash: Science lab')
            ->and($refusal(fn () => $tt->place($this->admin, $this->recess, $this->g10b, $this->english, $this->toe, null)))->not->toBe('placed')
            // A teacher not assigned to the class and subject cannot be timetabled for it.
            ->and($refusal(fn () => $tt->place($this->admin, $this->p2, $this->g10b, $this->math, $this->toe, null)))->toContain('not the assigned teacher')
            ->and(TimetableEntry::query()->count())->toBe(1);
    });
});

test('AC3: simultaneous requests cannot double-book: the database refuses a second lesson of a class, teacher or room in a slot', function () {
    Identities::in($this->school, function () {
        $first = app(Timetable::class)->place($this->admin, $this->p1, $this->g10a, $this->math, $this->kollie, $this->lab);
        $copy = fn (array $changes) => $first->replicate()->forceFill($changes);

        // Written past the service (as a racing request would be after its own check), each clash hits a unique index.
        expect(fn () => $copy(['subject_id' => $this->english->id, 'staff_id' => $this->toe->id, 'room_id' => null])->save())->toThrow(UniqueConstraintViolationException::class)
            ->and(fn () => $copy(['class_section_id' => $this->g10b->id, 'room_id' => null])->save())->toThrow(UniqueConstraintViolationException::class)
            ->and(fn () => $copy(['class_section_id' => $this->g10b->id, 'staff_id' => $this->toe->id, 'subject_id' => $this->english->id])->save())->toThrow(UniqueConstraintViolationException::class);
    });
});

test('AC3: slots of one day never overlap, and periods belong to the open year only', function () {
    Identities::in($this->school, function () {
        expect(fn () => app(Timetable::class)->addSlot($this->admin, $this->g10a->academic_year_id, 1, '08:30', '09:00', 'Overlap', false))->toThrow(RecordRefused::class)
            ->and(app(Timetable::class)->addSlot($this->admin, $this->g10a->academic_year_id, 2, '08:30', '09:00', 'Tuesday early', false)->day_of_week)->toBe(2);

        // A closed year is history: no slot is added, copied or removed (code review C17-15).
        $year = AcademicYear::query()->findOrFail($this->g10a->academic_year_id);
        $slot = TimetableSlot::query()->where('academic_year_id', $year->id)->where('day_of_week', 2)->firstOrFail();
        $year->forceFill(['status' => AcademicYearStatus::Closed])->save();
        expect(fn () => app(Timetable::class)->addSlot($this->admin, $year->id, 3, '08:00', '08:45', 'Closed year', false))->toThrow(RecordRefused::class, 'closed')
            ->and(fn () => app(Timetable::class)->copyDay($this->admin, $year->id, 1, [3, 4]))->toThrow(RecordRefused::class, 'closed')
            ->and(fn () => app(Timetable::class)->removeSlot($this->admin, $slot))->toThrow(RecordRefused::class, 'closed')
            ->and(TimetableSlot::query()->where('academic_year_id', $year->id)->whereIn('day_of_week', [3, 4])->count())->toBe(0);
    });
});

test('AC3: a teacher sees their own timetable; only a holder of timetable.manage changes it', function () {
    Identities::in($this->school, function () {
        app(Timetable::class)->place($this->admin, $this->p1, $this->g10a, $this->math, $this->kollie, $this->lab);
        app(Timetable::class)->place($this->admin, $this->p2, $this->g10b, $this->english, $this->toe, null);

        Livewire::actingAs($this->kollieUser, 'school');
        Livewire::test(TimetablePage::class)->assertOk()->assertSee('Grade 10A')->assertSee('Mathematics')->assertDontSee('English');

        expect(fn () => app(Timetable::class)->place($this->kollieUser, $this->p2, $this->g10a, $this->math, $this->kollie, null))
            ->toThrow(AuthorizationException::class);
    });
});
