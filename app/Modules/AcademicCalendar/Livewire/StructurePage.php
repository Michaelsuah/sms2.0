<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Livewire;

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureExamples;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The guided structure builder (Prompt 15 task 9; §9.11.1, §9.11.2, §30.3 plain language). Four steps:
 *   1 Start      — an example from §9.11.1 (School A, School B, terms) or a blank start; the name of each level
 *   2 How many   — how many of each level under each parent; numbering; final examinations
 *   3 Names and dates — rename any part, set optional dates, add or remove parts and examinations
 *   4 Check and save  — a preview tree, then save
 * For a locked structure (or a closed year) the same screen prepares a CORRECTION request (§9.11.5) instead of
 * saving: steps 3–4, with the reason; another person approves it on the Corrections page.
 * The structure id is #[Locked] and looked up in the resolved school only.
 */
#[Layout('platform-admin::layout')]
#[Title('Academic structure')]
final class StructurePage extends Component
{
    use AcademicPage;

    #[Locked]
    public string $structureId = '';

    public int $step = 1;

    /** @var array<int, string> */
    public array $levels = ['Semester', 'Period'];

    /** @var list<int|string> */
    public array $counts = [2, 3];

    public bool $continuous = true;

    public bool $exams = true;

    /** @var list<array<string, mixed>> */
    public array $tree = [];

    public string $reason = '';

    /** @var array<int, string> */
    public array $structure_levels = [];

    public function mount(string $structure): void
    {
        $model = AcademicStructure::query()->findOrFail($structure);
        $this->structureId = $model->id;
        $this->structure_levels = $model->levels()->pluck('academic_levels.id')->all();
        if ($model->nodes()->exists()) {
            $definition = StructureDefinition::fromStructure($model);
            $this->levels = $definition->levels;
            $this->counts = $definition->countsPerDepth();
            $this->tree = $definition->nodes;
            $this->step = 4;
        }
    }

    public function useExample(string $key): void
    {
        $this->requireWritable();
        $examples = StructureExamples::all();
        if (! isset($examples[$key]) || $this->locked()) {
            return;
        }
        $this->levels = $examples[$key]['levels'];
        $this->counts = array_map(fn (int $c) => $c, $examples[$key]['counts']);
        $this->continuous = $examples[$key]['continuous'];
        $this->exams = $examples[$key]['exams'];
        $this->tree = [];
        $this->step = 2;
    }

    public function startBlank(): void
    {
        $this->requireWritable();
        if ($this->locked()) {
            return;
        }
        $this->levels = [''];
        $this->counts = [1];
        $this->tree = [];
        $this->step = 1;
    }

    public function addLevel(): void
    {
        $this->requireWritable();
        if (! $this->locked() && count($this->levels) < StructureDefinition::MAX_DEPTH) {
            $this->levels[] = '';
            $this->counts[] = 1;
        }
    }

    public function removeLevel(int $index): void
    {
        $this->requireWritable();
        if (! $this->locked() && count($this->levels) > 1 && isset($this->levels[$index])) {
            array_splice($this->levels, $index, 1);
            array_splice($this->counts, $index, 1);
        }
    }

