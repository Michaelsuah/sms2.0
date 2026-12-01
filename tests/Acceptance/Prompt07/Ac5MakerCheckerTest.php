<?php

declare(strict_types=1);

use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use App\Support\Money\CurrencyMismatch;
use App\Support\Money\Money;
use App\Support\Security\SecurityAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

// AC5 (D-60, §18.5, AUZ-06): the reusable maker-checker framework exists — the requester can never approve their own
// request — and the register lists the ten D-60 operations with their owning prompts.

uses(RefreshDatabase::class);

beforeEach(function () {
    Identities::centralCatalog();
    $this->alerts = new class implements SecurityAlerts
    {
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $this->alerts);
});

function platformWith(string ...$permissions): CentralUser
{
    $user = Identities::central('platform');
    $role = CentralRole::query()->create(['key' => 'p07_'.strtolower(str()->random(8)), 'domain' => 'platform', 'name' => 'Test role']);
    $role->permissions()->attach(CentralPermission::query()->where('domain', 'platform')->whereIn('key', $permissions)->pluck('id')->all());
    $user->roles()->attach($role->id);

    return $user;
}

test('AC5: the requester cannot approve their own request; the attempt is audited and raised', function () {
    $requester = platformWith('tenant.export_approve');
    $payload = ['tenant' => 'ab-12', 'format' => 'sql'];
    $request = app(ApprovalService::class)->open($requester, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', $payload, 'School asked for a copy');

    expect(fn () => app(ApprovalService::class)->approve($requester, $request, $payload, 'Approving my own'))->toThrow(AuthorizationException::class)
        ->and($request->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(AuditEvent::query()->where('action', 'approval.self_approval_refused')->count())->toBe(1)
        ->and($this->alerts->raised)->toContain('security.self_approval_attempt');
});

test('AC5: a different approver must hold the approver permission at approval time', function () {
    $requester = platformWith();
    $noPermission = platformWith('support.access');
    $approver = platformWith('tenant.export_approve');
    $payload = ['tenant' => 'ab-12'];
    $request = app(ApprovalService::class)->open($requester, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', $payload, 'School asked for a copy');

    expect(fn () => app(ApprovalService::class)->approve($noPermission, $request, $payload, 'Not mine to approve'))->toThrow(AuthorizationException::class);

    app(ApprovalService::class)->approve($approver, $request, $payload, 'Checked the written request');
    expect($request->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(AuditEvent::query()->whereIn('action', ['approval.requested', 'approval.approved'])->count())->toBe(2);
});

test('AC5: an approval binds the exact payload and is used once', function () {
    $requester = platformWith();
    $approver = platformWith('tenant.export_approve');
    $payload = ['tenant' => 'ab-12', 'tables' => ['students', 'staff']];
    $service = app(ApprovalService::class);
    $request = $service->open($requester, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', $payload, 'School asked for a copy');

    expect(fn () => $service->approve($approver, $request, [...$payload, 'tenant' => 'zz-99'], 'Changed'))->toThrow(LogicException::class);

    // Key order does not matter; content does.
    $service->approve($approver, $request, ['tables' => ['students', 'staff'], 'tenant' => 'ab-12'], 'Checked');
    expect(fn () => $service->consume($requester, $request, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', ['tenant' => 'ab-12']))->toThrow(LogicException::class);
    // The approval is bound to its operation and subject too (security review S7-1).
    expect(fn () => $service->consume($requester, $request, ApprovalOperation::TenantDeletion, 'tenant', 'ab-12', $payload))->toThrow(LogicException::class)
        ->and(fn () => $service->consume($requester, $request, ApprovalOperation::ManualTenantExport, 'tenant', 'zz-99', $payload))->toThrow(LogicException::class);
    $service->consume($requester, $request, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', $payload);
    expect(fn () => $service->consume($requester, $request, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', $payload))->toThrow(LogicException::class);
});

test('AC5: several approvers are distinct people; a rejection ends the request', function () {
    $requester = platformWith();
    $first = platformWith('tenant.approve_deletion');
    $second = platformWith('tenant.approve_deletion');
    $service = app(ApprovalService::class);
    // D-21: tenant deletion needs at least two approvers; fewer cannot be configured (security review S7-10).
    expect(fn () => $service->open($requester, ApprovalOperation::TenantDeletion, 'tenant', 'ab-12', ['tenant' => 'ab-12'], 'Retention period ended', requiredApprovals: 1))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->open($requester, ApprovalOperation::TenantDeletion, 'tenant', 'ab-12', ['tenant' => 'ab-12'], 'Retention period ended', approverPermission: 'no.such_permission'))
        ->toThrow(InvalidArgumentException::class);
    $request = $service->open($requester, ApprovalOperation::TenantDeletion, 'tenant', 'ab-12', ['tenant' => 'ab-12'], 'Retention period ended');

    $service->approve($first, $request, ['tenant' => 'ab-12'], 'First approval');
    expect($request->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(fn () => $service->approve($first, $request, ['tenant' => 'ab-12'], 'Approving again'))->toThrow(LogicException::class);
    $service->approve($second, $request, ['tenant' => 'ab-12'], 'Second approval');
    expect($request->refresh()->status)->toBe(ApprovalStatus::Approved);

    $other = $service->open($requester, ApprovalOperation::ManualTenantExport, 'tenant', 'cd-34', ['tenant' => 'cd-34'], 'Copy for the school');
    $exporter = platformWith('tenant.export_approve');
    $service->reject($exporter, $other, 'Written request missing');
    expect($other->refresh()->status)->toBe(ApprovalStatus::Rejected);
});

test('AC5: "above a threshold" — no configured threshold means two people always (fail closed)', function () {
    expect(ApprovalService::requiresApproval(Money::of('500.00', 'USD'), null))->toBeTrue()
        ->and(ApprovalService::requiresApproval(null, Money::of('500.00', 'USD')))->toBeTrue()
        ->and(ApprovalService::requiresApproval(Money::of('500.00', 'USD'), Money::of('500.00', 'USD')))->toBeFalse()
        ->and(ApprovalService::requiresApproval(Money::of('500.01', 'USD'), Money::of('500.00', 'USD')))->toBeTrue()
        ->and(fn () => ApprovalService::requiresApproval(Money::of('1', 'LRD'), Money::of('1', 'USD')))->toThrow(CurrencyMismatch::class);
});

test('AC5: an expired request can no longer be approved', function () {
    $requester = platformWith();
    $approver = platformWith('location.verify');
    $request = app(ApprovalService::class)->open($requester, ApprovalOperation::LocationVerification, 'school', 'S-1', ['lat' => '6.30', 'lon' => '-10.79'], 'Captured on site visit');
    $this->travel((int) config('alt.authorization.approval_ttl_hours') + 1)->hours();

    expect(fn () => app(ApprovalService::class)->approve($approver, $request, ['lat' => '6.30', 'lon' => '-10.79'], 'Too late to approve'))->toThrow(LogicException::class)
        ->and(CentralApprovalRequest::query()->find($request->id)->status)->toBe(ApprovalStatus::Expired);
});

test('AC5: school operations are stored and decided in the school; another domain cannot decide them', function () {
    $school = Identities::school('ac5');
    $bursar = Identities::schoolUser($school, [], ['bursar' => null]);
    $principal = Identities::schoolUser($school, [], ['principal' => null]);
    $platform = platformWith('tenant.export_approve');

    Identities::in($school, function () use ($bursar, $principal, $platform) {
        $service = app(ApprovalService::class);
        $payload = ['payee' => 'Monrovia Stationers', 'amount' => '1200.00'];
        $request = $service->open($bursar, ApprovalOperation::SchoolPayment, 'payment', 'PAY-1', $payload, 'Exercise books for term 2', Money::of('1200.00', 'USD'), null);

        expect(fn () => $service->approve($bursar, $request, $payload, 'Approving my own payment'))->toThrow(AuthorizationException::class)
            ->and(fn () => $service->approve($platform, $request, $payload, 'Platform staff approving'))->toThrow(AuthorizationException::class);
        $service->approve($principal, $request, $payload, 'Quotation checked');

        expect($request->refresh()->status)->toBe(ApprovalStatus::Approved)
            ->and(TenantAuditEvent::query()->where('action', 'approval.self_approval_refused')->count())->toBe(1);
    });
});

test('AC5: the register lists the ten D-60 operations with their owning prompts', function () {
    $register = (string) file_get_contents(base_path('planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md'));

    expect(ApprovalOperation::cases())->toHaveCount(10)
        ->and($register)->toContain('## D-60 maker-checker wiring');

    foreach (ApprovalOperation::cases() as $i => $operation) {
        expect($register)->toContain('| '.($i + 1).' | '.$operation->label().' | `'.$operation->value.'` | '.$operation->owningPrompt().' |');
    }
});
