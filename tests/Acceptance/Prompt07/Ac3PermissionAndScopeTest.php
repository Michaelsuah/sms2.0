<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Geo\GeoAssignment;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Models\Assignment;
use App\Modules\Authorization\Scope\AssignmentService;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\TenantAuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Authorization\FixedGeoAssignments;
use Tests\Fixtures\Authorization\Governance\SchoolStatisticsRepository;
use Tests\Fixtures\Authorization\GradeSheetPolicy;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// AC3 (§16.2, §10.3.1, §16.4, §8.6.4, AUZ-02, AUZ-03, AUZ-04): permission AND assignment/scope are both required on the
// server; new roles start empty (least privilege); governance queries are filtered by geographic scope.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Identities::school('ac3');
    // Since Prompt 08 the real feature gate is part of the policy (§8.7.3): the modules under test are released,
    // entitled and Active for this school, so the assertions below test permission and scope (N8-1). Before Prompt 08
    // a test-only allow-list of the fail-closed stub did this.
    Features::enable($this->school, 'grades', 'results', 'payroll');
    $this->admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
});

function inSchool($test, Closure $work): mixed
{
    return Identities::in($test->school, $work);
}

test('AC3: a subject teacher needs BOTH the permission and an active class-subject assignment', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $clerk = Identities::schoolUser($this->school, [], ['librarian' => null]);

    inSchool($this, function () use ($teacher, $clerk) {
        $policy = app(GradeSheetPolicy::class);
        $math10a = ScopeTarget::classSubject('AY-2026', 'G10A', 'MATH');
        $english10a = ScopeTarget::classSubject('AY-2026', 'G10A', 'ENG');

        // Permission (teacher template) but no assignment: refused.
        expect($policy->enterMarks($teacher, $math10a))->toBeFalse();

        app(AssignmentService::class)->assign($this->admin, $teacher, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today(), 'Timetable 2026');
        app(AssignmentService::class)->assign($this->admin, $clerk, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today(), 'Covering a class');

        expect($policy->enterMarks($teacher, $math10a))->toBeTrue()
            // Another subject of the same class: refused (§16.2).
            ->and($policy->enterMarks($teacher, $english10a))->toBeFalse()
            // Assignment but no permission: refused (§10.3.1 "an assignment alone never grants access").
            ->and($policy->enterMarks($clerk, $math10a))->toBeFalse()
            // A subject teacher has no class-wide reporting (§10.3.1).
            ->and($policy->act($teacher, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Periodic, 'view')))->toBeFalse()
            ->and($policy->act($teacher, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Master, 'view', 'MATH')))->toBeTrue()
            ->and($policy->act($teacher, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Master, 'view', 'ENG')))->toBeFalse();
    });
});

test('AC3: access follows the ACTIVE assignment: an ended assignment grants nothing', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);

    inSchool($this, function () use ($teacher) {
        $assignment = app(AssignmentService::class)->assign($this->admin, $teacher, AssignmentType::ClassSubject, 'AY-2026', 'G9B', 'SCI', CarbonImmutable::today()->subMonth(), 'Start of year');
        $target = ScopeTarget::classSubject('AY-2026', 'G9B', 'SCI');
        expect(app(GradeSheetPolicy::class)->enterMarks($teacher, $target))->toBeTrue();

        app(AssignmentService::class)->end($this->admin, $assignment, CarbonImmutable::yesterday(), 'Mid-year change of teacher');
        expect(app(GradeSheetPolicy::class)->enterMarks($teacher, $target))->toBeFalse()
            ->and(TenantAuditEvent::query()->whereIn('action', ['authorization.assignment_started', 'authorization.assignment_ended'])->count())->toBe(2);
    });
});

