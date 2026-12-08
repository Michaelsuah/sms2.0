<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicRefused;
use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Actions\Curricula;
use App\Modules\AcademicCalendar\Actions\StructureCorrections;
use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\StructureNotUsable;
use App\Modules\AcademicCalendar\Api\StructureReferences;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\SchoolConfig\Settings\SchoolConfiguration;
use App\Support\Audit\TenantAuditEvent;
use App\Support\Files\FileStore;
use App\Support\Files\TenantFileObject;
use App\Support\Security\SecurityAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\AcademicCalendar\AttendanceStub;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 independent reviews (docs/evidence/PROMPT_15/REVIEW_RESOLUTION.md): one regression test per fixed finding.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Academic::school('p15-review');
    $this->admin = Academic::admin($this->school);
    $this->principal = Academic::principal($this->school);
});

/** A year in use with a locked semester/period structure for one level. @return array{0: mixed, 1: mixed, 2: mixed} */
function p15Locked($test): array
{
    $level = Academic::level($test->admin);
    $year = Academic::year($test->admin);
    $structure = Academic::structure($test->admin, $year, [$level]);
    app(AcademicYears::class)->activate($test->admin, $year);
    Academic::reference(app(AcademicCalendar::class)->periods($year->id, $level->id)[0]->id);

    return [$level, $year, $structure->refresh()];
}

test('C15-1 / S15-1: when applying fails after the approval step, nothing is kept and the correction can still be decided', function () {
    Identities::in($this->school, function () {
        [$level, $year, $structure] = p15Locked($this);
        $config = StructureDefinition::fromStructure($structure)->toArray();
        $lastPeriod = array_pop($config['nodes'][1]['children']);
        $correction = app(StructureCorrections::class)->request($this->admin, $structure, StructureDefinition::fromArray($config), 'Period 6 was created by mistake');

        // A record lands on the part the correction removes, after the request and before the approval.
        Academic::reference($lastPeriod['id']);
        expect(fn () => app(StructureCorrections::class)->approve($this->principal, $correction, 'Looks right to me'))
            ->toThrow(AcademicRefused::class, 'already used by school records');

        expect($correction->refresh()->status)->toBe(CorrectionStatus::Pending)
            ->and($correction->approval()->firstOrFail()->status)->toBe(ApprovalStatus::Pending)
            ->and($correction->approval()->firstOrFail()->decisions()->count())->toBe(0)
            ->and($structure->refresh()->version)->toBe(1);

        // Not stuck: it can still be rejected, and a new correction can then be requested.
        app(StructureCorrections::class)->reject($this->principal, $correction, 'Period 6 is in use now');
        expect($correction->refresh()->status)->toBe(CorrectionStatus::Rejected)
            ->and($correction->approval()->firstOrFail()->status)->toBe(ApprovalStatus::Rejected);
    });
});

test('C15-1: the requester is still refused, and the refusal stays in the audit log', function () {
    Identities::in($this->school, function () {
        [, , $structure] = p15Locked($this);
        $config = StructureDefinition::fromStructure($structure)->toArray();
        $config['nodes'][0]['label'] = 'First Semester';
        $correction = app(StructureCorrections::class)->request($this->admin, $structure, StructureDefinition::fromArray($config), 'Use the long semester names');

        // The requester also holds the approver permission here, so only the framework's own rule can refuse them.
        $this->admin->roles()->first()?->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'academic.structure_correction_approve')->value('id')]);
        app(Permissions::class)->flush();
        expect(fn () => app(StructureCorrections::class)->reject($this->admin, $correction, 'Rejecting my own'))->toThrow(AuthorizationException::class);
        expect(TenantAuditEvent::query()->where('action', 'approval.self_approval_refused')->count())->toBe(1)
            ->and($correction->refresh()->status)->toBe(CorrectionStatus::Pending);
    });
});

test('C15-2: with several years in use, a level cannot be added to a second year in use', function () {
    Identities::in($this->school, function () {
        app(AcademicYears::class)->setConcurrentActiveYears($this->admin, true);
        $sss = Academic::level($this->admin, 'sss');
        $tvet = Academic::level($this->admin, 'tvet');
        $y1 = Academic::year($this->admin);
        $y2 = Academic::year($this->admin, 'TVET 2026', '2026-10-01', '2027-09-30');
        Academic::structure($this->admin, $y1, [$sss]);
        $s2 = Academic::structure($this->admin, $y2, [$tvet], 'terms');
        app(AcademicYears::class)->activate($this->admin, $y1);
        app(AcademicYears::class)->activate($this->admin, $y2);

        expect(fn () => app(AcademicStructures::class)->setLevels($this->admin, $s2, [$tvet->id, $sss->id]))
            ->toThrow(AcademicRefused::class, 'only one year in use')
            ->and(fn () => app(AcademicStructures::class)->create($this->admin, $y2, 'Senior', [$sss->id]))
            ->toThrow(AcademicRefused::class, 'only one year in use')
            ->and($s2->refresh()->levels()->pluck('academic_levels.id')->all())->toBe([$tvet->id]);
    });
});

