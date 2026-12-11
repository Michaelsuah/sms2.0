<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use App\Modules\AcademicCalendar\Actions\Curricula;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\FinalExamination;
use App\Modules\AcademicCalendar\Models\StructureLevel;
use App\Modules\AcademicCalendar\Models\StructureNode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The cross-module reference contract (§9.11.6, ACS-06; Prompt 15 task 7). Grade entry, grade sheets, examinations,
 * semester and yearly results, report cards, promotion, attendance, academic reports and analytics read the school's
 * structure ONLY through this class (and StructureLock / ReferencesAcademicStructure to record against it). They get
 * read-only references, never models, and never assume a fixed "semester 1" or "period 1": they ask for the periods
 * of a year and level, the examination of a node, and so on (enforced by tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php).
 *
 * Everything reads the RESOLVED school's database only. Finance may use periods() only where a school's billing
 * configuration needs per-period items (§9.11.6).
 */
final class AcademicCalendar
{
    public function __construct(private readonly StructureLock $lock) {}

    public function year(string $yearId): ?YearRef
    {
        $year = AcademicYear::query()->find($yearId);

        return $year === null ? null : $this->yearRef($year);
    }

    /**
     * Locks the year's row until the caller's transaction ends, for other modules that serialise per-year writes on it
     * (timetable slots, ADR 0022 §5). Call it inside a tenant transaction. Null when the year does not exist.
     */
    public function lockYear(string $yearId): ?YearRef
    {
        $year = AcademicYear::query()->whereKey($yearId)->lockForUpdate()->first();

        return $year === null ? null : $this->yearRef($year);
    }

    /**
     * Ids of the years that are not Closed, optionally only those whose last day is on or after $endingOnOrAfter.
     *
     * @return list<string>
     */
    public function openYearIds(?CarbonInterface $endingOnOrAfter = null): array
    {
        return AcademicYear::query()->where('status', '!=', AcademicYearStatus::Closed->value)
            ->when($endingOnOrAfter !== null, fn ($q) => $q->where('ends_on', '>=', $endingOnOrAfter?->toDateString()))
            ->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /** @return list<YearRef> years in use, earliest first */
    public function activeYears(): array
    {
        return AcademicYear::query()->where('status', AcademicYearStatus::Active)->orderBy('starts_on')->get()->map($this->yearRef(...))->all();
    }

    /** @return list<YearRef> every year, latest first */
    public function years(): array
    {
        return AcademicYear::query()->orderByDesc('starts_on')->get()->map($this->yearRef(...))->all();
    }

    /** @return array<string, string> year id => label, latest first (for choosers in other modules) */
    public function yearOptions(): array
    {
        return array_column(array_map(fn (YearRef $y) => ['id' => $y->id, 'label' => $y->label], $this->years()), 'label', 'id');
    }

    public function level(string $levelId): ?LevelRef
    {
        $level = AcademicLevel::query()->find($levelId);

        return $level === null ? null : $this->levelRef($level);
    }

    /** @return list<LevelRef> the school's levels in order; retired ones only when asked */
    public function levels(bool $includeRetired = false): array
    {
        return AcademicLevel::query()->when(! $includeRetired, fn ($q) => $q->whereNull('retired_at'))->orderBy('position')->get()
            ->map($this->levelRef(...))->all();
    }

    /** The year in use for a level, if any. */
    public function currentYearFor(string $levelId): ?YearRef
    {
        $year = AcademicYear::query()->where('status', AcademicYearStatus::Active)
            ->whereIn('id', DB::connection('tenant')->table('academic_structure_levels')->where('academic_level_id', $levelId)->select('academic_year_id'))
            ->orderByDesc('starts_on')->first();

        return $year === null ? null : $this->yearRef($year);
    }

    public function structureIdFor(string $yearId, string $levelId): ?string
    {
        $id = DB::connection('tenant')->table('academic_structure_levels')->where('academic_year_id', $yearId)->where('academic_level_id', $levelId)->value('academic_structure_id');

        return is_string($id) ? $id : null;
    }

    /**
     * The academic periods (deepest depth) of a level in a year, in order. Never includes an examination (§9.11.2).
     *
     * @return list<NodeRef>
     */
    public function periods(string $yearId, string $levelId): array
    {
        $structureId = $this->structureIdFor($yearId, $levelId);
        if ($structureId === null) {
            return [];
        }
        $deepest = StructureLevel::query()->where('academic_structure_id', $structureId)->max('depth');

        return $this->nodesAt($structureId, (int) $deepest);
    }

    /**
     * Parts at one depth (1 = top, e.g. Semesters) of a level's structure in a year.
     *
     * @return list<NodeRef>
     */
    public function nodesAtDepth(string $yearId, string $levelId, int $depth): array
    {
        $structureId = $this->structureIdFor($yearId, $levelId);

        return $structureId === null ? [] : $this->nodesAt($structureId, $depth);
    }

    /**
     * The dated top-level parts (depth 1, e.g. "Semester 1") of the school's Active years that contain $date, earliest
     * start first. Used by the SMS emergency allowance to find the current academic term (D-31, D18-1, Prompt 18). A
     * school with several structures in a year may return several; the caller picks the first.
     *
     * @return list<NodeRef>
     */
    public function topLevelPartsOn(CarbonInterface $date): array
    {
        $day = $date->toDateString();
        $structureIds = AcademicStructure::query()->whereIn('academic_year_id',
            AcademicYear::query()->where('status', AcademicYearStatus::Active)->select('id'))->pluck('id')->all();
        if ($structureIds === []) {
            return [];
        }

        $nodes = StructureNode::query()->with('depthLevel')->whereIn('academic_structure_id', $structureIds)
            ->whereHas('depthLevel', fn ($q) => $q->where('depth', 1))
            ->whereNotNull('starts_on')->whereNotNull('ends_on')->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)
            ->orderBy('starts_on')->orderBy('id')->get();

        return $nodes->map(fn (StructureNode $n) => $this->nodeRef($n, $this->maxDepth($n->academic_structure_id)))->all();
    }

