<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Models\ApprovalRequest;
use App\Modules\Authorization\Models\Assignment;
use App\Modules\Authorization\Scope\AssignmentService;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Identity\Models\Role;
use App\Support\Audit\AuditDomain;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

// Prompt 07 §11 (TEN-06, AUZ-02, AUZ-03): school roles, permissions, assignments and approval requests are per school.
// A role assignment in school A has no effect in school B.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Identities::school('za');
    $this->b = Identities::school('zb');
});

test('a role created and granted in school A does not exist in school B', function () {
    $adminA = Identities::schoolUser($this->a, [], ['school_administrator' => null]);

    Identities::in($this->a, function () use ($adminA) {
        $role = app(RoleManager::class)->createRole($adminA, AuditDomain::School, 'exam_officer', 'Exam officer', 'Exams in school A');
        app(RoleManager::class)->grantPermission($adminA, $role, 'grades.finalize', 'Exam officer finalizes');
    });

    expect(Identities::in($this->b, fn () => Role::query()->where('key', 'exam_officer')->exists()))->toBeFalse()
        ->and(Identities::in($this->a, fn () => Role::query()->where('key', 'exam_officer')->exists()))->toBeTrue();
});

test('school A\'s administrator holds nothing while school B is resolved, and cannot manage B\'s roles', function () {
    $adminA = Identities::schoolUser($this->a, [], ['school_administrator' => null]);
    $teacherB = Identities::schoolUser($this->b, [], ['teacher' => null]);

    Identities::in($this->b, function () use ($adminA, $teacherB) {
        $permissions = app(Permissions::class);
        $permissions->flush();

        expect($permissions->has($adminA, 'roles.manage'))->toBeFalse()
            ->and($permissions->keys($adminA))->toBe([])
            ->and(fn () => app(RoleManager::class)->assignRole($adminA, $teacherB, Role::query()->where('key', 'bursar')->firstOrFail(), 'Cross-school grant'))
            ->toThrow(AuthorizationException::class);
    });
});

test('an assignment in school A gives no scope in school B, even for the same class reference', function () {
    $adminA = Identities::schoolUser($this->a, [], ['school_administrator' => null]);
    $teacherA = Identities::schoolUser($this->a, [], ['teacher' => null]);

    Identities::in($this->a, fn () => app(AssignmentService::class)->assign($adminA, $teacherA, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today(), 'School A timetable'));

    Identities::in($this->b, function () use ($teacherA) {
        expect(Assignment::query()->count())->toBe(0)
            ->and(app(ScopeEvaluator::class)->covers($teacherA, ScopeTarget::classSubject('AY-2026', 'G10A', 'MATH')))->toBeFalse();
    });
});

test('an approval request of school A is invisible in school B', function () {
    $bursarA = Identities::schoolUser($this->a, [], ['bursar' => null]);

    $id = Identities::in($this->a, fn () => app(ApprovalService::class)->open($bursarA, ApprovalOperation::SchoolPayment, 'payment', 'PAY-1', ['x' => 1], 'Payment in school A')->id);

    expect(Identities::in($this->b, fn () => ApprovalRequest::query()->find($id)))->toBeNull();
});