test('AC3: a Class Sponsor sees all three grade sheets of their class only; an Assistant only what is granted', function () {
    // Seeded Teacher template only: sponsorship is an assignment, not a role (§10.3.1, §16.1).
    $sponsor = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $assistant = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $plain = Identities::schoolUser($this->school, [], ['teacher' => null]);

    inSchool($this, function () use ($sponsor, $assistant, $plain) {
        $service = app(AssignmentService::class);
        $policy = app(GradeSheetPolicy::class);

        // The permission alone (every teacher holds it) gives no class-wide reporting without an assignment.
        foreach (ReportType::cases() as $type) {
            expect($policy->act($plain, ScopeTarget::gradeSheet('AY-2026', 'G10A', $type, 'view')))->toBeFalse()
                ->and($policy->act($plain, ScopeTarget::gradeSheet('AY-2026', 'G10A', $type, 'compile', 'MATH')))->toBeFalse();
        }

        $service->assign($this->admin, $sponsor, AssignmentType::ClassSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Sponsor 2026');
        $assist = $service->assign($this->admin, $assistant, AssignmentType::AssistantSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Assistant 2026');

        foreach (ReportType::cases() as $type) {
            expect($policy->act($sponsor, ScopeTarget::gradeSheet('AY-2026', 'G10A', $type, 'compile')))->toBeTrue()
                ->and($policy->act($sponsor, ScopeTarget::gradeSheet('AY-2026', 'G11A', $type, 'view')))->toBeFalse()
                // No privilege by default for the assistant, even holding the role permission (§10.3.1).
                ->and($policy->act($assistant, ScopeTarget::gradeSheet('AY-2026', 'G10A', $type, 'view')))->toBeFalse();
        }

        $service->grantAssistant($this->admin, $assist, ReportType::Periodic, 'print', 'Assistant prints report cards');
        expect($policy->act($assistant, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Periodic, 'print')))->toBeTrue()
            ->and($policy->act($assistant, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Periodic, 'download')))->toBeFalse()
            ->and($policy->act($assistant, ScopeTarget::gradeSheet('AY-2026', 'G10A', ReportType::Final, 'print')))->toBeFalse();

        // Exactly one active Class Sponsor per class and year (§10.3.1).
        expect(fn () => $service->assign($this->admin, $assistant, AssignmentType::ClassSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Second sponsor'))
            ->toThrow(LogicException::class);
    });
});

test('AC3: the Principal\'s school-wide scope is an explicit permission; staff see own payslips only; parents fail closed', function () {
    $principal = Identities::schoolUser($this->school, [], ['principal' => null]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $other = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $parent = Identities::schoolUser($this->school, ['user_type' => 'parent'], ['parent' => null]);

    inSchool($this, function () use ($principal, $teacher, $other, $parent) {
        $policy = app(GradeSheetPolicy::class);
        expect($policy->act($principal, ScopeTarget::gradeSheet('AY-2026', 'G12C', ReportType::Final, 'download')))->toBeTrue()
            ->and($policy->ownPayslip($teacher, ScopeTarget::ownRecord($teacher->id)))->toBeTrue()
            ->and($policy->ownPayslip($teacher, ScopeTarget::ownRecord($other->id)))->toBeFalse()
            // Formal guardian links arrive with Prompt 16; until then the parent scope covers nobody.
            ->and(app(ScopeEvaluator::class)->covers($parent, ScopeTarget::linkedStudent('ST-0001')))->toBeFalse();
    });
});

test('AC3: the feature check is part of the decision: permission and scope alone are not enough', function () {
    // Prompt 07 asserted this against the fail-closed stub; since Prompt 08 against the real gate (§8.7.3, N8-1): the
    // same principal is allowed where Results is active and refused in a school where it is not.
    $principal = Identities::schoolUser($this->school, [], ['principal' => null]);
    $elsewhere = Identities::school('ac3-off');
    $otherPrincipal = Identities::schoolUser($elsewhere, [], ['principal' => null]);
    $final = ScopeTarget::gradeSheet('AY-2026', 'G12C', ReportType::Final, 'view');

    inSchool($this, fn () => expect(app(GradeSheetPolicy::class)->act($principal, $final))->toBeTrue());
    Identities::in($elsewhere, fn () => expect(app(GradeSheetPolicy::class)->act($otherPrincipal, $final))->toBeFalse());
});

test('AC3: a new role starts with no permissions, and its creation is audited', function () {
    inSchool($this, function () {
        $role = app(RoleManager::class)->createRole($this->admin, AuditDomain::School, 'exam_officer', 'Exam officer', 'New role for exams');

        expect($role->permissions()->count())->toBe(0)
            ->and($role->requires_mfa)->toBeFalse()
            ->and(TenantAuditEvent::query()->where('action', 'authorization.role_created')->sole()->actor_id)->toBe($this->admin->id);

        $holder = SchoolUser::factory()->create();
        app(RoleManager::class)->assignRole($this->admin, $holder, $role, 'Exam officer appointed');
        expect(app(Permissions::class)->keys($holder))->toBe([]);
    });
});

test('AC3: only a holder of roles.manage creates roles or grants; nobody assigns a role to themselves', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);

    inSchool($this, function () use ($teacher) {
        $roles = app(RoleManager::class);
        expect(fn () => $roles->createRole($teacher, AuditDomain::School, 'my_role', 'Mine', 'I want a role'))->toThrow(AuthorizationException::class)
            ->and(fn () => $roles->assignRole($this->admin, $this->admin, Role::query()->where('key', 'bursar')->firstOrFail(), 'Self assignment'))
            ->toThrow(AuthorizationException::class);
    });
});

test('AC3: governance queries return only rows inside the active geographic scope (district A vs B)', function () {
    Schema::connection('central')->create(SchoolStatisticsRepository::TABLE, function (Blueprint $t) {
        $t->temporary();
        $t->string('name');
        $t->string('tenant_id')->nullable();
        $t->string('district_code');
        $t->string('county_code');
    });
    DB::connection('central')->table(SchoolStatisticsRepository::TABLE)->insert([
        ['name' => 'Bopolu Central School', 'tenant_id' => 'T-A1', 'district_code' => 'D-A', 'county_code' => 'C-1'],
        ['name' => 'Gbarma Public School', 'tenant_id' => 'T-A2', 'district_code' => 'D-A', 'county_code' => 'C-1'],
        ['name' => 'Kakata High School', 'tenant_id' => 'T-B1', 'district_code' => 'D-B', 'county_code' => 'C-2'],
    ]);
    $assignments = FixedGeoAssignments::install();
    $deoA = Identities::central('governance');
    $deoB = Identities::central('governance');
    $county = Identities::central('governance');
    $ministry = Identities::central('governance');
    $nobody = Identities::central('governance');
    $today = CarbonImmutable::today();
    $assignments->give($deoA, new GeoAssignment(GeoLevel::District, 'D-A', $today->subYear()));
    $assignments->give($deoB, new GeoAssignment(GeoLevel::District, 'D-B', $today->subYear()));
    $assignments->give($county, new GeoAssignment(GeoLevel::County, 'C-1', $today->subYear()));
    $assignments->give($ministry, new GeoAssignment(GeoLevel::National, null, $today->subYear()));

    $names = fn ($user) => (new SchoolStatisticsRepository(GeoScope::for($user)))->schoolNames()->all();

    expect($names($deoA))->toBe(['Bopolu Central School', 'Gbarma Public School'])
        ->and($names($deoB))->toBe(['Kakata High School'])
        ->and($names($county))->toBe(['Bopolu Central School', 'Gbarma Public School'])
        ->and($names($ministry))->toHaveCount(3)
        // No active assignment: nothing (fail closed).
        ->and($names($nobody))->toBe([]);

    // Reassignment takes effect immediately: the old district assignment ended yesterday.
    $assignments->byUser[$deoA->id] = [new GeoAssignment(GeoLevel::District, 'D-A', $today->subYear(), $today->subDay()), new GeoAssignment(GeoLevel::District, 'D-B', $today)];
    expect($names($deoA))->toBe(['Kakata High School']);
});

test('AC3: acting scope needs an end date and ends on it; exports carry the scope in their header', function () {
    $today = CarbonImmutable::today();

    expect(fn () => new GeoAssignment(GeoLevel::District, 'D-C', $today, null, acting: true))->toThrow(InvalidArgumentException::class);

    $acting = new GeoAssignment(GeoLevel::District, 'D-C', $today->subDays(3), $today->addDays(10), acting: true);
    $scope = GeoScope::of([$acting, new GeoAssignment(GeoLevel::County, 'C-9', $today->subYear())]);
    expect(GeoScope::of([$acting], $today->addDays(11))->isEmpty())->toBeTrue();

    $header = $scope->exportContext('County Officer (test)', 'Complete for submitted reports')->headerLines();
    expect($header['Scope'])->toBe('Governance scope: District D-C (acting until '.$today->addDays(10)->toDateString().'); County C-9')
        ->and($header['Level'])->toContain('Above school level');
});
