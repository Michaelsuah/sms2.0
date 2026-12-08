<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Livewire;

use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Academic years and their structures (§9.11.1, §9.11.3; ACS-01, ACS-03; Prompt 15 tasks 2, 4, 9). Everything is
 * read from the resolved school; ids posted back are looked up in that school only.
 */
#[Layout('platform-admin::layout')]
#[Title('Academic years')]
final class YearsPage extends Component
{
    use AcademicPage;

    public string $label = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $close_reason = '';

    /** Form to add a structure to a year. */
    public string $structure_year = '';

    public string $structure_name = 'Main structure';

    /** @var array<int, string> */
    public array $structure_levels = [];

    /** Copy form. */
    public string $copy_source = '';

    public string $copy_target = '';

    public bool $concurrent = false;

    public function mount(SchoolSettings $settings): void
    {
        $this->concurrent = $settings->allowsConcurrentActiveYears();
    }

    public function createYear(AcademicYears $years): void
    {
        if ($this->attempt(fn () => $years->create($this->user(), $this->label, $this->starts_on, $this->ends_on), 'The year '.trim($this->label).' is created. Now add its structure.')) {
            $this->reset(['label', 'starts_on', 'ends_on']);
        }
    }

    public function activate(string $id, AcademicYears $years): void
    {
        $year = AcademicYear::query()->findOrFail($id);
        $this->attempt(fn () => $years->activate($this->user(), $year), 'The year '.$year->label.' is now in use.');
    }

    public function close(string $id, AcademicYears $years): void
    {
        $year = AcademicYear::query()->findOrFail($id);
        if ($this->attempt(fn () => $years->close($this->user(), $year, $this->close_reason), 'The year '.$year->label.' is closed.')) {
            $this->close_reason = '';
        }
    }

    public function deleteYear(string $id, AcademicYears $years): void
    {
        $year = AcademicYear::query()->findOrFail($id);
        $this->attempt(fn () => $years->delete($this->user(), $year), 'The year '.$year->label.' is deleted.');
    }

    public function addStructure(AcademicStructures $structures): void
    {
        $year = AcademicYear::query()->find($this->structure_year);
        if ($year === null) {
            $this->addError('structure_year', 'Choose a year.');

            return;
        }
        $created = null;
        if ($this->attempt(function () use ($structures, $year, &$created) {
            $created = $structures->create($this->user(), $year, $this->structure_name, array_values($this->structure_levels));
        })) {
            $this->redirectRoute('school.academic.structure', ['structure' => $created?->id]);
        }
    }

    public function copyStructure(AcademicStructures $structures): void
    {
        $source = AcademicStructure::query()->find($this->copy_source);
        $target = AcademicYear::query()->find($this->copy_target);
        if ($source === null || $target === null) {
            $this->addError('form', 'Choose the structure to copy and the year to copy it into.');

            return;
        }
        $copy = null;
        if ($this->attempt(function () use ($structures, $source, $target, &$copy) {
            $copy = $structures->copy($this->user(), $source, $target);
        })) {
            $this->redirectRoute('school.academic.structure', ['structure' => $copy?->id]);
        }
    }

    public function saveConcurrent(AcademicYears $years): void
    {
        $this->attempt(fn () => $years->setConcurrentActiveYears($this->user(), $this->concurrent),
            $this->concurrent ? 'Several years can now be in use at once (each level in one year only).' : 'Only one year can be in use at a time.');
    }

    public function render(): View
    {
        $years = AcademicYear::query()->with(['structures' => fn ($q) => $q->with('levels')->orderBy('name')])->orderByDesc('starts_on')->get();

        return view('academic-calendar::years', [
            'years' => $years,
            'levels' => AcademicLevel::query()->whereNull('retired_at')->orderBy('position')->orderBy('name')->pluck('name', 'id')->all(),
            'openYears' => $years->where('status', '!=', AcademicYearStatus::Closed)->pluck('label', 'id')->all(),
            'allStructures' => $years->flatMap(fn (AcademicYear $y) => $y->structures->mapWithKeys(fn (AcademicStructure $s) => [$s->id => $y->label.' — '.$s->name]))->all(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
