<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Http\Middleware\EnsureDomain;
use App\Modules\Authorization\Http\Middleware\RequirePermission;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Scope\AssignmentService;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Identity\Admin\DeviceControl;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\Role;
use App\Support\Audit\AuditDomain;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;

// Prompt 07 review fixes: code review S1–S8, security review S7-1–S7-10, architecture review R-1
// (docs/evidence/PROMPT_07/REVIEW_RESOLUTION.md). Each test names the finding it closes.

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
    $this->school = Identities::school('rvw');
    $this->admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
});

test('S1 / S7-4: a sponsor assignment that overlaps a future-dated one is refused; an assignment cannot end before it starts', function () {
    $a = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $b = Identities::schoolUser($this->school, [], ['teacher' => null]);

    Identities::in($this->school, function () use ($a, $b) {
        $service = app(AssignmentService::class);
        $future = $service->assign($this->admin, $a, AssignmentType::ClassSponsor, 'AY-2026', 'G7A', null, CarbonImmutable::today()->addDays(10), 'Starts after the holiday');

        expect(fn () => $service->assign($this->admin, $b, AssignmentType::ClassSponsor, 'AY-2026', 'G7A', null, CarbonImmutable::today(), 'Overlapping sponsor'))
            ->toThrow(LogicException::class)
            ->and(fn () => $service->end($this->admin, $future, CarbonImmutable::today(), 'Ends before it starts'))->toThrow(InvalidArgumentException::class);
    });
});

test('S2 / S7-6: students and parents hold only portal permissions, whatever role they are given', function () {
    $parent = Identities::schoolUser($this->school, ['user_type' => 'parent'], ['parent' => null]);
    $other = Identities::school('rvw2');
    $outsider = Identities::schoolUser($other, [], ['teacher' => null]);

    Identities::in($this->school, function () use ($parent, $outsider) {
        $bursar = Role::query()->where('key', 'bursar')->firstOrFail();

        expect(fn () => app(RoleManager::class)->assignRole($this->admin, $parent, $bursar, 'Parent as bursar'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RoleManager::class)->assignRole($this->admin, $outsider, $bursar, 'Account of another school'))->toThrow(AuthorizationException::class);

        // Even attached directly, a staff role gives a parent nothing beyond the parent portal.
        $parent->roles()->attach($bursar->id);
        app(Permissions::class)->flush();
        expect(app(Permissions::class)->has($parent, 'finance.view'))->toBeFalse()
            ->and(app(Permissions::class)->keys($parent))->toBe(['portal.linked_students', 'subscription.initiate']);
    });
});

test('S3: nobody adds a D-60 approver permission or support access to a role they hold', function () {
    Identities::in($this->school, function () {
        $sa = Role::query()->where('key', 'school_administrator')->firstOrFail();

        expect(fn () => app(RoleManager::class)->grantPermission($this->admin, $sa, 'finance.expenditure_approve', 'Making myself a checker'))
            ->toThrow(AuthorizationException::class);
    });

    $super = Identities::central('platform');
    $super->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    $role = CentralRole::query()->where('key', 'platform_super_administrator')->firstOrFail();

    expect(fn () => app(RoleManager::class)->grantPermission($super, $role, 'support.access', 'Giving myself support access'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RoleManager::class)->grantPermission($super, $role, 'billing.refund', 'Giving myself refunds'))->toThrow(AuthorizationException::class);
});

test('S7-3 interim: every segregated grant raises a security alert', function () {
    Identities::in($this->school, function () {
        $role = app(RoleManager::class)->createRole($this->admin, AuditDomain::School, 'seal_keeper', 'Seal keeper', 'Keeps the school seal');
        app(RoleManager::class)->grantPermission($this->admin, $role, 'documents.signature_images', 'Keeps the school seal');
    });

    expect($this->alerts->raised)->toContain('authorization.segregated_granted');
});

test('S4: an approval must be executed within the window after it was given', function () {
    $requester = Identities::central('platform');
    $approver = Identities::central('platform');
    $role = CentralRole::query()->create(['key' => 'p07_export_approver', 'domain' => 'platform', 'name' => 'Export approver']);
    $role->permissions()->attach(CentralPermission::query()->where('domain', 'platform')->where('key', 'tenant.export_approve')->value('id'));
    $approver->roles()->attach($role->id);
    $service = app(ApprovalService::class);
    $request = $service->open($requester, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', ['tenant' => 'ab-12'], 'School asked for a copy');
    $service->approve($approver, $request, ['tenant' => 'ab-12'], 'Written request checked');

    $this->travel((int) config('alt.authorization.approval_execute_within_hours') + 1)->hours();

    expect(fn () => $service->consume($requester, $request, ApprovalOperation::ManualTenantExport, 'tenant', 'ab-12', ['tenant' => 'ab-12']))
        ->toThrow(LogicException::class);
});

test('S7-2: any governance role carrying school-reporting permissions needs a verified link', function () {
    $super = Identities::central('platform');
    $super->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    $officer = Identities::central('governance');
    $custom = app(RoleManager::class)->createRole($super, AuditDomain::Governance, 'report_helper', 'Report helper', 'Helps schools report');
    app(RoleManager::class)->grantPermission($super, $custom, 'reports.submit', 'Submits reports');

    expect(fn () => app(RoleManager::class)->assignRole($super, $officer, $custom, 'Unlinked officer'))->toThrow(AuthorizationException::class);

    $officer->roles()->attach($custom->id);
    expect(app(Permissions::class)->has($officer, 'reports.submit'))->toBeFalse();
});

test('S7-7: a device officer cannot block the device of a higher-level administrator', function () {
    // The owner is an administrator at the template's level (100); the device officer has no level.
    $owner = Identities::schoolUser($this->school, [], ['school_administrator' => 100]);
    Identities::login($owner, $this->school);
    $device = Device::query()->where('tenant_id', $this->school->id)->sole();
    $officer = Identities::schoolUser($this->school, [], []);

    Identities::in($this->school, function () use ($officer, $device) {
        $role = app(RoleManager::class)->createRole($this->admin, AuditDomain::School, 'device_desk', 'Device desk', 'Lost phones');
        app(RoleManager::class)->grantPermission($this->admin, $role, 'devices.revoke', 'Lost phones');
        app(RoleManager::class)->assignRole($this->admin, $officer, $role, 'Device desk');

        expect(fn () => app(DeviceControl::class)->block($officer, $device, 'Blocking the administrator'))->toThrow(AuthorizationException::class);
    });
});

test('S7-5: the domain and permission checks also run on Livewire update requests', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(EnsureDomain::class, RequirePermission::class);
});

test('S8: the console cannot create a governance account with a school-reporting role', function () {
    $this->artisan('identity:create-user', ['domain' => 'governance', '--email' => 'officer@example.test', '--name' => 'Officer', '--role' => ['principal_reporting']])
        ->expectsQuestion('Password', 'a long first passphrase')->assertFailed();

    expect(CentralUser::query()->where('email', 'officer@example.test')->exists())->toBeFalse();
});
