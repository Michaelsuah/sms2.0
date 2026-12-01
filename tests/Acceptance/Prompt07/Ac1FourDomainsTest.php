<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\GovernanceIdentityLink;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditDomain;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Identity\Identities;

// AC1 (§16.3, D-03, §8.6.5, AUZ-01): four domains with separate route groups, guards, menus and policies. The
// Principal's domain switch is explicit and audited (tests/Feature/Identity/DomainSwitchTest.php, Prompt 06).

uses(RefreshDatabase::class);

beforeEach(fn () => Identities::centralCatalog());

test('AC1: every route of a domain is in that domain\'s route group, guard and domain check', function () {
    $checked = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var LaravelRoute $route */
        if (preg_match('#^(platform|governance|school)(/|$)#', $route->uri(), $m) !== 1) {
            continue;
        }

        $domain = $m[1];
        $middleware = $route->gatherMiddleware();
        $guards = array_map(fn ($a) => substr($a, 5), array_values(array_filter($middleware, fn ($x) => is_string($x) && str_starts_with($x, 'auth:'))));

        expect($middleware)->toContain('authz.domain:'.$domain)
            ->and((string) $route->getName())->toMatch($domain === 'school' ? '/^(school|student|parent)\./' : "/^{$domain}\\./");

        foreach ($guards as $guard) {
            expect(AuthGuard::from($guard)->domain())->toBe($domain);
        }
        $checked++;
    }

    expect($checked)->toBeGreaterThan(40);
});

test('AC1: the public domain needs no sign-in and has no permissions', function () {
    expect(PermissionCatalog::forDomain(AuditDomain::Public))->toBe([]);
    $this->get('/')->assertOk();
    $this->get('/up')->assertOk();
});

test('AC1: each domain has its own permission catalog, in the database too', function () {
    $platform = array_map(fn ($d) => $d->key, PermissionCatalog::forDomain(AuditDomain::Platform));
    $governance = array_map(fn ($d) => $d->key, PermissionCatalog::forDomain(AuditDomain::Governance));

    expect(CentralPermission::query()->where('domain', 'platform')->pluck('key')->sort()->values()->all())->toBe(collect($platform)->sort()->values()->all())
        ->and(CentralPermission::query()->where('domain', 'governance')->pluck('key')->sort()->values()->all())->toBe(collect($governance)->sort()->values()->all())
        // D-03: none of the platform functions governance must never reach exists in the governance catalog.
        ->and(array_intersect($governance, ['tenant.provision', 'plans.manage', 'sms.allocate', 'features.activate', 'admins.manage', 'support.access']))->toBe([]);

    $school = Identities::school('ac1');
    Identities::in($school, fn () => expect(Permission::query()->count())->toBe(count(PermissionCatalog::forDomain(AuditDomain::School))));
});

test('AC1: a permission is answered only from the identity\'s own domain catalog (policy control, not only routes)', function () {
    $officer = Identities::central('governance');
    // Even a platform role wrongly attached to a governance identity grants nothing (D-03).
    $officer->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    $permissions = app(Permissions::class);

    expect($permissions->has($officer, 'admins.manage'))->toBeFalse()
        ->and($permissions->has($officer, 'support.access'))->toBeFalse()
        ->and($permissions->keys($officer))->toBe([]);

    $staff = Identities::central('platform');
    $staff->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    $permissions->flush();
    expect($permissions->has($staff, 'admins.manage'))->toBeTrue()
        ->and($permissions->has($staff, 'reports.national.approve'))->toBeFalse();
});

test('AC1: menus are built per domain from permissions; a governance menu never has a platform entry', function () {
    $menu = app(DomainMenu::class);
    $officer = Identities::central('governance');

    expect($menu->for(AuthGuard::Platform, $officer))->toBe([])
        ->and(collect($menu->for(AuthGuard::Governance, $officer))->pluck('route')->all())->each->toStartWith('governance.');

    Identities::fullySignedIn($officer);
    $html = $this->get(route('governance.home'))->assertOk()->assertSee('data-menu="governance"', false)->getContent();
    expect($html)->not->toContain('/platform');
});

test('AC1: only the Principal holds roles in two domains; any other second-domain role is rejected', function () {
    $super = Identities::central('platform');
    $super->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    $roles = app(RoleManager::class);
    $officer = Identities::central('governance');
    $staff = Identities::central('platform');
    $principalRole = CentralRole::query()->where('key', 'principal_reporting')->firstOrFail();
    $platformRole = CentralRole::query()->where('key', 'platform_operator')->firstOrFail();
    $governanceRole = CentralRole::query()->where('key', 'district_education_officer')->firstOrFail();

    // A platform role for a governance identity, a governance role for platform staff: rejected.
    expect(fn () => $roles->assignRole($super, $officer, $platformRole, 'Cross-domain attempt'))->toThrow(AuthorizationException::class)
        ->and(fn () => $roles->assignRole($super, $staff, $governanceRole, 'Cross-domain attempt'))->toThrow(AuthorizationException::class)
        // The Principal's reporting role needs a verified link to a school account.
        ->and(fn () => $roles->assignRole($super, $officer, $principalRole, 'Principal reporting'))->toThrow(AuthorizationException::class);

    $school = Identities::school('ac1p');
    GovernanceIdentityLink::query()->create(['central_user_id' => $officer->id, 'tenant_id' => $school->id, 'school_user_ref' => (string) str()->ulid(),
        'status' => GovernanceIdentityLink::VERIFIED, 'requested_by' => $super->id, 'verified_by' => $staff->id]);
    $roles->assignRole($super, $officer, $principalRole, 'Principal reporting for the linked school');

    expect($officer->roles()->pluck('key')->all())->toBe(['principal_reporting'])
        ->and(app(Permissions::class)->has($officer, 'reports.submit'))->toBeTrue();

    // The role counts only while the link is verified: revoking the link withdraws it at once.
    GovernanceIdentityLink::query()->where('central_user_id', $officer->id)->update(['status' => GovernanceIdentityLink::REVOKED]);
    app(Permissions::class)->flush();
    expect(app(Permissions::class)->has($officer, 'reports.submit'))->toBeFalse();
});
