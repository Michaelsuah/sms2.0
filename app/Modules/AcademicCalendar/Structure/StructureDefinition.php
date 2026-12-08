<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Structure;

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\FinalExamination;
use App\Modules\AcademicCalendar\Models\StructureNode;
use Carbon\CarbonImmutable;

/**
 * The whole configuration of one structure as data (§9.11.1, ADR 0020 §3): the label of each depth and the tree of
 * instances, each with an optional final examination (§9.11.2). Used by the builder, by copying to a new year, by
 * corrections (before/after, §9.11.5) and as the maker-checker payload. Nothing here is a fixed identifier: depth,
 * labels and counts are the school's.
 *
 *   ['levels' => ['Semester', 'Period'],
 *    'nodes'  => [['id' => ?string, 'label' => 'Semester 1', 'starts_on' => ?'Y-m-d', 'ends_on' => ?'Y-m-d',
 *                  'final_exam' => ?['id' => ?string, 'label' => ..., 'starts_on' => ?, 'ends_on' => ?],
 *                  'children' => [...]], ...]]
 *
 * Every node of a depth shallower than the last has children; the deepest nodes are the academic periods.
 * Limits (IMPL-REC, ADR 0020 §3): 1–4 depths, 1–24 instances under one parent, 300 instances in all.
 */