    public function goTo(int $step): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $min = $this->locked() ? 3 : 1;
        if ($step === 2 && collect($this->levels)->contains(fn ($l) => trim((string) $l) === '')) {
            $this->addError('form', 'Give every level a name first (for example Semester or Period).');

            return;
        }
        if ($step === 3 && $this->tree === []) {
            $this->generate();
        }
        if ($step === 4 && ! $this->checkTree()) {
            return;
        }
        $this->step = max($min, min(4, $step));
    }

    /** Builds the list of parts from the counts (step 2 → 3). Replaces the current list. */
    public function generate(): void
    {
        $this->requireWritable();
        if ($this->locked()) {
            return;
        }
        $counts = array_map(fn ($c) => max(1, min(StructureDefinition::MAX_SIBLINGS, (int) $c)), $this->counts);
        $this->tree = StructureExamples::generate(array_map(fn ($l) => trim((string) $l), $this->levels), $counts, $this->continuous, $this->exams)['nodes'];
        $this->step = 3;
    }

    public function addPart(string $path = ''): void
    {
        $this->requireWritable();
        $depth = $path === '' ? 0 : count(explode('.', $path));
        if ($depth >= count($this->levels)) {
            return;
        }
        $siblings = $path === '' ? $this->tree : (data_get($this->tree, $this->dataPath($path).'.children') ?? []);
        $label = trim((string) $this->levels[$depth]).' '.(count($siblings) + 1);
        $node = ['id' => null, 'label' => $label, 'starts_on' => null, 'ends_on' => null, 'final_exam' => null, 'children' => []];
        // A new part above the last level needs at least one part inside it.
        $inner = &$node;
        for ($d = $depth + 1; $d < count($this->levels); $d++) {
            $inner['children'] = [['id' => null, 'label' => trim((string) $this->levels[$d]).' 1', 'starts_on' => null, 'ends_on' => null, 'final_exam' => null, 'children' => []]];
            $inner = &$inner['children'][0];
        }
        unset($inner);
        if ($path === '') {
            $this->tree[] = $node;
        } else {
            $children = data_get($this->tree, $this->dataPath($path).'.children') ?? [];
            $children[] = $node;
            data_set($this->tree, $this->dataPath($path).'.children', $children);
        }
    }

    public function removePart(string $path): void
    {
        $this->requireWritable();
        $parts = explode('.', $path);
        $index = (int) array_pop($parts);
        if ($parts === []) {
            array_splice($this->tree, $index, 1);
        } else {
            $parent = $this->dataPath(implode('.', $parts)).'.children';
            $children = data_get($this->tree, $parent) ?? [];
            array_splice($children, $index, 1);
            data_set($this->tree, $parent, $children);
        }
    }

    public function addExam(string $path): void
    {
        $this->requireWritable();
        $label = (string) data_get($this->tree, $this->dataPath($path).'.label');
        data_set($this->tree, $this->dataPath($path).'.final_exam', ['id' => null, 'label' => trim($label.' Final Examination'), 'starts_on' => null, 'ends_on' => null]);
    }

    public function removeExam(string $path): void
    {
        $this->requireWritable();
        data_set($this->tree, $this->dataPath($path).'.final_exam', null);
    }

    public function save(AcademicStructures $structures): void
    {
        $structure = $this->structure();
        $definition = $this->definitionOrErrors();
        if ($definition === null) {
            return;
        }
        $this->attempt(function () use ($structures, $structure, $definition) {
            if (array_values($this->structure_levels) !== $structure->levels()->pluck('academic_levels.id')->all()) {
                $structures->setLevels($this->user(), $structure, array_values($this->structure_levels));
            }
            $structures->build($this->user(), $structure, $definition);
        }, 'The structure is saved.');
    }

    public function requestCorrection(StructureCorrections $corrections): void
    {
        $structure = $this->structure();
        $definition = $this->definitionOrErrors();
        if ($definition === null) {
            return;
        }
        $created = null;
        if ($this->attempt(function () use ($corrections, $structure, $definition, &$created) {
            $created = $corrections->request($this->user(), $structure, $definition, $this->reason);
        })) {
            $this->reason = '';
            $this->notice = 'Correction '.$created?->reference.' is sent for approval. Nothing changes until another authorized person approves it.';
        }
    }

    public function render(StructureCorrections $corrections): View
    {
        $structure = $this->structure();
        $locked = $corrections->needsCorrection($structure);
        if ($locked && $this->step < 3) {
            $this->step = 3;
        }

        return view('academic-calendar::structure', [
            'structure' => $structure,
            'year' => $structure->year()->firstOrFail(),
            'locked' => $locked,
            'examples' => StructureExamples::all(),
            'levelOptions' => AcademicLevel::query()->whereNull('retired_at')->orderBy('position')->orderBy('name')->pluck('name', 'id')->all(),
            'pending' => StructureCorrectionRequest::query()->where('academic_structure_id', $structure->id)->where('status', CorrectionStatus::Pending)->first(),
            'writable' => $this->featureIsWritable(),
            'summary' => $this->summary(),
        ]);
    }

    private function structure(): AcademicStructure
    {
        return AcademicStructure::query()->findOrFail($this->structureId);
    }

    private function locked(): bool
    {
        return app(StructureCorrections::class)->needsCorrection($this->structure());
    }

    private function definitionOrErrors(): ?StructureDefinition
    {
        $this->resetErrorBag();
        try {
            return StructureDefinition::fromArray(['levels' => $this->levels, 'nodes' => $this->tree]);
        } catch (AcademicRefused $e) {
            foreach ($e->errors as $k => $m) {
                $this->addError($k, $m);
            }
            $this->addError('form', $e->getMessage());

            return null;
        }
    }

    private function checkTree(): bool
    {
        $definition = $this->definitionOrErrors();
        if ($definition === null) {
            return false;
        }
        try {
            $definition->checkDates($this->structure()->year()->firstOrFail());
        } catch (AcademicRefused $e) {
            foreach ($e->errors as $k => $m) {
                $this->addError($k, $m);
            }
            $this->addError('form', $e->getMessage());

            return false;
        }

        return true;
    }

    /** "2 Semesters, 6 Periods, 2 final examinations" for the preview. */
    private function summary(): string
    {
        try {
            $d = StructureDefinition::fromArray(['levels' => $this->levels, 'nodes' => $this->tree]);
        } catch (AcademicRefused) {
            return '';
        }
        $parts = [];
        foreach ($d->countsPerDepth() as $i => $n) {
            $parts[] = $n.' × '.$d->levels[$i];
        }
        $exams = $d->examCount();

        return implode(', ', $parts).($exams > 0 ? ', '.$exams.' final examination'.($exams === 1 ? '' : 's') : '');
    }

    /** "0.1" → "0.children.1" (a path of indexes into the tree). */
    private function dataPath(string $path): string
    {
        abort_unless(preg_match('/^\d{1,3}(\.\d{1,3}){0,3}$/', $path) === 1, 422);

        return implode('.children.', explode('.', $path));
    }
}
