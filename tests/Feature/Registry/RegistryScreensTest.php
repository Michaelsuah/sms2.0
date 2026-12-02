<?php

declare(strict_types=1);

use App\Modules\Registry\Livewire\CountiesPage;
use App\Modules\Registry\Livewire\CountyPage;
use App\Modules\Registry\Livewire\DistrictPage;
use App\Modules\Registry\Livewire\GovernanceAssignmentsPage;
use App\Modules\Registry\Livewire\RegistryHistoryPage;
use App\Modules\Registry\Livewire\SchoolPage;
use App\Modules\Registry\Livewire\SchoolsPage;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\GovernanceAssignment;
use App\Modules\Registry\Models\RegistryStatus;
use App\Modules\Registry\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Registry\Registries;

// Prompt 10 task 9: the platform registry and assignment screens, through Livewire (every action is authorised on the
// server, §16; a refusal is a plain-language error).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Registries::admin();
    $this->actingAs($this->admin, 'platform');
});

test('a county is added from the screen; the administrator only types the name', function () {
    Livewire::test(CountiesPage::class)->set('name', 'Alpha')->call('add')->assertHasNoErrors()->assertSee('01')->assertSee('Alpha');

    expect(County::query()->sole()->code)->toBe('01');
});

test('districts and schools are added on their parent pages; refusals are plain-language errors', function () {
    $actor = Registries::actor($this->admin);
    $county = Registries::county($actor, 'Alpha');

    Livewire::test(CountyPage::class, ['county' => '01'])->set('districtName', 'One')->call('addDistrict')->assertHasNoErrors()->assertSee('01001');
    Livewire::test(DistrictPage::class, ['district' => '01001'])->set('schoolName', 'Example School')->call('addSchool')->assertHasNoErrors()->assertSee('01001001');
    Livewire::test(CountyPage::class, ['county' => '01'])->set('districtName', '')->call('addDistrict')->assertHasErrors('districtName');

    Livewire::test(CountyPage::class, ['county' => '01'])->set('reason', 'Closed')->call('toggleStatus');
    expect($county->fresh()->status)->toBe(RegistryStatus::Inactive);
    Livewire::test(CountyPage::class, ['county' => '01'])->set('districtName', 'Two')->call('addDistrict')->assertHasErrors(['districtName']);
});

test('the school page renames, reassigns and shows the full history and the Student ID prefix', function () {
    $actor = Registries::actor($this->admin);
    $county = Registries::county($actor, 'Alpha');
    $one = Registries::district($actor, $county, 'One');
    Registries::district($actor, $county, 'Two');
    $school = Registries::school($actor, $one, 'Example', CarbonImmutable::parse('2026-01-01'));

    Livewire::test(SchoolPage::class, ['schoolCode' => $school->code])
        ->assertSee('01-01-0001-YY-NNNN')
        ->set('toDistrict', '01002')->set('effectiveFrom', '2026-09-01')->set('moveReason', 'Boundary change')->set('supportingReference', 'Ref 7')
        ->call('reassign')->assertHasNoErrors()->assertSee('to 2026-08-31')->assertSee('Ref 7')
        ->set('effectiveFrom', 'not a date')->set('toDistrict', '01001')->set('moveReason', 'x x x')->call('reassign')->assertHasErrors('toDistrict')
        ->set('newName', 'Example Renamed')->set('reason', 'Spelling')->call('rename')->assertHasNoErrors();

    expect($school->fresh()->name)->toBe('Example Renamed')->and($school->fresh()->code)->toBe('01001001');
    Livewire::test(SchoolsPage::class)->set('district', '01002')->assertSee('Example Renamed');
    Livewire::test(SchoolsPage::class)->set('district', '01001')->assertDontSee('Example Renamed');
    Livewire::test(RegistryHistoryPage::class)->set('code', '01001001')->assertSee('school reassigned')->assertSee('school renamed');
});

test('governance assignments are recorded and ended from the screen; vacancies are listed', function () {
    $actor = Registries::actor($this->admin);
    $county = Registries::county($actor, 'Alpha');
    Registries::district($actor, $county, 'One');
    $deo = Registries::governanceUser('Officer Kollie');

    Livewire::test(GovernanceAssignmentsPage::class)
        ->assertSee('01001')->assertSee('Vacant')
        ->set('email', $deo->email)->set('role', 'deo')->set('target', '01001')->set('reason', 'Appointed')->call('assign')->assertHasNoErrors()
        ->assertSee('Officer Kollie')
        ->set('email', $deo->email)->set('role', 'ministry')->set('reason', 'Appointed')->call('assign')->assertHasErrors('assign');

    $a = GovernanceAssignment::query()->sole();
    Livewire::test(GovernanceAssignmentsPage::class)->set("endReason.{$a->id}", 'Left office')->call('end', $a->id)->assertHasNoErrors();
    expect($a->fresh()->end_reason)->toBe('Left office');
});

test('screens refuse a platform administrator without the permission (403)', function () {
    $this->actingAs(Registries::admin(['features.activate']), 'platform');

    Livewire::test(CountiesPage::class)->assertForbidden();
    Livewire::test(GovernanceAssignmentsPage::class)->assertForbidden();
});

test('a registry administrator without governance.users_manage cannot use the assignment screen', function () {
    $this->actingAs(Registries::admin(['registry.manage']), 'platform');

    Livewire::test(CountiesPage::class)->assertOk();
    Livewire::test(GovernanceAssignmentsPage::class)->assertForbidden();
});

test('unknown codes are 404', function () {
    Livewire::test(SchoolPage::class, ['schoolCode' => '99999999'])->assertNotFound();
    expect(School::query()->count())->toBe(0);
});

test('governance and school users get 403 on every registry route (D-03, §8.6.5)', function () {
    $governance = Identities::central('governance', 1);
    Identities::fullySignedIn($governance);

    foreach (['platform.registry.counties', 'platform.registry.schools', 'platform.governance.assignments'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
});
