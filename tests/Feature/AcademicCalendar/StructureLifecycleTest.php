<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\StructureLock;
use App\Modules\AcademicCalendar\Api\StructureLocked;
use App\Modules\AcademicCalendar\Api\StructureNotUsable;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\StructureNode;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureExamples;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 (ACS-01, ACS-03, ACS-04; §9.11.1, §9.11.3, §9.11.4): building, activating, locking and the edit rules.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-life');
    $this->admin = Academic::admin($this->school);
});

test('a built structure is stored as levels, nodes in order and separate final examinations', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);

        $api = app(AcademicCalendar::class);
        expect($api->depthLabels($year->id, $level->id))->toBe(['Semester', 'Period'])
            ->and(array_map(fn ($p) => $p->label, $api->periods($year->id, $level->id)))->toBe(['Period 1', 'Period 2', 'Period 3', 'Period 4', 'Period 5', 'Period 6'])
            ->and(array_map(fn ($e) => $e->label, $api->finalExaminations($year->id, $level->id)))->toBe(['Semester 1 Final Examination', 'Semester 2 Final Examination'])
            ->and(StructureDefinition::fromStructure($structure)->countsPerDepth())->toBe([2, 6])
            ->and(SetupChecklistItem::query()->where('key', 'academic_structure')->value('status'))->toBe('done')
            ->and(TenantAuditEvent::query()->where('action', 'academic.structure_saved')->exists())->toBeTrue();
    });
});

test('the periods within a semester are found through the API, without fixed identifiers', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level]);
        $api = app(AcademicCalendar::class);
        $semester2 = $api->nodesAtDepth($year->id, $level->id, 1)[1];

        expect(array_map(fn ($p) => $p->label, $api->periodsWithin($semester2->id)))->toBe(['Period 4', 'Period 5', 'Period 6'])
            ->and($api->finalExaminationFor($semester2->id)?->label)->toBe('Semester 2 Final Examination')
            ->and($semester2->isPeriod)->toBeFalse();
    });
});

test('a year starts only with a complete structure and only one year is in use unless the school allows more', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $y1 = Academic::year($this->admin);
        expect(fn () => app(AcademicYears::class)->activate($this->admin, $y1))->toThrow(AcademicRefused::class, 'at least one structure');

        Academic::structure($this->admin, $y1, [$level]);
        app(AcademicYears::class)->activate($this->admin, $y1);
        expect($y1->refresh()->status)->toBe(AcademicYearStatus::Active);

        $other = Academic::level($this->admin, 'tvet');
        $y2 = Academic::year($this->admin, 'TVET 2026', '2026-10-01', '2027-09-30');
        Academic::structure($this->admin, $y2, [$other], 'terms');
        expect(fn () => app(AcademicYears::class)->activate($this->admin, $y2))->toThrow(AcademicRefused::class, 'one academic year at a time');

        app(AcademicYears::class)->setConcurrentActiveYears($this->admin, true);
        app(AcademicYears::class)->activate($this->admin, $y2);
        expect($y2->refresh()->status)->toBe(AcademicYearStatus::Active);
    });
});

test('a level is in at most one structure per year', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        Academic::structure($this->admin, $year, [$level]);

        expect(fn () => app(AcademicStructures::class)->create($this->admin, $year, 'Second', [$level->id]))
            ->toThrow(AcademicRefused::class, 'only one structure in a year');
    });
});

test('the first referencing record locks the structure once; records need a year in use', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        $period = app(AcademicCalendar::class)->periods($year->id, $level->id)[0];

        expect(fn () => Academic::reference($period->id))->toThrow(StructureNotUsable::class);
        expect($structure->refresh()->locked_at)->toBeNull();

        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference($period->id);
        Academic::reference($period->id);

        expect($structure->refresh()->locked_at)->not->toBeNull()
            ->and($structure->lock_trigger_type)->toBe('test_reference_record')
            ->and(TenantAuditEvent::query()->where('action', 'academic.structure_locked')->count())->toBe(1);
    });
});

test('a locked structure rejects every edit: build, levels and delete', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);
        $before = StructureDefinition::fromStructure($structure)->toArray();

        $structures = app(AcademicStructures::class);
        expect(fn () => $structures->build($this->admin, $structure, StructureExamples::definition('semester_quarters')))->toThrow(StructureLocked::class)
            ->and(fn () => $structures->setLevels($this->admin, $structure, []))->toThrow(StructureLocked::class)
            ->and(fn () => $structures->delete($this->admin, $structure))->toThrow(StructureLocked::class)
            ->and(fn () => app(StructureLock::class)->assertEditable($structure))->toThrow(StructureLocked::class)
            ->and(StructureDefinition::fromStructure($structure->refresh())->toArray())->toBe($before);
    });
});

test('a closed year is read-only even without records', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        app(AcademicYears::class)->close($this->admin, $year, 'Year completed');

        expect(fn () => app(AcademicStructures::class)->build($this->admin, $structure, StructureExamples::definition('terms')))
            ->toThrow(StructureLocked::class, 'closed');
    });
});

test('dates must fit the year, the parent and the order of siblings', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = app(AcademicStructures::class)->create($this->admin, $year, 'Main', [$level->id]);
        $shape = StructureExamples::generate(['Term'], [2], true, false);
        $shape['nodes'][0]['starts_on'] = '2026-08-01';
        $shape['nodes'][1]['starts_on'] = '2026-10-01';
        $shape['nodes'][0]['ends_on'] = '2026-12-01';

        expect(fn () => app(AcademicStructures::class)->build($this->admin, $structure, StructureDefinition::fromArray($shape)))
            ->toThrow(AcademicRefused::class);
        try {
            app(AcademicStructures::class)->build($this->admin, $structure, StructureDefinition::fromArray($shape));
        } catch (AcademicRefused $e) {
            expect(implode(' ', $e->errors))->toContain('outside the academic year')->toContain('before the part before it has ended');
        }
    });
});

test('only school staff of this school with the permission can change the academic set-up', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::in($this->school, function () use ($teacher) {
        expect(fn () => Academic::level($teacher))->toThrow(AuthorizationException::class)
            ->and(fn () => Academic::year($teacher))->toThrow(AuthorizationException::class)
            ->and(AcademicStructure::query()->count())->toBe(0)
            ->and(StructureNode::query()->count())->toBe(0);
    });
});
