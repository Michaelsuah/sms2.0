<?php

declare(strict_types=1);

use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Dashboard\Setup\SetupChecklistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

// AC3: the guided setup checklist exists (§30.3): component + tenant data model, seeded at provisioning, progress
// and "do this next". Detailed cases: tests/Feature/Dashboard/SetupChecklistTest.php and the isolation test.

uses(RefreshDatabase::class);

test('AC3: a new school gets its setup steps at provisioning (hook for Prompt 12)', function () {
    expect(config('alt.tenancy.seeders'))->toContain(SetupChecklistSeeder::class);
    $school = Identities::school('ac3');

    expect(Identities::in($school, fn () => SetupChecklistItem::query()->count()))->toBe(7);
});

test('AC3: the School Administrator dashboard shows progress and the next step', function () {
    Features::catalog();
    $school = Identities::school('ac3b');
    $admin = Identities::schoolUser($school, [], ['school_administrator' => null]);
    Identities::in($school, fn () => app(SetupChecklist::class)->complete('school_profile', $admin));
    Identities::fullySignedIn($admin, $school);

    $this->get(route('school.home'))->assertOk()->assertSee('data-widget="school.setup_checklist"', false);
    Livewire\Livewire::actingAs($admin, 'school');
    Identities::in($school, fn () => Livewire\Livewire::withoutLazyLoading()->test(SetupChecklistWidget::class)
        ->assertSee('1 of 7 steps done')->assertSee('Do this next'));
});
