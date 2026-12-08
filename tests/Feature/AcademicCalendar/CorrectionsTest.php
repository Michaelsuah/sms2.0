<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\Permission;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\AcademicCalendar\AttendanceStub;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 (ACS-05; §9.11.5, §18.5, D-60 row 10): corrections of a locked structure.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-corr');
    $this->admin = Academic::admin($this->school);
    $this->principal = Academic::principal($this->school);
    [$this->structure, $this->firstPeriod] = Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $structure = Academic::structure($this->admin, $year, [$level]);
        app(AcademicYears::class)->activate($this->admin, $year);
        $period = app(AcademicCalendar::class)->periods($year->id, $level->id)[0];
        Academic::reference($period->id);

        return [$structure->refresh(), $period];
    });
});

/** The stored configuration with one change applied by $change. */
function p15Corrected(AcademicStructure $structure, Closure $change): StructureDefinition
{
    $config = StructureDefinition::fromStructure($structure)->toArray();
    $change($config);

    return StructureDefinition::fromArray($config);
}

test('a correction needs a second person; the requester can never approve it', function () {
    Identities::in($this->school, function () {
        $after = p15Corrected($this->structure, function (array &$c) {
            $c['nodes'][0]['children'][2]['label'] = 'Period 3 (corrected)';
        });
        $correction = app(StructureCorrections::class)->request($this->admin, $this->structure, $after, 'Period 3 was misnamed when set up');

        // The administrator also holds the approver permission here: the framework still refuses them as approver.
        $this->admin->roles()->first()?->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'academic.structure_correction_approve')->value('id')]);
        app(Permissions::class)->flush();
        expect(fn () => app(StructureCorrections::class)->approve($this->admin, $correction, 'Approving my own request'))->toThrow(AuthorizationException::class);
        expect(TenantAuditEvent::query()->where('action', 'approval.self_approval_refused')->exists())->toBeTrue()
            ->and($correction->refresh()->status)->toBe(CorrectionStatus::Pending)
            ->and($this->structure->refresh()->version)->toBe(1);
    });
});

test('an approved correction keeps the previous and new configuration, requester, approver, times and reason', function () {
    Identities::in($this->school, function () {
        $before = StructureDefinition::fromStructure($this->structure)->toArray();
        $after = p15Corrected($this->structure, function (array &$c) {
            $c['levels'][1] = 'Marking Period';
            $c['nodes'][1]['final_exam']['label'] = 'Second Semester Examination';
        });
        $correction = app(StructureCorrections::class)->request($this->admin, $this->structure, $after, 'Our school calls them marking periods');
        app(StructureCorrections::class)->approve($this->principal, $correction, 'Checked with the timetable');

        $correction->refresh();
        expect($correction->status)->toBe(CorrectionStatus::Applied)
            ->and($correction->before_config)->toEqual($before)
            ->and($correction->after_config)->toEqual($after->toArray())
            ->and($correction->requested_by)->toBe($this->admin->id)
            ->and($correction->decided_by)->toBe($this->principal->id)
            ->and($correction->requested_at)->not->toBeNull()->and($correction->decided_at)->not->toBeNull()
            ->and($correction->reason)->toBe('Our school calls them marking periods')
            ->and($correction->decision_reason)->toBe('Checked with the timetable')
            ->and($correction->approval()->first()?->status)->toBe(ApprovalStatus::Approved)
            ->and($correction->approval()->first()?->executed_at)->not->toBeNull()
            ->and($this->structure->refresh()->version)->toBe(2)
            ->and(app(AcademicCalendar::class)->node($this->firstPeriod->id)?->depthLabel)->toBe('Marking Period');

        $audit = TenantAuditEvent::query()->where('action', 'academic.structure_corrected')->firstOrFail();
        expect($audit->before)->toEqual($before)->and($audit->reason)->toBe('Our school calls them marking periods');
    });
});

test('records keep pointing at the same parts after a correction', function () {
    Identities::in($this->school, function () {
        $after = p15Corrected($this->structure, function (array &$c) {
            $c['nodes'][0]['children'][0]['label'] = 'First Period';
        });
        $correction = app(StructureCorrections::class)->request($this->admin, $this->structure, $after, 'Rename the first period please');
        app(StructureCorrections::class)->approve($this->principal, $correction, 'Fine by me');

        $row = AttendanceStub::query()->firstOrFail();
        expect(app(AcademicCalendar::class)->node((string) $row->structure_node_id)?->label)->toBe('First Period');
    });
});

