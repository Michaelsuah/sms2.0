<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Structure;

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Api\StructureReferences;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\FinalExamination;
use App\Modules\AcademicCalendar\Models\StructureLevel;
use App\Modules\AcademicCalendar\Models\StructureNode;

/**
 * Writes a StructureDefinition into the tables. Two modes (ADR 0020 §3–§4):
 *
 *  - replace(): for an EDITABLE structure (not locked, year not closed). Nothing references it yet, so the rows are
 *    rebuilt from the definition.
 *  - correct(): for a LOCKED structure, after maker-checker approval (§9.11.5). Rows are changed in place so every id
 *    that records use stays valid. Allowed: renaming depth labels, nodes and examinations; changing dates; adding a
 *    node or examination; removing one that no record uses. Never allowed: changing the number of depths (that is a
 *    different structure: configure it for a future year, §9.11.4) or moving a node to another parent.
 *
 * plan() checks a correction without writing, so a request is refused at once instead of after approval.
 */
final class StructureWriter
{
    public function __construct(private readonly StructureReferences $references) {}

    public function replace(AcademicStructure $structure, StructureDefinition $definition): void
    {
        FinalExamination::query()->where('academic_structure_id', $structure->id)->delete();
        // Children before parents (self-referencing foreign key).
        $nodes = StructureNode::query()->where('academic_structure_id', $structure->id)->get(['id', 'parent_id']);
        $depthOf = fn (string $id) => $this->depthOf($id, $nodes->pluck('parent_id', 'id')->all());
        foreach ($nodes->sortByDesc(fn ($n) => $depthOf($n->id)) as $node) {
            StructureNode::query()->whereKey($node->id)->delete();
        }
        StructureLevel::query()->where('academic_structure_id', $structure->id)->delete();

        $levels = [];
        foreach ($definition->levels as $i => $label) {
            $levels[$i] = StructureLevel::query()->create(['academic_structure_id' => $structure->id, 'depth' => $i + 1, 'label' => $label]);
        }
        $sequence = array_fill(0, count($levels), 0);
        $this->insertNodes($structure, $definition->nodes, $levels, null, 0, $sequence);
    }

    /**
     * Checks that $after is a valid correction of the structure as stored.
     *
     * @return array{removed_nodes: list<string>, removed_exams: list<string>}
     */
    public function plan(AcademicStructure $structure, StructureDefinition $after): array
    {
        $stored = StructureNode::query()->where('academic_structure_id', $structure->id)->get(['id', 'parent_id', 'structure_level_id']);
        $levelDepth = StructureLevel::query()->where('academic_structure_id', $structure->id)->pluck('depth', 'id')->all();
        $storedExams = FinalExamination::query()->where('academic_structure_id', $structure->id)->pluck('structure_node_id', 'id')->all();

        if ($after->depth() !== count($levelDepth)) {
            throw new AcademicRefused('A correction cannot change how many levels the structure has. Set up the new structure for a future academic year instead (§9.11.4).');
        }

        $seenNodes = [];
        $seenExams = [];
        $problems = [];
        $walk = function (array $nodes, ?string $parent, int $depth) use (&$walk, $stored, $levelDepth, $storedExams, &$seenNodes, &$seenExams, &$problems): void {
            foreach ($nodes as $n) {
                if ($n['id'] !== null) {
                    $row = $stored->firstWhere('id', $n['id']);
                    if ($row === null) {
                        $problems[] = '"'.$n['label'].'" is not part of this structure.';
                    } elseif ($row->parent_id !== $parent || ($levelDepth[$row->structure_level_id] ?? 0) !== $depth) {
                        $problems[] = '"'.$n['label'].'" cannot be moved to another place in the structure.';
                    }
                    $seenNodes[] = $n['id'];
                }
                if ($n['final_exam'] !== null && $n['final_exam']['id'] !== null) {
                    if (($storedExams[$n['final_exam']['id']] ?? null) !== $n['id']) {
                        $problems[] = 'The final examination "'.$n['final_exam']['label'].'" cannot be moved to another part.';
                    }
                    $seenExams[] = $n['final_exam']['id'];
                }
                $walk($n['children'], $n['id'], $depth + 1);
            }
        };
        $walk($after->nodes, null, 1);
        if (count($seenNodes) !== count(array_unique($seenNodes)) || count($seenExams) !== count(array_unique($seenExams))) {
            $problems[] = 'A part of the structure appears twice.';
        }
        if ($problems !== []) {
            throw AcademicRefused::invalid(array_values(array_unique($problems)));
        }

        $removedNodes = array_values(array_diff($stored->pluck('id')->all(), $seenNodes));
        $removedExams = array_values(array_diff(array_keys($storedExams), $seenExams));
        $used = $this->references->usedBy($removedNodes, $removedExams);
        if ($used !== []) {
            throw new AcademicRefused('A part you removed is already used by school records ('.implode(', ', array_map(fn ($t) => str_replace('_', ' ', $t), $used)).'). Records are never deleted, so that part must stay. You can rename it instead.');
        }

        return ['removed_nodes' => $removedNodes, 'removed_exams' => $removedExams];
    }

