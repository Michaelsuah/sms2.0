<?php

declare(strict_types=1);

namespace App\Modules\Classes\Livewire;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Classes\Actions\ClassRecords;
use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Class levels (with graduating classes) and the class sections of each academic year (§10.3; CLS-01). classes.manage. */
#[Layout('platform-admin::layout')]
#[Title('Classes')]
final class ClassesPage extends Component
{
    use RecordsPage;

    public string $year = '';

    public string $academic_level_id = '';

    public string $level_name = '';

    public bool $graduating = false;

    public string $edit_level = '';

    public string $edit_level_name = '';

    public bool $edit_graduating = false;

    public string $edit_position = '0';

    public string $class_level_id = '';

    public string $section_name = '';

    public string $capacity = '';

    public string $edit_section = '';

    public string $edit_section_name = '';

    public string $edit_capacity = '';

    protected function pagePermission(): string
    {
        return Authority::CLASSES;
    }

    public function mount(): void
    {
        $this->year = $this->defaultYearId();
    }

    public function addLevel(ClassRecords $records): void
    {
        if ($this->attempt(fn () => $records->addLevel($this->user(), $this->academic_level_id, $this->level_name, $this->graduating), 'The class level is added.')) {
            $this->reset(['academic_level_id', 'level_name', 'graduating']);
        }
    }

    public function editLevel(string $id): void
    {
        $this->requireWritable();
        $level = ClassLevel::query()->findOrFail($id);
        [$this->edit_level, $this->edit_level_name, $this->edit_graduating, $this->edit_position] = [$level->id, $level->name, $level->is_graduating, (string) $level->position];
    }

    public function updateLevel(ClassRecords $records): void
    {
        if ($this->attempt(fn () => $records->updateLevel($this->user(), ClassLevel::query()->findOrFail($this->edit_level), $this->edit_level_name, $this->edit_graduating, (int) $this->edit_position), 'The class level is saved.')) {
            $this->reset(['edit_level', 'edit_level_name', 'edit_graduating', 'edit_position']);
        }
    }

    public function retireLevel(string $id, bool $retired, ClassRecords $records): void
    {
        $this->attempt(fn () => $records->retireLevel($this->user(), ClassLevel::query()->findOrFail($id), $retired), $retired ? 'The class level is no longer offered.' : 'The class level is offered again.');
    }

    public function addSection(ClassRecords $records): void
    {
        $ok = $this->attempt(fn () => $records->addSection($this->user(), $this->year, ClassLevel::query()->findOrFail($this->class_level_id),
            $this->section_name, $this->capacity === '' ? null : (int) $this->capacity), 'The class is added.');
        if ($ok) {
            $this->reset(['section_name', 'capacity']);
        }
    }

    public function editSection(string $id): void
    {
        $this->requireWritable();
        $s = ClassSection::query()->findOrFail($id);
        [$this->edit_section, $this->edit_section_name, $this->edit_capacity] = [$s->id, $s->name, (string) $s->capacity];
    }

    public function updateSection(ClassRecords $records): void
    {
        if ($this->attempt(fn () => $records->updateSection($this->user(), ClassSection::query()->findOrFail($this->edit_section), $this->edit_section_name,
            $this->edit_capacity === '' ? null : (int) $this->edit_capacity), 'The class is saved.')) {
            $this->reset(['edit_section', 'edit_section_name', 'edit_capacity']);
        }
    }

    public function removeSection(string $id, ClassRecords $records): void
    {
        $this->attempt(fn () => $records->removeSection($this->user(), ClassSection::query()->findOrFail($id)), 'The class is removed.');
    }

    public function render(): View
    {
        $levels = ClassLevel::query()->orderBy('position')->orderBy('name')->get();

        return view('school-records::classes', [
            'years' => $this->years(),
            'levels' => $levels,
            // Every level, retired ones too, to name the class levels mapped to them; only offered ones to choose from.
            'levelNames' => collect(app(AcademicCalendar::class)->levels(true))->mapWithKeys(fn ($l) => [$l->id => $l->name])->all(),
            'academicLevels' => collect(app(AcademicCalendar::class)->levels())->mapWithKeys(fn ($l) => [$l->id => $l->name])->all(),
            'sections' => $this->year === '' ? collect() : ClassSection::query()->where('academic_year_id', $this->year)->with('level')->get()
                ->sortBy([fn ($a, $b) => $a->level->position <=> $b->level->position, fn ($a, $b) => strnatcmp($a->name, $b->name)]),
            'counts' => $this->year === '' ? [] : ClassRecords::enrolmentCounts($this->year),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
