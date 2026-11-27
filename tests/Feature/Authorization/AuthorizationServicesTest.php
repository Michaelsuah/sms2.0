<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Authorization\Policies\SupportAccessPolicy;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\Support\PlatformContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Authorization\AuthorizedComponent;
use Tests\Fixtures\Identity\Identities;

// Prompt 07 tasks 1, 2, 5, 6, 8 (AUZ-02, AUZ-05, §16.2): catalog sync, grant/revoke audit, MFA flag derivation,
// support access through the catalog permission, Livewire authorization.

uses(RefreshDatabase::class);

beforeEach(fn () => Identities::centralCatalog());

function superAdmin(): CentralUser
{
    $user = Identities::central('platform');
    $user->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));

    return $user;
}

test('catalog sync is idempotent, retires removed keys and never re-grants what a school removed', function () {
    $school = Identities::school('cat');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);

    Identities::in($school, function () use ($admin) {
        $sync = app(CatalogSync::class);
        $count = Permission::query()->count();
        $bursar = Role::query()->where('key', 'bursar')->firstOrFail();
        app(RoleManager::class)->revokePermission($admin, $bursar, 'finance.exchange_rates', 'Rates entered by the Principal only');

        Permission::query()->forceCreate([
            'key' => 'legacy.removed', 'feature_key' => 'x', 'description' => 'Old', 'requires_mfa' => false, 'segregated' => false, 'catalog_version' => 0,
        ]);
        $sync->syncSchool();
        $sync->syncSchool();

        expect(Permission::query()->whereNull('retired_at')->count())->toBe($count)
            ->and(Permission::query()->where('key', 'legacy.removed')->value('retired_at'))->not->toBeNull()
            ->and($bursar->permissions()->where('key', 'finance.exchange_rates')->exists())->toBeFalse();
    });

    app(CatalogSync::class)->syncCentral();
    expect(CentralPermission::query()->whereNull('retired_at')->count())->toBe(count(PermissionCatalog::forDomain(AuditDomain::Platform)) + count(PermissionCatalog::forDomain(AuditDomain::Governance)));
});

test('a retired permission is never honoured, even while still attached', function () {
    $school = Identities::school('ret');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);

    Identities::in($school, function () use ($teacher) {
        expect(app(Permissions::class)->has($teacher, 'grades.enter'))->toBeTrue();
        Permission::query()->where('key', 'grades.enter')->update(['retired_at' => now()]);
        app(Permissions::class)->flush();
        expect(app(Permissions::class)->has($teacher, 'grades.enter'))->toBeFalse()
            ->and(app(Permissions::class)->has($teacher, 'no.such_key'))->toBeFalse();
    });
});

test('every grant and revoke is audited in the domain of the role (§16.2)', function () {
    $super = superAdmin();
    $roles = app(RoleManager::class);
    $role = $roles->createRole($super, AuditDomain::Platform, 'sms_desk', 'SMS desk', 'SMS allocation desk');
    $roles->grantPermission($super, $role, 'sms.allocate', 'Allocates school SMS credits');
    $operator = Identities::central('platform');
    $roles->assignRole($super, $operator, $role, 'Joined the SMS desk');
    $roles->removeRole($super, $operator, $role, 'Left the SMS desk');
    $roles->revokePermission($super, $role, 'sms.allocate', 'Desk closed');

    expect(AuditEvent::query()->where('action', 'like', 'authorization.%')->where('domain', 'platform')->where('actor_id', $super->id)->pluck('action')->sort()->values()->all())
        ->toBe(['authorization.permission_granted', 'authorization.permission_revoked', 'authorization.role_assigned', 'authorization.role_created', 'authorization.role_removed']);
});

test('holding one platform operator permission never implies another (§16.1)', function () {
    $super = superAdmin();
    $operator = Identities::central('platform');
    app(RoleManager::class)->assignRole($super, $operator, CentralRole::query()->where('key', 'platform_operator')->firstOrFail(), 'New operator');
    $role = app(RoleManager::class)->createRole($super, AuditDomain::Platform, 'sms_only', 'SMS only', 'SMS allocation');
    app(RoleManager::class)->grantPermission($super, $role, 'sms.allocate', 'SMS allocation only');
    app(RoleManager::class)->assignRole($super, $operator, $role, 'SMS allocation only');

    expect(app(Permissions::class)->keys($operator))->toBe(['sms.allocate']);
});

test('governance roles are managed only by platform holders of governance.users_manage, never by governance officers', function () {
    $officer = Identities::central('governance');
    $officer->roles()->attach(CentralRole::query()->where('key', 'ministry_administrator')->value('id'));
    $deo = Identities::central('governance');
    $role = CentralRole::query()->where('key', 'district_education_officer')->firstOrFail();

    expect(fn () => app(RoleManager::class)->assignRole($officer, $deo, $role, 'Officer appointing an officer'))->toThrow(AuthorizationException::class);
    app(RoleManager::class)->assignRole(superAdmin(), $deo, $role, 'Appointed DEO');
    expect(AuditEvent::query()->where('action', 'authorization.role_assigned')->sole()->domain)->toBe('governance');
});