    /** Applies an approved correction in place (the caller holds the structure row lock and runs a transaction). */
    public function correct(AcademicStructure $structure, StructureDefinition $after): void
    {
        $plan = $this->plan($structure, $after);

        $levels = StructureLevel::query()->where('academic_structure_id', $structure->id)->orderBy('depth')->get()->values()->all();
        foreach ($after->levels as $i => $label) {
            $levels[$i]->forceFill(['label' => $label])->save();
        }

        FinalExamination::query()->whereIn('id', $plan['removed_exams'])->delete();
        $parents = StructureNode::query()->where('academic_structure_id', $structure->id)->pluck('parent_id', 'id')->all();
        $removed = $plan['removed_nodes'];
        usort($removed, fn ($a, $b) => $this->depthOf($b, $parents) <=> $this->depthOf($a, $parents));
        foreach ($removed as $id) {
            FinalExamination::query()->where('structure_node_id', $id)->delete();
            StructureNode::query()->whereKey($id)->delete();
        }

        $sequence = array_fill(0, count($levels), 0);
        $this->upsertNodes($structure, $after->nodes, $levels, null, 0, $sequence);
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<StructureLevel>|array<int, StructureLevel>  $levels
     * @param  array<int, int>  $sequence
     */
    private function insertNodes(AcademicStructure $structure, array $nodes, array $levels, ?string $parent, int $depth, array &$sequence): void
    {
        foreach ($nodes as $i => $n) {
            $sequence[$depth]++;
            $row = StructureNode::query()->create(['academic_structure_id' => $structure->id, 'structure_level_id' => $levels[$depth]->id, 'parent_id' => $parent,
                'position' => $i + 1, 'sequence' => $sequence[$depth], 'label' => $n['label'], 'starts_on' => $n['starts_on'], 'ends_on' => $n['ends_on']]);
            if ($n['final_exam'] !== null) {
                FinalExamination::query()->create(['academic_structure_id' => $structure->id, 'structure_node_id' => $row->id, 'label' => $n['final_exam']['label'],
                    'starts_on' => $n['final_exam']['starts_on'], 'ends_on' => $n['final_exam']['ends_on']]);
            }
            $this->insertNodes($structure, $n['children'], $levels, $row->id, $depth + 1, $sequence);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<int, StructureLevel>  $levels
     * @param  array<int, int>  $sequence
     */
    private function upsertNodes(AcademicStructure $structure, array $nodes, array $levels, ?string $parent, int $depth, array &$sequence): void
    {
        foreach ($nodes as $i => $n) {
            $sequence[$depth]++;
            $values = ['position' => $i + 1, 'sequence' => $sequence[$depth], 'label' => $n['label'], 'starts_on' => $n['starts_on'], 'ends_on' => $n['ends_on']];
            $row = $n['id'] !== null ? StructureNode::query()->findOrFail($n['id']) : new StructureNode([
                'academic_structure_id' => $structure->id, 'structure_level_id' => $levels[$depth]->id, 'parent_id' => $parent]);
            $row->fill($values)->save();

            $exam = FinalExamination::query()->where('structure_node_id', $row->id)->first();
            if ($n['final_exam'] === null) {
                $exam?->delete();
            } else {
                ($exam ?? new FinalExamination(['academic_structure_id' => $structure->id, 'structure_node_id' => $row->id]))
                    ->fill(['label' => $n['final_exam']['label'], 'starts_on' => $n['final_exam']['starts_on'], 'ends_on' => $n['final_exam']['ends_on']])->save();
            }
            $this->upsertNodes($structure, $n['children'], $levels, $row->id, $depth + 1, $sequence);
        }
    }

    /** @param array<string, string|null> $parents */
    private function depthOf(string $id, array $parents): int
    {
        $depth = 0;
        while (($parents[$id] ?? null) !== null && $depth < 10) {
            $id = (string) $parents[$id];
            $depth++;
        }

        return $depth;
    }
}
