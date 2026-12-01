<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Catalog\RoleTemplates;
use App\Modules\Identity\Admin\DeviceControl;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\Role;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;

// AC4 (§16.2, §11.8, §16.1, AUZ-06): segregated permissions — payroll processing and configuration, signature/seal
// images, tenant/school data export, device revocation, financial holds — are never part of an administrator
// template and never implied; they are granted explicitly, by someone else, with a reason, and audited.

uses(RefreshDatabase::class);

const P07_ADMIN_TEMPLATES = [
    'platform' => ['platform_super_administrator'],
    'school' => ['school_administrator', 'principal', 'vice_principal_academics', 'bursar', 'finance_staff'],
];

function segregatedKeys(AuditDomain $domain): array
{
    return array_values(array_map(fn ($d) => $d->key, array_filter(PermissionCatalog::forDomain($domain), fn ($d) => $d->segregated)));
}

test('AC4: the document\'s segregated permissions are flagged segregated', function () {
    expect(segregatedKeys(AuditDomain::School))->toContain(
        'payroll.process', 'payroll.configure', 'documents.signature_images', 'export.data', 'devices.revoke',
        'holds.enable_type', 'holds.place', 'holds.review', 'holds.release', 'holds.exception',
    )->and(segregatedKeys(AuditDomain::Platform))->toContain('tenant.export', 'devices.control');
});

test('AC4: no administrator template contains a segregated permission', function () {
    foreach (P07_ADMIN_TEMPLATES as $domain => $keys) {
        $templates = RoleTemplates::forDomain(AuditDomain::from($domain));

        foreach ($keys as $key) {
            expect(array_intersect($templates[$key]['permissions'], segregatedKeys(AuditDomain::from($domain))))->toBe([], "{$key} holds a segregated permission");
        }
    }

    // Only the Payroll Officer template (§16.1 "Payroll module only") holds a segregated permission at all, and not
    // payroll configuration (§11.8 separate configuration permission).
    $holders = collect(RoleTemplates::forDomain(AuditDomain::School))
        ->filter(fn ($t) => array_intersect($t['permissions'], segregatedKeys(AuditDomain::School)) !== [])->keys()->all();
    expect($holders)->toBe(['payroll_officer'])
        ->and(RoleTemplates::forDomain(AuditDomain::School)['payroll_officer']['permissions'])->not->toContain('payroll.configure')
        ->and(RoleTemplates::forDomain(AuditDomain::Platform)['platform_operator']['permissions'])->toBe([]);
});

test('AC4: a School Administrator of a provisioned school holds none of them, nor anything implied', function () {
    $school = Identities::school('ac4');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);

    Identities::in($school, function () use ($admin) {
        $held = app(Permissions::class)->keys($admin);

        expect(array_intersect($held, segregatedKeys(AuditDomain::School)))->toBe([])
            ->and($held)->not->toContain('payroll.reports', 'payroll.approve')
            // Nothing outside the template is implied: the holder has exactly the template's permissions.
            ->and($held)->toBe(collect(RoleTemplates::forDomain(AuditDomain::School)['school_administrator']['permissions'])->unique()->sort()->values()->all());
    });
});

test('AC4: a segregated permission is granted explicitly by another administrator, with reason and audit', function () {
    $school = Identities::school('ac4g');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);
    $second = Identities::schoolUser($school, [], ['school_administrator' => null]);

    Identities::in($school, function () use ($admin, $second) {
        $roles = app(RoleManager::class);
        $saRole = Role::query()->where('key', 'school_administrator')->firstOrFail();

        // Adding a segregated permission to a role you hold yourself is refused (self-escalation).
        expect(fn () => $roles->grantPermission($admin, $saRole, 'payroll.process', 'I want payroll too'))->toThrow(AuthorizationException::class);

        $payroll = $roles->createRole($admin, AuditDomain::School, 'payroll_configuration', 'Payroll configuration', 'Separate payroll configuration');
        $roles->grantPermission($admin, $payroll, 'payroll.configure', 'Payroll configuration granted by board decision');
        $roles->assignRole($admin, $second, $payroll, 'Second administrator configures payroll');

        $event = TenantAuditEvent::query()->where('action', 'authorization.permission_granted')->sole();
        expect(app(Permissions::class)->has($second, 'payroll.configure'))->toBeTrue()
            ->and(app(Permissions::class)->has($admin, 'payroll.configure'))->toBeFalse()
            ->and($event->after['segregated'])->toBeTrue()
            ->and($event->reason)->toBe('Payroll configuration granted by board decision')
            // Payroll is a D-61 category: the role became MFA-required.
            ->and($payroll->refresh()->requires_mfa)->toBeTrue();
    });
});

test('AC4: device revocation needs the segregated permission; the platform permission covers any school, the school one only its own users', function () {
    Identities::centralCatalog();
    $school = Identities::school('ac4d');
    $other = Identities::school('ac4e');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    $outsider = Identities::schoolUser($other, [], ['teacher' => null]);
    Identities::login($teacher, $school);
    Identities::login($outsider, $other);
    $device = Device::query()->where('tenant_id', $school->id)->sole();
    $foreign = Device::query()->where('tenant_id', $other->id)->sole();

    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);
    $revoker = Identities::schoolUser($school, [], ['school_administrator' => null]);
    Identities::in($school, function () use ($admin, $revoker) {
        $role = app(RoleManager::class)->createRole($admin, AuditDomain::School, 'device_officer', 'Device officer', 'Lost-phone handling');
        app(RoleManager::class)->grantPermission($admin, $role, 'devices.revoke', 'Lost-phone handling');
        app(RoleManager::class)->assignRole($admin, $revoker, $role, 'Device officer appointed');
    });

    Identities::in($school, function () use ($admin, $revoker, $device, $foreign) {
        expect(fn () => app(DeviceControl::class)->block($admin, $device, 'Administrator without the permission'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeviceControl::class)->block($revoker, $foreign, 'Device of another school'))->toThrow(AuthorizationException::class);
        app(DeviceControl::class)->block($revoker, $device, 'Phone reported stolen');
        expect(TenantAuditEvent::query()->where('action', 'device.status_changed')->count())->toBe(1);
    });

    $super = Identities::central('platform');
    $super->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    expect(fn () => app(DeviceControl::class)->revoke($super, $foreign, 'Super administrator without device control'))->toThrow(AuthorizationException::class);
});
