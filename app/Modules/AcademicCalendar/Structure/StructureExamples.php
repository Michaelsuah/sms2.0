<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Structure;

/**
 * The three structures shown in §9.11.1 (and the final examinations of §9.11.2), offered as STARTING POINTS in the
 * builder and used by tests and demos. They are examples from the architecture document, never a default: a school
 * picks one, changes anything, or starts blank (no hardcoded hierarchy, ACS-01). No dates are included.
 */
final class StructureExamples
{
    /** @return array<string, array{title: string, description: string, levels: list<string>, counts: list<int>, continuous: bool, exams: bool}> */
    public static function all(): array
    {
        return [
            'semester_periods' => ['title' => 'Semesters with periods (School A)', 'description' => '2 semesters, Periods 1–6 (3 in each semester), and a final examination for each semester.',
                'levels' => ['Semester', 'Period'], 'counts' => [2, 3], 'continuous' => true, 'exams' => true],
            'semester_quarters' => ['title' => 'Semesters with quarters (School B)', 'description' => '2 semesters, Quarters 1–4 (2 in each semester).',
                'levels' => ['Semester', 'Quarter'], 'counts' => [2, 2], 'continuous' => true, 'exams' => false],
            'terms' => ['title' => 'Terms only', 'description' => 'Terms 1–4, with no level above them.',
                'levels' => ['Term'], 'counts' => [4], 'continuous' => true, 'exams' => false],
        ];
    }

    public static function definition(string $key): StructureDefinition
    {
        $e = self::all()[$key] ?? throw new \InvalidArgumentException('Unknown example.');

        return StructureDefinition::fromArray(self::generate($e['levels'], $e['counts'], $e['continuous'], $e['exams']));
    }

    /**
     * Builds a tree from labels and a count per depth (count = instances under EACH parent). With $continuous, the
     * numbering of a depth runs on across parents (Period 4 is the first period of Semester 2, §9.11.2); otherwise
     * it restarts under each parent. $exams adds "<top node> Final Examination" to every top-level node, which the
     * school renames or removes in the next step.
     *
     * @param  array<int, string>  $levels
     * @param  array<int, int>  $counts
     * @return array{levels: list<string>, nodes: list<array<string, mixed>>}
     */
    public static function generate(array $levels, array $counts, bool $continuous, bool $exams): array
    {
        $numbers = array_fill(0, count($levels), 0);
        $build = function (int $depth) use (&$build, $levels, $counts, $continuous, &$numbers, $exams): array {
            $nodes = [];
            $n = max(1, min(StructureDefinition::MAX_SIBLINGS, (int) ($counts[$depth] ?? 1)));
            if (! $continuous) {
                $numbers[$depth] = 0;
            }
            for ($i = 0; $i < $n; $i++) {
                $numbers[$depth]++;
                $label = trim($levels[$depth]).' '.$numbers[$depth];
                $nodes[] = ['id' => null, 'label' => $label, 'starts_on' => null, 'ends_on' => null,
                    'final_exam' => $exams && $depth === 0 && count($levels) > 1 ? ['id' => null, 'label' => $label.' Final Examination', 'starts_on' => null, 'ends_on' => null] : null,
                    'children' => $depth + 1 < count($levels) ? $build($depth + 1) : []];
            }

            return $nodes;
        };

        return ['levels' => array_values($levels), 'nodes' => $levels === [] ? [] : $build(0)];
    }
}