    /** @return list<string> the school's labels per depth, e.g. ["Semester", "Period"] */
    public function depthLabels(string $yearId, string $levelId): array
    {
        $structureId = $this->structureIdFor($yearId, $levelId);

        return $structureId === null ? [] : StructureLevel::query()->where('academic_structure_id', $structureId)->orderBy('depth')->pluck('label')->map(fn ($l) => (string) $l)->all();
    }

    public function node(string $nodeId): ?NodeRef
    {
        $node = StructureNode::query()->with('depthLevel')->find($nodeId);

        return $node === null ? null : $this->nodeRef($node, $this->maxDepth($node->academic_structure_id));
    }

    /** @return list<NodeRef> */
    public function children(string $nodeId): array
    {
        $node = StructureNode::query()->find($nodeId);
        if ($node === null) {
            return [];
        }
        $max = $this->maxDepth($node->academic_structure_id);

        return StructureNode::query()->with('depthLevel')->where('parent_id', $nodeId)->orderBy('position')->get()->map(fn ($n) => $this->nodeRef($n, $max))->all();
    }

    /**
     * The periods inside a node (e.g. the periods of Semester 1), in order.
     *
     * @return list<NodeRef>
     */
    public function periodsWithin(string $nodeId): array
    {
        $node = StructureNode::query()->find($nodeId);
        if ($node === null) {
            return [];
        }
        $max = $this->maxDepth($node->academic_structure_id);
        $ids = [$nodeId];
        $periods = [];
        for ($i = 0; $i < 5 && $ids !== []; $i++) {
            $rows = StructureNode::query()->with('depthLevel')->whereIn('id', $ids)->get();
            foreach ($rows as $row) {
                if ($row->depthLevel->depth === $max) {
                    $periods[] = $this->nodeRef($row, $max);
                }
            }
            $ids = StructureNode::query()->whereIn('parent_id', $ids)->pluck('id')->all();
        }
        usort($periods, fn (NodeRef $a, NodeRef $b) => $a->sequence <=> $b->sequence);

        return $periods;
    }

    public function finalExaminationFor(string $nodeId): ?ExamRef
    {
        $exam = FinalExamination::query()->where('structure_node_id', $nodeId)->first();

        return $exam === null ? null : $this->examRef($exam);
    }

    public function finalExamination(string $examId): ?ExamRef
    {
        $exam = FinalExamination::query()->find($examId);

        return $exam === null ? null : $this->examRef($exam);
    }

    /** @return list<ExamRef> the final examinations of a level in a year, in structure order */
    public function finalExaminations(string $yearId, string $levelId): array
    {
        $structureId = $this->structureIdFor($yearId, $levelId);
        if ($structureId === null) {
            return [];
        }

        return FinalExamination::query()->select('final_examinations.*')->join('structure_nodes as n', 'n.id', '=', 'final_examinations.structure_node_id')
            ->where('final_examinations.academic_structure_id', $structureId)->orderBy('n.sequence')->get()->map($this->examRef(...))->all();
    }

    public function gradingModel(string $levelId): ?string
    {
        $level = AcademicLevel::query()->find($levelId);

        return $level?->grading_model->value;
    }

    /** @return list<array{subject_ref: string, name: string, status: string}> the curriculum in effect, or [] */
    public function curriculumSubjects(string $yearId, string $levelId): array
    {
        $year = AcademicYear::query()->find($yearId);
        $version = $year === null ? null : app(Curricula::class)->inEffect($levelId, $year);

        return $version === null ? [] : $version->subjects()->get()->map(fn ($s) => ['subject_ref' => $s->subject_ref, 'name' => $s->name, 'status' => $s->status->value])->all();
    }

    public function isLocked(string $structureId): bool
    {
        return $this->lock->isLocked($structureId);
    }

    /** @return list<NodeRef> */
    private function nodesAt(string $structureId, int $depth): array
    {
        $max = $this->maxDepth($structureId);

        return StructureNode::query()->with('depthLevel')->where('academic_structure_id', $structureId)
            ->whereHas('depthLevel', fn ($q) => $q->where('depth', $depth))->orderBy('sequence')->get()
            ->map(fn (StructureNode $n) => $this->nodeRef($n, $max))->all();
    }

    private function maxDepth(string $structureId): int
    {
        return (int) StructureLevel::query()->where('academic_structure_id', $structureId)->max('depth');
    }

    private function yearRef(AcademicYear $y): YearRef
    {
        return new YearRef($y->id, $y->label, $y->starts_on, $y->ends_on, $y->status->value);
    }

    private function levelRef(AcademicLevel $l): LevelRef
    {
        return new LevelRef($l->id, $l->name, $l->position, $l->retired_at !== null);
    }

    private function nodeRef(StructureNode $n, int $max): NodeRef
    {
        return new NodeRef($n->id, $n->academic_structure_id, $n->parent_id, $n->label, $n->depthLevel->label, $n->depthLevel->depth, $n->sequence,
            $n->depthLevel->depth === $max, $n->starts_on, $n->ends_on);
    }

    private function examRef(FinalExamination $e): ExamRef
    {
        return new ExamRef($e->id, $e->academic_structure_id, $e->structure_node_id, $e->label, $e->starts_on, $e->ends_on);
    }
}
