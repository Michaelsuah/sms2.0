<?php

declare(strict_types=1);

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Geo\GeoAssignment;
use App\Modules\Authorization\Geo\GeoLevel;
use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Scope\AssignmentService;
use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Dashboard\Groups\DashboardGroup;
use App\Modules\Dashboard\Groups\GroupResolver;
use App\Modules\Dashboard\Widgets\DashboardBuilder;
use App\Modules\Dashboard\Widgets\DefaultWidgets;
use App\Modules\Dashboard\Widgets\Widget;
use App\Modules\Dashboard\Widgets\WidgetRegistry;
use App\Modules\Dashboard\Widgets\WidgetScope;
use App\Modules\Dashboard\Widgets\WidgetVisibility;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Fixtures\Authorization\FixedGeoAssignments;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// Prompt 09 §4 / §12 "Dashboard widget visibility tests by role and feature" (§30.2, UI-02): each group gets its own
// dashboard; a widget shows only with permission AND feature state AND scope; placeholders are developer-only.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['alt.ui.dev_placeholders' => true]);
    Identities::centralCatalog();
    $this->school = Identities::school('dash');
});

/** @return list<string> */
function widgetKeys(Identity $user, ?Closure $inSchool = null): array
{
    $build = fn () => collect(app(DashboardBuilder::class)->for($user))->flatMap(fn ($s) => collect($s['widgets'])->pluck('key'))->all();

    return $inSchool === null ? $build() : $inSchool($build);
}

function centralWithRole(string $domain, string $roleKey): CentralUser
{
    $user = Identities::central($domain);
    $user->roles()->attach(CentralRole::query()->where('key', $roleKey)->value('id'));

    return $user;
}

test('there are twelve named dashboard groups plus a neutral fallback, each with its own widgets', function () {
    $named = array_filter(DashboardGroup::cases(), fn ($g) => $g !== DashboardGroup::StaffGeneral);
    expect(count($named))->toBe(DashboardGroup::NAMED);

    foreach ($named as $group) {
        expect(collect(DefaultWidgets::all())->filter(fn (Widget $w) => in_array($group, $w->groups, true)))->not->toBeEmpty("{$group->value} has no widget");
    }
});

test('every widget permission exists in the catalog of a domain its groups belong to', function () {
    foreach (DefaultWidgets::all() as $widget) {
        expect($widget->permission)->not->toBeNull();
        $domains = collect($widget->groups)->flatMap(fn (DashboardGroup $g) => collect(AuthGuard::cases())
            ->filter(fn ($guard) => $g->allowsGuard($guard))->map(fn ($guard) => $guard->auditDomain()))->unique();
        $found = $domains->contains(fn ($d) => PermissionCatalog::find($d, (string) $widget->permission) !== null);
        expect($found)->toBeTrue("{$widget->key}: unknown permission {$widget->permission}");
    }
});

test('groups follow role templates, the guard and the active sponsor assignment', function () {
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
    $both = Identities::schoolUser($this->school, [], ['bursar' => null, 'registrar' => null]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $librarian = Identities::schoolUser($this->school, [], ['librarian' => null]);

    Identities::in($this->school, function () use ($admin, $both, $teacher, $librarian) {
        $groups = app(GroupResolver::class);
        expect($groups->groupsOf($admin))->toBe([DashboardGroup::SchoolAdministrator])
            ->and($groups->groupsOf($both))->toBe([DashboardGroup::FinanceOfficer, DashboardGroup::Registrar])
            ->and($groups->groupsOf($librarian))->toBe([DashboardGroup::StaffGeneral])
            ->and($groups->groupsOf($teacher))->toBe([DashboardGroup::Teacher]);

        app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Sponsor 2026');
        expect($groups->groupsOf($teacher))->toBe([DashboardGroup::Teacher, DashboardGroup::ClassSponsor]);
    });

    expect(app(GroupResolver::class)->groupsOf(Identities::central('platform')))->toBe([DashboardGroup::PlatformAdministrator])
        ->and(app(GroupResolver::class)->groupsOf(centralWithRole('governance', 'district_education_officer')))->toBe([DashboardGroup::DistrictEducationOfficer])
        ->and(app(GroupResolver::class)->groupsOf(centralWithRole('governance', 'county_education_officer')))->toBe([DashboardGroup::CountyEducationOfficer])
        ->and(app(GroupResolver::class)->groupsOf(centralWithRole('governance', 'ministry_administrator')))->toBe([DashboardGroup::MinistryNational])
        ->and(app(GroupResolver::class)->groupsOf(centralWithRole('governance', 'principal_reporting')))->toBe([DashboardGroup::Principal]);
});

test('a widget needs the permission: a teacher never gets finance widgets, a bursar never gets teaching widgets', function () {
    Features::enable($this->school, 'finance', 'attendance', 'grades', 'timetable');
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    $bursar = Identities::schoolUser($this->school, [], ['bursar' => null]);

    Identities::in($this->school, function () use ($admin, $teacher, $bursar) {
        app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today(), 'Timetable');

        $t = widgetKeys($teacher);
        $b = widgetKeys($bursar);
        expect($t)->toContain('teacher.attendance', 'teacher.grades')->not->toContain('finance.collections', 'school.setup_checklist')
            ->and($b)->toContain('finance.collections', 'finance.outstanding')->not->toContain('teacher.grades', 'teacher.attendance');
    });
});