final readonly class StructureDefinition
{
    public const MAX_DEPTH = 4;

    public const MAX_SIBLINGS = 24;

    public const MAX_NODES = 300;

    /**
     * @param  list<string>  $levels
     * @param  list<array<string, mixed>>  $nodes  normalised tree
     */
    private function __construct(public array $levels, public array $nodes) {}

    /**
     * Parses and checks the shape. Dates are checked against a year by checkDates().
     *
     * @param  array<mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $problems = [];
        $levels = [];
        foreach (array_values(is_array($input['levels'] ?? null) ? $input['levels'] : []) as $i => $label) {
            $label = is_string($label) ? trim($label) : '';
            if ($label === '' || mb_strlen($label) > 40) {
                $problems[] = 'Give level '.($i + 1).' a name of 1 to 40 characters (for example Semester, Period or Term).';
            }
            $levels[] = $label;
        }
        if ($levels === [] || count($levels) > self::MAX_DEPTH) {
            $problems[] = 'A structure has between 1 and '.self::MAX_DEPTH.' levels.';
        }
        if (count(array_unique(array_map('mb_strtolower', $levels))) !== count($levels)) {
            $problems[] = 'Each level needs a different name.';
        }

        $count = 0;
        $nodes = self::parseNodes(is_array($input['nodes'] ?? null) ? array_values($input['nodes']) : [], 1, max(1, count($levels)), $levels, '', $problems, $count);
        if ($count > self::MAX_NODES) {
            $problems[] = 'A structure can have at most '.self::MAX_NODES.' parts in all.';
        }

        if ($problems !== []) {
            throw AcademicRefused::invalid(array_values(array_unique($problems)));
        }

        return new self($levels, $nodes);
    }

    /** No levels and no parts: used only to clear an unlocked structure before it is removed. */
    public static function empty(): self
    {
        return new self([], []);
    }

    /** The structure as stored, with ids, so a correction can say exactly what changes. */
    public static function fromStructure(AcademicStructure $structure): self
    {
        $levels = $structure->depthLevels()->pluck('label')->all();
        $nodes = $structure->nodes()->orderBy('position')->get();
        $exams = $structure->finalExaminations()->get()->keyBy('structure_node_id');
        $byParent = $nodes->groupBy(fn (StructureNode $n) => $n->parent_id ?? '');

        $build = function (string $parent) use (&$build, $byParent, $exams): array {
            return $byParent->get($parent, collect())->sortBy('position')->values()->map(function (StructureNode $n) use ($build, $exams) {
                $exam = $exams->get($n->id);

                return [
                    'id' => $n->id, 'label' => $n->label, 'starts_on' => $n->starts_on?->toDateString(), 'ends_on' => $n->ends_on?->toDateString(),
                    'final_exam' => $exam instanceof FinalExamination ? ['id' => $exam->id, 'label' => $exam->label,
                        'starts_on' => $exam->starts_on?->toDateString(), 'ends_on' => $exam->ends_on?->toDateString()] : null,
                    'children' => $build($n->id),
                ];
            })->all();
        };

        return new self(array_values(array_map('strval', $levels)), $build(''));
    }

    /** @return array{levels: list<string>, nodes: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return ['levels' => $this->levels, 'nodes' => $this->nodes];
    }

    /** The same shape without ids or dates: what copying to a new year keeps (§9.11.3: an independent new version). */
    public function withoutIdsAndDates(): self
    {
        $strip = function (array $nodes) use (&$strip): array {
            return array_map(fn (array $n) => ['id' => null, 'label' => $n['label'], 'starts_on' => null, 'ends_on' => null,
                'final_exam' => $n['final_exam'] === null ? null : ['id' => null, 'label' => $n['final_exam']['label'], 'starts_on' => null, 'ends_on' => null],
                'children' => $strip($n['children'])], $nodes);
        };

        return new self($this->levels, $strip($this->nodes));
    }

    public function depth(): int
    {
        return count($this->levels);
    }

    /** @return list<int> instances per depth, e.g. [2, 6] */
    public function countsPerDepth(): array
    {
        $counts = array_fill(0, $this->depth(), 0);
        $walk = function (array $nodes, int $d) use (&$walk, &$counts): void {
            foreach ($nodes as $n) {
                $counts[$d]++;
                $walk($n['children'], $d + 1);
            }
        };
        $walk($this->nodes, 0);

        return $counts;
    }

    public function examCount(): int
    {
        $count = 0;
        $walk = function (array $nodes) use (&$walk, &$count): void {
            foreach ($nodes as $n) {
                $count += $n['final_exam'] === null ? 0 : 1;
                $walk($n['children']);
            }
        };
        $walk($this->nodes);

        return $count;
    }

    /**
     * Dates are optional; when given they must sit inside the year, inside the parent, after the previous sibling,
     * and a final examination inside its node (or the year).
     */
    public function checkDates(AcademicYear $year): void
    {
        $problems = [];
        $this->checkNodeDates($this->nodes, $year->starts_on, $year->ends_on, 'the academic year', $problems);
        if ($problems !== []) {
            throw AcademicRefused::invalid(array_values(array_unique($problems)));
        }
    }

    /**
     * @param  list<mixed>  $raw
     * @param  list<string>  $levels
     * @param  list<string>  $problems
     * @return list<array<string, mixed>>
     */
    private static function parseNodes(array $raw, int $depth, int $maxDepth, array $levels, string $path, array &$problems, int &$count): array
    {
        $levelName = $levels[$depth - 1] ?? 'level '.$depth;
        $where = $path === '' ? '' : ' under '.$path;
        if ($raw === []) {
            $problems[] = $path === '' ? 'Add at least one '.$levelName.'.' : 'Add at least one '.$levelName.$where.'.';

            return [];
        }
        if (count($raw) > self::MAX_SIBLINGS) {
            $problems[] = 'At most '.self::MAX_SIBLINGS.' of '.$levelName.$where.'.';
        }

        $nodes = [];
        $seen = [];
        foreach ($raw as $i => $node) {
            $count++;
            $node = is_array($node) ? $node : [];
            $label = is_string($node['label'] ?? null) ? trim($node['label']) : '';
            $name = $label === '' ? $levelName.' '.($i + 1) : $label;
            if ($label === '' || mb_strlen($label) > 60) {
                $problems[] = 'Give '.$levelName.' '.($i + 1).$where.' a name of 1 to 60 characters.';
            }
            $key = mb_strtolower($label);
            if ($label !== '' && isset($seen[$key])) {
                $problems[] = 'Two parts'.$where.' are both called "'.$label.'". Give each a different name.';
            }
            $seen[$key] = true;

            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];
            if ($depth < $maxDepth) {
                $children = self::parseNodes($children, $depth + 1, $maxDepth, $levels, '"'.$name.'"', $problems, $count);
            } elseif ($children !== []) {
                $problems[] = '"'.$name.'" is a '.$levelName.', the last level: it cannot contain other parts.';
                $children = [];
            }

            $exam = null;
            if (is_array($node['final_exam'] ?? null)) {
                $examLabel = is_string($node['final_exam']['label'] ?? null) ? trim($node['final_exam']['label']) : '';
                if ($examLabel === '' || mb_strlen($examLabel) > 80) {
                    $problems[] = 'Give the final examination of "'.$name.'" a name of 1 to 80 characters.';
                }
                // §9.11.2: a final examination closes a grouping (Semester 1, for example), never a period. So it is
                // refused on the deepest depth, which also means a one-depth structure has none (ADR 0020 §3,
                // IMPL-REC; Q-145). Enforced here, not only by hiding the button (architecture review C-2).
                if ($depth >= $maxDepth) {
                    $problems[] = '"'.$name.'" is a period: a final examination belongs to a '.($levels[0] ?? 'part').' above the periods, not to a period.';
                }
                $exam = ['id' => self::id($node['final_exam']['id'] ?? null), 'label' => $examLabel,
                    'starts_on' => self::date($node['final_exam']['starts_on'] ?? null, 'the final examination of "'.$name.'"', $problems),
                    'ends_on' => self::date($node['final_exam']['ends_on'] ?? null, 'the final examination of "'.$name.'"', $problems)];
            }

            $nodes[] = [
                'id' => self::id($node['id'] ?? null), 'label' => $label,
                'starts_on' => self::date($node['starts_on'] ?? null, '"'.$name.'"', $problems),
                'ends_on' => self::date($node['ends_on'] ?? null, '"'.$name.'"', $problems),
                'final_exam' => $exam, 'children' => $children,
            ];
        }

        return $nodes;
    }

    private static function id(mixed $id): ?string
    {
        return is_string($id) && preg_match('/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/', $id) === 1 ? strtolower($id) : null;
    }

    /** @param list<string> $problems */
    private static function date(mixed $value, string $what, array &$problems): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            $problems[] = 'Enter the dates of '.$what.' as a calendar date.';

            return null;
        }

        return $value;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<string>  $problems
     */
    private function checkNodeDates(array $nodes, ?CarbonImmutable $from, ?CarbonImmutable $to, string $within, array &$problems): void
    {
        $previousEnd = null;
        foreach ($nodes as $node) {
            $start = $node['starts_on'] === null ? null : CarbonImmutable::parse($node['starts_on']);
            $end = $node['ends_on'] === null ? null : CarbonImmutable::parse($node['ends_on']);
            $name = '"'.$node['label'].'"';
            if ($start !== null && $end !== null && $end->lt($start)) {
                $problems[] = $name.' ends before it starts.';
            }
            foreach ([$start, $end] as $date) {
                if ($date !== null && (($from !== null && $date->lt($from)) || ($to !== null && $date->gt($to)))) {
                    $problems[] = $name.' has a date outside '.$within.'.';
                }
            }
            if ($start !== null && $previousEnd !== null && $start->lte($previousEnd)) {
                $problems[] = $name.' starts before the part before it has ended.';
            }
            $previousEnd = $end ?? $previousEnd;

            if ($node['final_exam'] !== null) {
                $exam = $node['final_exam'];
                $es = $exam['starts_on'] === null ? null : CarbonImmutable::parse($exam['starts_on']);
                $ee = $exam['ends_on'] === null ? null : CarbonImmutable::parse($exam['ends_on']);
                if ($es !== null && $ee !== null && $ee->lt($es)) {
                    $problems[] = 'The final examination of '.$name.' ends before it starts.';
                }
                foreach ([$es, $ee] as $date) {
                    if ($date !== null && ((($start ?? $from) !== null && $date->lt($start ?? $from)) || (($end ?? $to) !== null && $date->gt($end ?? $to)))) {
                        $problems[] = 'The final examination of '.$name.' has a date outside '.$name.'.';
                    }
                }
            }

            $this->checkNodeDates($node['children'], $start ?? $from, $end ?? $to, $name, $problems);
        }
    }
}
