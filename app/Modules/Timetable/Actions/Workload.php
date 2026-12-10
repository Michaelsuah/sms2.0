<?php

declare(strict_types=1);

namespace App\Modules\Timetable\Actions;

use App\Modules\ClassSponsors\Models\SponsorType;
use Illuminate\Support\Facades\DB;

/**
 * Teacher workload counts (§10.10 "Workload: periods per week from the timetable; number of classes, subjects and
 * students; sponsor duties"; CLS-03 "source for … teacher workload"). The feed for the HR workload report and its
 * school-set threshold warnings, which come in Prompt 25. Counts only; nothing is judged here.
 */
final class Workload
{
    /**
     * @return array<string, array{periods: int, classes: int, subjects: int, students: int, sponsorships: int, assistant_sponsorships: int}>
     *                                                                                                                                        by staff id
     */
    public function forYear(string $yearId): array
    {
        $db = DB::connection('tenant');
        $out = [];
        $blank = ['periods' => 0, 'classes' => 0, 'subjects' => 0, 'students' => 0, 'sponsorships' => 0, 'assistant_sponsorships' => 0];

        foreach ($db->table('timetable_entries')->where('academic_year_id', $yearId)->selectRaw('staff_id, COUNT(*) AS n')->groupBy('staff_id')->get() as $row) {
            $out[$row->staff_id] = ['periods' => (int) $row->n] + ($out[$row->staff_id] ?? $blank);
        }
        $assignments = $db->table('class_subject_assignments')->where('academic_year_id', $yearId)->whereNull('effective_to')
            ->get(['staff_id', 'class_section_id', 'subject_id']);
        foreach ($assignments->groupBy('staff_id') as $staffId => $rows) {
            $sections = $rows->pluck('class_section_id')->unique()->values()->all();
            $out[$staffId] = ['classes' => count($sections), 'subjects' => $rows->pluck('subject_id')->unique()->count(),
                'students' => $db->table('enrollments')->whereIn('class_section_id', $sections)->whereNull('effective_to')->distinct()->count('student_id'),
            ] + ($out[$staffId] ?? $blank);
        }
        foreach ($db->table('class_sponsor_assignments')->where('academic_year_id', $yearId)->whereNull('effective_to')
            ->selectRaw('staff_id, type, COUNT(*) AS n')->groupBy('staff_id', 'type')->get() as $row) {
            $key = $row->type === SponsorType::Primary->value ? 'sponsorships' : 'assistant_sponsorships';
            $out[$row->staff_id] = [$key => (int) $row->n] + ($out[$row->staff_id] ?? $blank);
        }

        return $out;
    }

    /** Periods per week of one teacher. */
    public function periodsPerWeek(string $staffId, string $yearId): int
    {
        return DB::connection('tenant')->table('timetable_entries')->where('academic_year_id', $yearId)->where('staff_id', $staffId)->count();
    }
}