test('a role becomes MFA-required when it gains an MFA-flagged permission, and stops when it loses it (Q-073)', function () {
    $school = Identities::school('mfa');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);
    $clerk = Identities::schoolUser($school, [], []);

    Identities::in($school, function () use ($admin, $clerk) {
        $roles = app(RoleManager::class);
        $role = $roles->createRole($admin, AuditDomain::School, 'fees_clerk', 'Fees clerk', 'Front desk fees');
        $roles->assignRole($admin, $clerk, $role, 'Front desk');
        expect(app(MfaRequirement::class)->requiredFor($clerk))->toBeFalse();

        $roles->grantPermission($admin, $role, 'finance.payments_record', 'Records fee payments');
        expect($role->refresh()->requires_mfa)->toBeTrue()
            ->and(app(MfaRequirement::class)->requiredFor($clerk))->toBeTrue();

        // Even with the flag forced off directly, the permission itself keeps MFA required.
        Role::query()->whereKey($role->id)->update(['requires_mfa' => false]);
        expect(app(MfaRequirement::class)->requiredFor($clerk))->toBeTrue();

        $roles->revokePermission($admin, $role, 'finance.payments_record', 'Moved to the bursar');
        expect($role->refresh()->requires_mfa)->toBeFalse();
    });
});

test('support access is the support.access platform permission; other platform staff are refused (AUZ-05)', function () {
    $school = Identities::school('sup');
    $super = superAdmin();
    $support = Identities::central('platform');
    $role = app(RoleManager::class)->createRole($super, AuditDomain::Platform, 'support_desk', 'Support desk', 'Support desk');
    app(RoleManager::class)->grantPermission($super, $role, 'support.access', 'Support desk handles school tickets');
    app(RoleManager::class)->assignRole($super, $support, $role, 'Support desk');
    $context = app(PlatformContext::class);

    expect(fn () => $context->actAsSupportForTenant($super, $school, 'Ticket 1234: report card layout'))->toThrow(AuthorizationException::class)
        ->and(fn () => $context->actAsSupportForTenant(Identities::central('governance'), $school, 'Ticket 1234: report card layout'))->toThrow(AuthorizationException::class);

    $session = $context->actAsSupportForTenant($support, $school, 'Ticket 1234: report card layout');
    $schoolLog = TenantAuditEvent::query()->where('action', 'support.access_started')->count();
    $context->endSupport($support, $session);

    expect($schoolLog)->toBe(1)
        ->and(AuditEvent::query()->whereIn('action', ['support.access_started', 'support.access_ended'])->where('actor_id', $support->id)->count())->toBe(2);
});

test('a Livewire component using AuthorizesComponent is authorized on mount and before every action', function () {
    $super = superAdmin();
    $support = Identities::central('platform');
    $role = app(RoleManager::class)->createRole($super, AuditDomain::Platform, 'support_lw', 'Support', 'Support');
    app(RoleManager::class)->grantPermission($super, $role, 'support.access', 'Support');
    app(RoleManager::class)->assignRole($super, $support, $role, 'Support');

    $this->actingAs(Identities::central('platform'), 'platform');
    Livewire::test(AuthorizedComponent::class)->assertForbidden();

    AuthorizedComponent::$allowed = true;
    AuthorizedComponent::$runs = 0;
    $this->actingAs($support, 'platform');
    $component = Livewire::test(AuthorizedComponent::class)->call('act')->assertSet('calls', 1);

    // Access is withdrawn mid-session: the next action is refused before it runs.
    AuthorizedComponent::$allowed = false;
    $component->call('act')->assertForbidden();
    AuthorizedComponent::$allowed = true;
    expect(AuthorizedComponent::$runs)->toBe(1);

    // The locked record ID cannot be changed by the client.
    expect(fn () => Livewire::test(AuthorizedComponent::class)->set('recordId', 'other'))->toThrow(Exception::class);
});

test('support access is read-only and never reaches welfare, clinic, discipline or HR disciplinary records (Q-075 safe default)', function () {
    $school = Identities::school('q75');
    $super = superAdmin();
    $support = Identities::central('platform');
    $role = app(RoleManager::class)->createRole($super, AuditDomain::Platform, 'support_q75', 'Support', 'Support desk');
    app(RoleManager::class)->grantPermission($super, $role, 'support.access', 'Support desk');
    app(RoleManager::class)->assignRole($super, $support, $role, 'Support desk');
    $policy = app(SupportAccessPolicy::class);

    // Outside a support session it allows nothing.
    expect($policy->mayRead('students'))->toBeFalse();

    $session = app(PlatformContext::class)->actAsSupportForTenant($support, $school, 'Ticket 77: attendance totals look wrong');

    expect($policy->mayRead('attendance'))->toBeTrue()
        ->and($policy->mayRead('welfare'))->toBeFalse()
        ->and($policy->mayRead('clinic'))->toBeFalse()
        ->and($policy->mayRead('discipline'))->toBeFalse()
        ->and($policy->mayRead('hr', 'hr.disciplinary_view'))->toBeFalse()
        ->and($policy->mayWrite())->toBeFalse()
        // A platform identity holds no school permission, so no school policy lets support write.
        ->and(app(Permissions::class)->has($support, 'students.edit'))->toBeFalse();

    app(PlatformContext::class)->endSupport($support, $session);
});
