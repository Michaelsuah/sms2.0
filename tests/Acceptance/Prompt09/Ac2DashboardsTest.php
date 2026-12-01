<?php

declare(strict_types=1);

use App\Modules\Dashboard\Groups\DashboardGroup;
use App\Modules\Dashboard\Widgets\DashboardBuilder;
use App\Modules\Dashboard\Widgets\DefaultWidgets;
use App\Modules\Dashboard\Widgets\WidgetScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// AC2: layouts and dashboard shells exist for all 12 user groups; widgets are permission-, scope- and feature-aware
// (§30.2, UI-02). Detailed cases: tests/Feature/Dashboard/*.

uses(RefreshDatabase::class);

test('AC2: the twelve §30.2 groups each have a dashboard section with widgets', function () {
    $named = array_values(array_filter(DashboardGroup::cases(), fn ($g) => $g !== DashboardGroup::StaffGeneral));
    expect($named)->toHaveCount(12)
        ->and(array_map(fn ($g) => $g->value, $named))->toBe(['platform_administrator', 'principal', 'school_administrator', 'finance_officer', 'registrar',
            'teacher', 'class_sponsor', 'student', 'parent', 'district_education_officer', 'county_education_officer', 'ministry_national']);

    foreach ($named as $group) {
        expect(collect(DefaultWidgets::all())->contains(fn ($w) => in_array($group, $w->groups, true)))->toBeTrue($group->value);
    }
});

test('AC2: every widget names its permission and feature; scoped groups use assignment or geographic scope', function () {
    foreach (DefaultWidgets::all() as $widget) {
        expect($widget->permission)->not->toBeNull($widget->key)->and($widget->feature)->not->toBeNull($widget->key);
    }
    $scopes = fn (DashboardGroup $g) => collect(DefaultWidgets::all())->filter(fn ($w) => $w->groups === [$g])->pluck('scope')->unique()->values()->all();
    expect($scopes(DashboardGroup::Teacher))->toBe([WidgetScope::ClassSubjectAssignment])
        ->and($scopes(DashboardGroup::ClassSponsor))->toBe([WidgetScope::ClassSponsorAssignment])
        ->and($scopes(DashboardGroup::DistrictEducationOfficer))->toBe([WidgetScope::GeoDistrict])
        ->and($scopes(DashboardGroup::CountyEducationOfficer))->toBe([WidgetScope::GeoCounty])
        ->and($scopes(DashboardGroup::MinistryNational))->toBe([WidgetScope::GeoNational])
        ->and($scopes(DashboardGroup::Parent))->toBe([WidgetScope::LinkedStudents]);
});

test('AC2: permission, feature and scope each decide; the same school shows different dashboards per role', function () {
    config(['alt.ui.dev_placeholders' => true]);
    $school = Identities::school('ac2');
    $bursar = Identities::schoolUser($school, [], ['bursar' => null]);
    $registrar = Identities::schoolUser($school, [], ['registrar' => null]);
    $keys = fn ($u) => Identities::in($school, fn () => collect(app(DashboardBuilder::class)->for($u))->flatMap(fn ($s) => collect($s['widgets'])->pluck('key'))->all());

    expect($keys($bursar))->toBe([]);                          // feature off
    Features::enable($school, 'finance', 'admissions');
    expect($keys($bursar))->toContain('finance.collections')->not->toContain('registrar.admissions')   // permission
        ->and($keys($registrar))->toContain('registrar.admissions')->not->toContain('finance.collections')
        ->and($keys($bursar))->not->toBe($keys($registrar));
});

test('AC2: layouts exist for platform, governance, school, portal and public pages', function () {
    foreach (['app', 'auth', 'public', 'print'] as $layout) {
        expect(resource_path("views/components/alt/layout/{$layout}.blade.php"))->toBeFile();
    }
    // platform, governance, school, student and parent homes all render x-alt.layout.app (DashboardPagesTest).
    expect((string) file_get_contents(resource_path('views/dashboard/home.blade.php')))->toContain('<x-alt.layout.app');
});
