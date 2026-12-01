<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Dashboard\Livewire\FeatureOverviewWidget;
use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\Identity\Models\CentralRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// The signed-in home of every domain is the role dashboard (§30.2, UI-02). Pages render for each guard, show the
// person's own groups only, and the Livewire widgets authorize themselves again.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['alt.ui.dev_placeholders' => true]);
    Identities::centralCatalog();
    Features::catalog();
});

test('the school administrator dashboard shows the guided setup and their own groups only', function () {
    $school = Identities::school('home');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);
    Identities::fullySignedIn($admin, $school);

    $this->get(route('school.home'))->assertOk()
        ->assertSee('data-dashboard-group="school_administrator"', false)
        ->assertSee('data-widget="school.setup_checklist"', false)
        ->assertDontSee('data-dashboard-group="finance_officer"', false)
        ->assertDontSee('data-dashboard-group="platform_administrator"', false)
        ->assertSee('data-layout="app"', false)
        ->assertSee('You are signed in');
});

test('the platform dashboard shows the feature overview to holders of features.activate', function () {
    $admin = Features::platformUser();
    Identities::fullySignedIn($admin);

    $this->get(route('platform.home'))->assertOk()->assertSee('data-widget="platform.feature_overview"', false)
        ->assertSee('data-menu="platform"', false);
});

test('a governance dashboard never contains platform entries or widgets', function () {
    $officer = Identities::central('governance');
    $officer->roles()->attach(CentralRole::query()->where('key', 'district_education_officer')->value('id'));
    Identities::fullySignedIn($officer);

    $html = $this->get(route('governance.home'))->assertOk()->assertSee('data-menu="governance"', false)->getContent();
    expect($html)->not->toContain('/platform')->not->toContain('data-widget="platform.');
});

test('students and parents get their portal dashboards; nothing shows without data in scope', function () {
    $school = Identities::school('portal');
    foreach (['student' => 'student.home', 'parent' => 'parent.home'] as $type => $route) {
        $user = Identities::schoolUser($school, ['user_type' => $type]);
        Identities::fullySignedIn($user, $school);
        $this->get(route($route))->assertOk()->assertSee('data-domain="'.$type.'"', false);
        auth($type)->logout();
    }
});

test('without widgets the dashboard explains what will appear (no empty headings)', function () {
    config(['alt.ui.dev_placeholders' => false]);
    $school = Identities::school('empty');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    Identities::fullySignedIn($teacher, $school);

    $this->get(route('school.home'))->assertOk()->assertSee('data-dashboard-empty', false)->assertDontSee('data-dashboard-group', false)
        ->assertDontSee('Coming in Prompt');
});

test('the setup checklist widget refuses anyone without config.manage, on mount', function () {
    $school = Identities::school('widget');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);

    Identities::in($school, function () use ($teacher) {
        Livewire::actingAs($teacher, 'school');
        Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertForbidden();
    });
});

test('the feature overview widget refuses a platform user without features.activate', function () {
    $user = Identities::central('platform');
    Livewire::actingAs($user, 'platform');

    Livewire::withoutLazyLoading()->test(FeatureOverviewWidget::class)->assertForbidden();
});

test('the feature overview counts the catalog by release status', function () {
    $admin = Features::platformUser();
    Livewire::actingAs($admin, 'platform');

    Livewire::withoutLazyLoading()->test(FeatureOverviewWidget::class)->assertOk()->assertSee('Pilot')->assertSee('In development');
});

test('a Livewire widget is refused on a later request once the permission is withdrawn (hydrate, SEC9-05)', function () {
    $school = Identities::school('revoke');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);

    Identities::in($school, function () use ($admin) {
        Livewire::actingAs($admin, 'school');
        $widget = Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)->assertOk();

        $admin->roles()->detach();
        app(Permissions::class)->flush();
        $widget->call('$refresh')->assertForbidden();
    });
});

test('a Livewire widget is refused on a later request once its feature is switched off (hydrate, SEC9-05)', function () {
    $admin = Features::platformUser();
    Livewire::actingAs($admin, 'platform');
    $widget = Livewire::withoutLazyLoading()->test(FeatureOverviewWidget::class)->assertOk();

    Features::release(ReleaseStatus::InDevelopment, 'platform.features');
    $widget->call('$refresh')->assertNotFound();
});

test('a governance identity is refused by the platform feature widget', function () {
    $officer = Identities::central('governance');
    Livewire::actingAs($officer, 'governance');

    Livewire::withoutLazyLoading()->test(FeatureOverviewWidget::class)->assertForbidden();
});
