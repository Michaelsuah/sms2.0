<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Models\FinalExamination;
use App\Modules\AcademicCalendar\Models\StructureNode;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureExamples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// AC1 (ACS-01, ACS-02, ACS-03; §9.11.1, §9.11.2): structures are fully configurable (labels, depth, counts) per year
// and per level, and final examinations are a separate entity, never a period. Every §9.11.1 example is modelled.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-ac1');
    $this->admin = Academic::admin($this->school);
});

/** @return list<string> */
function p15Labels(array $refs): array
{
    return array_map(fn ($r) => $r->label, $refs);
}

test('§9.11.1 School A: 2 semesters, Periods 1–6, and a final examination per semester', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level], 'semester_periods');
        $api = app(AcademicCalendar::class);

        expect($api->depthLabels($year->id, $level->id))->toBe(['Semester', 'Period'])
            ->and(p15Labels($api->nodesAtDepth($year->id, $level->id, 1)))->toBe(['Semester 1', 'Semester 2'])
            ->and(p15Labels($api->periods($year->id, $level->id)))->toBe(['Period 1', 'Period 2', 'Period 3', 'Period 4', 'Period 5', 'Period 6'])
            ->and(p15Labels($api->finalExaminations($year->id, $level->id)))->toBe(['Semester 1 Final Examination', 'Semester 2 Final Examination']);
    });
});

test('§9.11.1 School B: 2 semesters with Quarters 1–4 and no final examinations', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin, 'jss');
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level], 'semester_quarters');
        $api = app(AcademicCalendar::class);

        expect($api->depthLabels($year->id, $level->id))->toBe(['Semester', 'Quarter'])
            ->and(p15Labels($api->periods($year->id, $level->id)))->toBe(['Quarter 1', 'Quarter 2', 'Quarter 3', 'Quarter 4'])
            ->and($api->finalExaminations($year->id, $level->id))->toBe([]);
    });
});

test('§9.11.1 terms only: one level, Terms 1–4', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin, 'primary');
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level], 'terms');
        $api = app(AcademicCalendar::class);

        expect($api->depthLabels($year->id, $level->id))->toBe(['Term'])
            ->and(p15Labels($api->periods($year->id, $level->id)))->toBe(['Term 1', 'Term 2', 'Term 3', 'Term 4'])
            ->and($api->nodesAtDepth($year->id, $level->id, 1)[0]->isPeriod)->toBeTrue();
    });
});

test('the school chooses its own words, depth and counts, including uneven counts', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin, 'tvet');
        $year = Academic::year($this->admin);
        $shape = StructureExamples::generate(['Trimester', 'Block', 'Unit'], [3, 2, 2], true, true);
        $shape['nodes'][2]['children'][] = ['id' => null, 'label' => 'Industrial attachment', 'starts_on' => null, 'ends_on' => null, 'final_exam' => null,
            'children' => [['id' => null, 'label' => 'Placement', 'starts_on' => null, 'ends_on' => null, 'final_exam' => null, 'children' => []]]];
        $structure = Academic::structure($this->admin, $year, [$level], $shape);
        $api = app(AcademicCalendar::class);
        $periods = $api->periods($year->id, $level->id);

        expect($api->depthLabels($year->id, $level->id))->toBe(['Trimester', 'Block', 'Unit'])
            ->and(StructureDefinition::fromStructure($structure)->countsPerDepth())->toBe([3, 7, 13])
            ->and(count($periods))->toBe(13)
            ->and($periods[12]->label)->toBe('Placement')
            ->and(count($api->finalExaminations($year->id, $level->id)))->toBe(3);
    });
});

test('one year holds different structures for different levels', function () {
    Identities::in($this->school, function () {
        $sss = Academic::level($this->admin, 'sss');
        $primary = Academic::level($this->admin, 'primary');
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$sss], 'semester_periods', 'Senior high');
        Academic::structure($this->admin, $year, [$primary], 'terms', 'Primary');
        $api = app(AcademicCalendar::class);

        expect($api->depthLabels($year->id, $sss->id))->toBe(['Semester', 'Period'])
            ->and($api->depthLabels($year->id, $primary->id))->toBe(['Term'])
            ->and($api->structureIdFor($year->id, $sss->id))->not->toBe($api->structureIdFor($year->id, $primary->id));
    });
});

test('a final examination is its own record attached to a grouping, never a period', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level], 'semester_periods');
        $api = app(AcademicCalendar::class);
        $periodIds = array_map(fn ($p) => $p->id, $api->periods($year->id, $level->id));
        $exams = $api->finalExaminations($year->id, $level->id);

        foreach ($exams as $exam) {
            expect($periodIds)->not->toContain($exam->id)
                ->and(StructureNode::query()->whereKey($exam->id)->exists())->toBeFalse()
                ->and($api->node($exam->nodeId)?->isPeriod)->toBeFalse()
                ->and($api->node($exam->id))->toBeNull();
        }
        expect(FinalExamination::query()->count())->toBe(2)
            ->and(StructureNode::query()->where('label', 'like', '%Examination%')->count())->toBe(0);
    });
});
