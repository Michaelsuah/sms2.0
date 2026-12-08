<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Livewire;

use App\Modules\AcademicCalendar\Actions\AcademicLevels;
use App\Modules\AcademicCalendar\Actions\Curricula;
use App\Modules\AcademicCalendar\Catalog\AcademicLevelCatalog;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\CurriculumVersion;
use App\Modules\AcademicCalendar\Models\GradingModel;
use App\Modules\AcademicCalendar\Models\SubjectStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Academic levels and curriculum versions (§10.3.2, §10.4.12, §22.1; ACS-07; Prompt 15 task 6). "No national
 * curriculum is built in": the school types its own subjects; no starter template exists yet, and none is ever
 * applied automatically.
 */
#[Layout('platform-admin::layout')]
#[Title('Levels and curriculum')]
final class LevelsPage extends Component
{
    use AcademicPage;

    public string $catalog_key = '';

    public string $name = '';

    public string $grading_model = '';

    /** Editing a level. */
    public string $edit_id = '';

    public string $edit_name = '';

    public string $edit_grading_model = '';

    /** Curriculum form. */
    public string $curriculum_id = '';

    public string $curriculum_level = '';

    public string $curriculum_year = '';

    public string $curriculum_name = '';

    public string $curriculum_notes = '';

    /** @var list<array{subject_ref: string, name: string, status: string}> */
    public array $subjects = [];

    public function updatedCatalogKey(): void
    {
        // Only an untouched grading choice is preset, and the name is never written from here: on a slow connection
        // this response can arrive after the person has typed or chosen, and must not overwrite what they entered.
        // An empty name takes the platform name when the level is added.
        $entry = AcademicLevelCatalog::all()[$this->catalog_key] ?? null;
        if ($entry !== null && $this->grading_model === '') {
            $this->grading_model = $entry['suggested_grading_model'];
        }
    }

    public function addLevel(AcademicLevels $levels): void
    {
        if ($this->attempt(fn () => $levels->add($this->user(), $this->catalog_key,
            trim($this->name) !== '' ? $this->name : (AcademicLevelCatalog::all()[$this->catalog_key]['name'] ?? ''), $this->grading_model), 'The level is added.')) {
            $this->reset(['catalog_key', 'name', 'grading_model']);
        }
    }

    public function editLevel(string $id): void
    {
        $this->requireWritable();
        $level = AcademicLevel::query()->findOrFail($id);
        $this->edit_id = $level->id;
        $this->edit_name = $level->name;
        $this->edit_grading_model = $level->grading_model->value;
    }

    public function updateLevel(AcademicLevels $levels): void
    {
        $level = AcademicLevel::query()->findOrFail($this->edit_id);
        if ($this->attempt(fn () => $levels->update($this->user(), $level, $this->edit_name, $this->edit_grading_model), 'The level is updated.')) {
            $this->reset(['edit_id', 'edit_name', 'edit_grading_model']);
        }
    }

    public function retireLevel(string $id, AcademicLevels $levels): void
    {
        $level = AcademicLevel::query()->findOrFail($id);
        $this->attempt(fn () => $levels->retire($this->user(), $level), 'The level is no longer offered. Its history is kept.');
    }

    public function restoreLevel(string $id, AcademicLevels $levels): void
    {
        $level = AcademicLevel::query()->findOrFail($id);
        $this->attempt(fn () => $levels->restore($this->user(), $level), 'The level is offered again.');
    }

    public function newCurriculum(string $levelId): void
    {
        $this->requireWritable();
        $level = AcademicLevel::query()->findOrFail($levelId);
        $this->reset(['curriculum_id', 'curriculum_year', 'curriculum_name', 'curriculum_notes']);
        $this->curriculum_level = $level->id;
        $this->subjects = [['subject_ref' => '', 'name' => '', 'status' => SubjectStatus::Core->value]];
    }

    public function editCurriculum(string $id): void
    {
        $this->requireWritable();
        $version = CurriculumVersion::query()->with('subjects')->findOrFail($id);
        $this->curriculum_id = $version->id;
        $this->curriculum_level = $version->academic_level_id;
        $this->curriculum_year = $version->effective_academic_year_id;
        $this->curriculum_name = $version->name;
        $this->curriculum_notes = (string) $version->notes;
        $this->subjects = $version->subjects->map(fn ($s) => ['subject_ref' => $s->subject_ref, 'name' => $s->name, 'status' => $s->status->value])->values()->all();
    }

    public function addSubjectRow(): void
    {
        $this->requireWritable();
        if (count($this->subjects) < Curricula::MAX_SUBJECTS) {
            $this->subjects[] = ['subject_ref' => '', 'name' => '', 'status' => SubjectStatus::Core->value];
        }
    }

    public function removeSubjectRow(int $index): void
    {
        $this->requireWritable();
        array_splice($this->subjects, $index, 1);
    }

    public function cancelCurriculum(): void
    {
        $this->requireWritable();
        $this->reset(['curriculum_id', 'curriculum_level', 'curriculum_year', 'curriculum_name', 'curriculum_notes', 'subjects']);
    }

    public function saveCurriculum(Curricula $curricula): void
    {
        $level = AcademicLevel::query()->findOrFail($this->curriculum_level);
        $ok = $this->attempt(function () use ($curricula, $level) {
            if ($this->curriculum_id !== '') {
                $curricula->update($this->user(), CurriculumVersion::query()->findOrFail($this->curriculum_id), $this->curriculum_name, $this->curriculum_notes, $this->subjects);
            } else {
                $year = AcademicYear::query()->find($this->curriculum_year);
                if ($year === null) {
                    $this->addError('curriculum_year', 'Choose the first year it applies to.');

                    return;
                }
                $curricula->create($this->user(), $level, $year, $this->curriculum_name, $this->curriculum_notes, $this->subjects);
            }
        });
        if ($ok && ! $this->getErrorBag()->has('curriculum_year')) {
            $this->cancelCurriculum();
            $this->notice = 'The curriculum is saved.';
        }
    }

    public function deleteCurriculum(string $id, Curricula $curricula): void
    {
        $version = CurriculumVersion::query()->findOrFail($id);
        $this->attempt(fn () => $curricula->delete($this->user(), $version), 'The curriculum version is removed.');
    }

    public function render(): View
    {
        return view('academic-calendar::levels', [
            'levels' => AcademicLevel::query()->with(['curricula' => fn ($q) => $q->with(['effectiveYear', 'subjects'])])->orderBy('position')->orderBy('name')->get(),
            'catalog' => AcademicLevelCatalog::options(),
            'gradingModels' => array_combine(array_column(GradingModel::cases(), 'value'), array_map(fn (GradingModel $m) => $m->label(), GradingModel::cases())),
            'statuses' => array_combine(array_column(SubjectStatus::cases(), 'value'), array_map(fn (SubjectStatus $m) => $m->label(), SubjectStatus::cases())),
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get(),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