test('a widget needs its feature: switching the module off removes it, switching it on shows it', function () {
    $bursar = Identities::schoolUser($this->school, [], ['bursar' => null]);

    expect(Identities::in($this->school, fn () => widgetKeys($bursar)))->not->toContain('finance.collections');

    Features::enable($this->school, 'finance');
    expect(Identities::in($this->school, fn () => widgetKeys($bursar)))->toContain('finance.collections');
});

test('a widget needs its scope: teaching widgets need an active class assignment, sponsor widgets a sponsorship', function () {
    Features::enable($this->school, 'attendance', 'grades', 'timetable', 'class_sponsors', 'students', 'results');
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);

    Identities::in($this->school, function () use ($admin, $teacher) {
        expect(widgetKeys($teacher))->not->toContain('teacher.attendance', 'teacher.grades', 'sponsor.class');

        $assignment = app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSubject, 'AY-2026', 'G10A', 'MATH', CarbonImmutable::today()->subMonth(), 'Timetable');
        expect(widgetKeys($teacher))->toContain('teacher.attendance', 'teacher.grades')->not->toContain('sponsor.class');

        // The assignment ends: the widgets go at once (access follows the ACTIVE assignment, §10.3.1).
        app(AssignmentService::class)->end($admin, $assignment, CarbonImmutable::yesterday(), 'Teacher moved');
        expect(widgetKeys($teacher))->not->toContain('teacher.attendance');

        app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Sponsor');
        expect(widgetKeys($teacher))->toContain('sponsor.class', 'sponsor.gradesheets');
    });
});

test('governance widgets need a geographic assignment at the right level (fail closed without one)', function () {
    Features::release(ReleaseStatus::Pilot, 'governance.assignments', 'governance.school_reporting',
        'governance.district_reporting', 'governance.county_reporting', 'governance.national_reporting', 'platform.mapping', 'platform.tenancy', 'platform.geography');
    $geo = FixedGeoAssignments::install();
    $deo = centralWithRole('governance', 'district_education_officer');

    expect(widgetKeys($deo))->toBe([]);

    $geo->give($deo, new GeoAssignment(GeoLevel::District, 'MO-01', CarbonImmutable::today()->subDay()));
    expect(widgetKeys($deo))->toContain('deo.reports', 'deo.map');

    $ceo = centralWithRole('governance', 'county_education_officer');
    $geo->give($ceo, new GeoAssignment(GeoLevel::District, 'MO-01', CarbonImmutable::today()->subDay()));
    expect(widgetKeys($ceo))->toBe([]); // a district assignment does not give county widgets
});

