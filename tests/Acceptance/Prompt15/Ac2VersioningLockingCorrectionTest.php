<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\StructureLocked;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureExamples;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// AC2 (ACS-04, ACS-05; §9.11.3, §9.11.4, §9.11.5, D-60 row 10): versioning per year, locking on the first referencing
// record, rejection of locked edits, and the maker-checker correction with full before/after audit.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-ac2');
    $this->admin = Academic::admin($this->school);
    $this->principal = Academic::principal($this->school);
});

test('changing the 2027/28 structure does not alter 2026/27', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $y26 = Academic::year($this->admin);
        $y27 = Academic::year($this->admin, '2027/2028', '2027-09-01', '2028-07-31');
        $s26 = Academic::structure($this->admin, $y26, [$level], 'semester_periods');
        $before = StructureDefinition::fromStructure($s26)->toArray();

        $s27 = app(AcademicStructures::class)->copy($this->admin, $s26, $y27);
        app(AcademicStructures::class)->build($this->admin, $s27, StructureExamples::definition('semester_quarters'));

        $api = app(AcademicCalendar::class);
        expect($s27->refresh()->copied_from_structure_id)->toBe($s26->id)
            ->and($api->depthLabels($y27->id, $level->id))->toBe(['Semester', 'Quarter'])
            ->and($api->depthLabels($y26->id, $level->id))->toBe(['Semester', 'Period'])
            ->and(StructureDefinition::fromStructure($s26->refresh())->toArray())->toBe($before)
            ->and($s26->version)->toBe(1);
    });
});

test('the first referencing record (test-only model) locks the structure', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        $api = app(AcademicCalendar::class);
        expect($api->isLocked($structure->id))->toBeFalse();

        Academic::reference($api->periods($year->id, $level->id)[0]->id);
        expect($api->isLocked($structure->id))->toBeTrue()
            ->and($structure->refresh()->lock_trigger_type)->toBe('test_reference_record');
    });
});

test('a record that points at a final examination also locks the structure', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(null, app(AcademicCalendar::class)->finalExaminations($year->id, $level->id)[0]->id);

        expect(app(AcademicCalendar::class)->isLocked($structure->id))->toBeTrue();
    });
});

test('an edit to a locked structure is rejected and changes nothing', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);
        $before = StructureDefinition::fromStructure($structure->refresh())->toArray();

        expect(fn () => app(AcademicStructures::class)->build($this->admin, $structure, StructureExamples::definition('terms')))->toThrow(StructureLocked::class)
            ->and(StructureDefinition::fromStructure($structure->refresh())->toArray())->toBe($before)
            ->and($structure->version)->toBe(1);
    });
});

test('a correction records before and after; the requester cannot approve it and a different person does', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);
        $structure->refresh();

        $before = StructureDefinition::fromStructure($structure)->toArray();
        $config = $before;
        $config['nodes'][0]['children'][1]['label'] = 'Period 2 (mid-term)';
        $after = StructureDefinition::fromArray($config);
        $corrections = app(StructureCorrections::class);
        $correction = $corrections->request($this->admin, $structure, $after, 'Period 2 holds the mid-term tests');

        expect(fn () => $corrections->approve($this->admin, $correction, 'Approving my own request'))->toThrow(AuthorizationException::class)
            ->and($correction->refresh()->status)->toBe(CorrectionStatus::Pending);

        $corrections->approve($this->principal, $correction, 'Agreed at the staff meeting');
        $correction->refresh();
        expect($correction->status)->toBe(CorrectionStatus::Applied)
            ->and($correction->requested_by)->not->toBe($correction->decided_by)
            ->and($correction->before_config)->toEqual($before)
            ->and($correction->after_config)->toEqual($after->toArray())
            ->and($structure->refresh()->version)->toBe(2);

        $audit = TenantAuditEvent::query()->where('action', 'academic.structure_corrected')->firstOrFail();
        expect($audit->before)->toEqual($before)->and($audit->after)->toEqual($after->toArray());
    });
});