test('a correction cannot change the number of levels, move a part, or remove a part that records use', function () {
    Identities::in($this->school, function () {
        $corrections = app(StructureCorrections::class);
        $flat = StructureDefinition::fromArray(['levels' => ['Term'], 'nodes' => [['label' => 'Term 1']]]);
        expect(fn () => $corrections->request($this->admin, $this->structure, $flat, 'Switch to terms this year'))
            ->toThrow(AcademicRefused::class, 'how many levels');

        $removed = p15Corrected($this->structure, function (array &$c) {
            array_shift($c['nodes'][0]['children']);
        });
        expect(fn () => $corrections->request($this->admin, $this->structure, $removed, 'Period 1 was created by mistake'))
            ->toThrow(AcademicRefused::class, 'already used by school records');

        $moved = p15Corrected($this->structure, function (array &$c) {
            $c['nodes'][1]['children'][] = array_pop($c['nodes'][0]['children']);
        });
        expect(fn () => $corrections->request($this->admin, $this->structure, $moved, 'Move period 3 to semester 2'))
            ->toThrow(AcademicRefused::class, 'cannot be moved');
    });
});

test('an unused part can be removed and a new part added by correction', function () {
    Identities::in($this->school, function () {
        $after = p15Corrected($this->structure, function (array &$c) {
            array_pop($c['nodes'][1]['children']);
            $c['nodes'][1]['children'][] = ['id' => null, 'label' => 'Period 6b', 'starts_on' => null, 'ends_on' => null, 'final_exam' => null, 'children' => []];
        });
        $correction = app(StructureCorrections::class)->request($this->admin, $this->structure, $after, 'Period 6 should be 6b');
        app(StructureCorrections::class)->approve($this->principal, $correction, 'Agreed');

        $year = $this->structure->year()->firstOrFail();
        $labels = array_map(fn ($p) => $p->label, app(AcademicCalendar::class)->periods($year->id, $this->structure->levels()->firstOrFail()->id));
        expect($labels)->toBe(['Period 1', 'Period 2', 'Period 3', 'Period 4', 'Period 5', 'Period 6b']);
    });
});

test('only one correction waits at a time; rejection and withdrawal change nothing', function () {
    Identities::in($this->school, function () {
        $corrections = app(StructureCorrections::class);
        $after = p15Corrected($this->structure, function (array &$c) {
            $c['nodes'][0]['label'] = 'First Semester';
        });
        $first = $corrections->request($this->admin, $this->structure, $after, 'Rename the first semester');
        expect(fn () => $corrections->request($this->admin, $this->structure, $after, 'Rename the first semester again'))->toThrow(AcademicRefused::class, 'already waiting');

        $corrections->reject($this->principal, $first, 'Keep the usual name');
        $second = $corrections->request($this->admin, $this->structure, $after, 'Rename the first semester, take two');
        $corrections->cancel($this->admin, $second, 'Changed my mind');

        expect($first->refresh()->status)->toBe(CorrectionStatus::Rejected)
            ->and($second->refresh()->status)->toBe(CorrectionStatus::Cancelled)
            ->and($this->structure->refresh()->version)->toBe(1)
            ->and(app(AcademicCalendar::class)->node($this->structure->nodes()->whereNull('parent_id')->orderBy('position')->value('id'))?->label)->toBe('Semester 1');
    });
});

test('an editable structure is not corrected but edited; a teacher cannot request or approve', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::in($this->school, function () use ($teacher) {
        $year = Academic::year($this->admin, '2027/2028', '2027-09-01', '2028-07-31');
        $draft = Academic::structure($this->admin, $year, [Academic::level($this->admin, 'jss')], 'terms');
        expect(fn () => app(StructureCorrections::class)->request($this->admin, $draft, StructureDefinition::fromStructure($draft), 'Not locked at all'))
            ->toThrow(AcademicRefused::class, 'not locked');

        $after = p15Corrected($this->structure, function (array &$c) {
            $c['nodes'][0]['label'] = 'S1';
        });
        expect(fn () => app(StructureCorrections::class)->request($teacher, $this->structure, $after, 'A teacher trying'))->toThrow(AuthorizationException::class);
        $c = app(StructureCorrections::class)->request($this->admin, $this->structure, $after, 'Shorter semester names');
        expect(fn () => app(StructureCorrections::class)->approve($teacher, $c, 'A teacher approving'))->toThrow(AuthorizationException::class);
    });
});