test('governance users never see platform widgets, even holding every governance permission and a same-named key', function () {
    Features::catalog();
    Features::release(ReleaseStatus::Pilot, ...Feature::query()->pluck('key')->all());
    $geo = FixedGeoAssignments::install();
    $officer = Identities::central('governance');
    // A governance role holding every governance key, including identity.administer, which the platform catalog has too.
    $role = CentralRole::query()->create(['key' => 'gov_all_'.Str::random(5), 'domain' => 'governance', 'name' => 'All governance', 'admin_level' => null]);
    $role->permissions()->attach(CentralPermission::query()->where('domain', 'governance')->pluck('id')->all());
    $officer->roles()->attach([$role->id, CentralRole::query()->where('key', 'ministry_administrator')->value('id')]);
    $geo->give($officer, new GeoAssignment(GeoLevel::National, null, CarbonImmutable::today()->subDay()));

    // A platform widget whose permission the officer holds by name in their own catalog.
    app(WidgetRegistry::class)->register(new Widget('platform.test_same_key', 'Same key', [DashboardGroup::PlatformAdministrator], 'identity.administer', null, WidgetScope::None, 'dashboard::widgets.loading'));

    $keys = widgetKeys($officer);
    expect($keys)->toContain('national.reports')                                   // the check is not vacuous
        ->and(collect($keys)->filter(fn ($k) => str_starts_with($k, 'platform.')))->toBeEmpty()
        ->and(collect(app(DashboardBuilder::class)->for($officer))->pluck('group')->all())->not->toContain(DashboardGroup::PlatformAdministrator);
});

test('isolation of assignment queries: a sponsor of school A is no sponsor while school B is resolved', function () {
    $other = Identities::school('dash-b');
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);
    Identities::in($this->school, fn () => app(AssignmentService::class)->assign($admin, $teacher, AssignmentType::ClassSponsor, 'AY-2026', 'G10A', null, CarbonImmutable::today(), 'Sponsor'));

    expect(Identities::in($this->school, fn () => app(GroupResolver::class)->groupsOf($teacher)))->toContain(DashboardGroup::ClassSponsor)
        ->and(Identities::in($other, fn () => app(GroupResolver::class)->groupsOf($teacher)))->toBe([])
        ->and(Identities::in($other, fn () => widgetKeys($teacher)))->toBe([]);
})->group('isolation');

test('parent widgets need a verified guardian link (none until Prompt 16: fail closed)', function () {
    Features::enable($this->school, 'portals.parent');
    $parent = Identities::schoolUser($this->school, ['user_type' => 'parent'], []);

    expect(Identities::in($this->school, fn () => widgetKeys($parent)))->toBe([]);
});

test('placeholders are developer-only: hidden when the flag is off', function () {
    Features::enable($this->school, 'finance');
    $bursar = Identities::schoolUser($this->school, [], ['bursar' => null]);
    expect(Identities::in($this->school, fn () => widgetKeys($bursar)))->toContain('finance.collections');

    config(['alt.ui.dev_placeholders' => false]);
    expect(Identities::in($this->school, fn () => widgetKeys($bursar)))->toBe([]);
});

test('the developer flag is off by default outside the local environment', function () {
    expect(app()->environment())->toBe('testing');
    $config = require base_path('config/alt.php');
    expect($config['ui']['dev_placeholders'])->toBeFalse();
});

test('a suspended identity sees no widgets', function () {
    $admin = Identities::schoolUser($this->school, ['status' => 'suspended'], ['school_administrator' => null]);

    expect(Identities::in($this->school, fn () => widgetKeys($admin)))->toBe([]);
});

test('the visibility check combines all conditions for a registered widget', function () {
    $registry = app(WidgetRegistry::class);
    expect(fn () => $registry->register(new Widget('school.setup_checklist', 'Dup', [DashboardGroup::Teacher], null, null)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $registry->register(new Widget('x.no_view', 'No view', [DashboardGroup::Teacher], null, null)))->toThrow(InvalidArgumentException::class);

    $visibility = app(WidgetVisibility::class);
    $platform = Identities::central('platform');
    $open = new Widget('t.open', 'Open', [DashboardGroup::PlatformAdministrator], null, null, WidgetScope::None, 'dashboard::widgets.loading');
    $scoped = new Widget('t.scoped', 'Scoped', [DashboardGroup::PlatformAdministrator], null, null, WidgetScope::GeoNational, 'dashboard::widgets.loading');
    expect($visibility->allows($platform, $open))->toBeTrue()->and($visibility->allows($platform, $scoped))->toBeFalse();
});