test('C15-3: a record must point at parts of one structure, and moving it to another part is checked again', function () {
    Identities::in($this->school, function () {
        [$level, $year, $structure] = p15Locked($this);
        $draftLevel = Academic::level($this->admin, 'jss');
        $draft = Academic::year($this->admin, '2027/2028', '2027-09-01', '2028-07-31');
        Academic::structure($this->admin, $draft, [$draftLevel]);
        $api = app(AcademicCalendar::class);
        $period = $api->periods($year->id, $level->id)[1];
        $otherExam = $api->finalExaminations($draft->id, $draftLevel->id)[0];

        expect(fn () => Academic::reference($period->id, $otherExam->id))->toThrow(StructureNotUsable::class);

        $row = Academic::reference($period->id);
        $row->structure_node_id = $api->periods($draft->id, $draftLevel->id)[0]->id;
        expect(fn () => $row->save())->toThrow(StructureNotUsable::class);
        expect(AttendanceStub::query()->findOrFail($row->id)->structure_node_id)->toBe($period->id);
    });
});

test('C-2: a final examination on a period is refused on the server', function () {
    expect(fn () => StructureDefinition::fromArray(['levels' => ['Term'], 'nodes' => [
        ['label' => 'Term 1', 'final_exam' => ['label' => 'Term 1 Examination']]]]))
        ->toThrow(AcademicRefused::class)
        ->and(fn () => StructureDefinition::fromArray(['levels' => ['Semester', 'Period'], 'nodes' => [
            ['label' => 'Semester 1', 'children' => [['label' => 'Period 1', 'final_exam' => ['label' => 'Exam']]]]]]))
        ->toThrow(AcademicRefused::class);
});

test('S15-7: a record type cannot be registered again for another model; the same declaration is accepted', function () {
    Identities::in($this->school, function () {
        Academic::referencingTable();
        $refs = app(StructureReferences::class);
        $refs->register(AttendanceStub::structureRecordType(), AttendanceStub::class, 'structure_node_id', 'final_examination_id');
        expect(fn () => $refs->register(AttendanceStub::structureRecordType(), AttendanceStub::class, 'structure_node_id', null))->toThrow(LogicException::class);
    });
});

test('C15-12: what was requested in a correction never changes and the request is never deleted', function () {
    Identities::in($this->school, function () {
        [, , $structure] = p15Locked($this);
        $config = StructureDefinition::fromStructure($structure)->toArray();
        $config['levels'][1] = 'Marking Period';
        $correction = app(StructureCorrections::class)->request($this->admin, $structure, StructureDefinition::fromArray($config), 'Our school says marking period');

        $row = StructureCorrectionRequest::query()->findOrFail($correction->id);
        $row->after_config = ['levels' => ['Something else'], 'nodes' => []];
        expect(fn () => $row->save())->toThrow(LogicException::class)
            ->and(fn () => StructureCorrectionRequest::query()->findOrFail($correction->id)->delete())->toThrow(LogicException::class);
    });
});

test('S15-6: a curriculum version lists at most 100 subjects', function () {
    Identities::in($this->school, function () {
        $level = Academic::level($this->admin);
        $year = Academic::year($this->admin);
        $subjects = array_map(fn (int $i) => ['subject_ref' => 'S'.$i, 'name' => 'Subject '.$i, 'status' => 'core'], range(1, 101));
        expect(fn () => app(Curricula::class)->create($this->admin, $level, $year, 'Too many', null, $subjects))->toThrow(AcademicRefused::class, 'at most 100');
    });
});

test('S15-4: the logo is stored without metadata or appended data', function () {
    Identities::in($this->school, function () {
        $img = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        $tainted = $png.'GPS=6.3,-10.8 owner=someone';

        expect(app(SchoolConfiguration::class)->saveLogo($this->admin, $tainted, 'png'))->toBe([]);
        $file = TenantFileObject::query()->findOrFail(app(SchoolConfiguration::class)->branding()['logo_file_id']);
        $stored = app(FileStore::class)->contents($file);
        expect($stored)->not->toContain('GPS=')->and(getimagesizefromstring($stored)[0] ?? null)->toBe(32);
    });
});

test('S15-2: assigning a role that can approve D-60 operations raises a security alert', function () {
    $alerts = new class implements SecurityAlerts
    {
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $alerts);
    $second = Identities::schoolUser($this->school, [], []);

    Identities::in($this->school, function () use ($second) {
        app(RoleManager::class)->assignRole($this->admin, $second, Role::query()->where('key', 'principal')->firstOrFail(), 'Acting principal this term');
    });

    expect($alerts->raised)->toContain('authorization.privileged_role_assigned');
});
