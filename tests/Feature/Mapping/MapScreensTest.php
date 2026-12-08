<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralRole;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Livewire\GovernanceMapPage;
use App\Modules\Mapping\Livewire\MapReleasesPage;
use App\Modules\Mapping\Livewire\School\LocationCorrectionPage;
use App\Modules\Mapping\Livewire\SchoolLocationPage;
use App\Modules\Mapping\Livewire\SchoolMapPage;
use App\Modules\Mapping\Livewire\VerificationsPage;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Models\GovernanceRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;
use Tests\Fixtures\Registry\Registries;

// Prompt 14 (§8.8.1, §8.8.2, §8.8.4, §30.3, MAP-01–MAP-04): the screens. The list works without the map; every action
// is authorized on the server; statuses carry text, not colour only.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->districtA = Onboarding::district('Grand Bassa', 'Buchanan');
    $this->districtB = Onboarding::district('Lofa', 'Voinjama');
    $this->a = Maps::school($this->districtA, 'Buchanan Upper Basic School', '5.880000', '-10.050000');
    $this->b = Maps::school($this->districtB, 'Voinjama Multilateral School', '8.420000', '-9.750000', verify: false);
});

test('the platform map page lists every school with its location status in words, and filters on the server', function () {
    Livewire::actingAs(Maps::staff(['map.view']), 'platform');

    Livewire::test(SchoolMapPage::class)->assertOk()
        ->assertSee('Buchanan Upper Basic School')->assertSee('Voinjama Multilateral School')
        ->assertSee('Verified')->assertSee('Not verified yet')
        ->assertSee(Js::from(route('api.platform.schools.geo'))->toHtml(), false)
        ->set('county', $this->districtA->county->code)
        ->assertSee('Buchanan Upper Basic School')->assertDontSee('Voinjama Multilateral School')
        ->assertDispatched('alt-map-filters');
});

test('the map pages are refused without map.view and from another domain', function () {
    Livewire::actingAs(Maps::staff(['onboarding.approve']), 'platform');
    Livewire::test(SchoolMapPage::class)->assertForbidden();

    Livewire::actingAs(Maps::officer(GovernanceRole::Deo, $this->districtA->id, ['dashboard.view']), 'governance');
    Livewire::test(GovernanceMapPage::class)->assertForbidden();
});

test('the governance map page lists only verified schools in the officer\'s scope', function () {
    Livewire::actingAs(Maps::officer(GovernanceRole::Ministry, null), 'governance');

    Livewire::test(GovernanceMapPage::class)->assertOk()
        ->assertSee('Buchanan Upper Basic School')->assertDontSee('Voinjama Multilateral School')
        ->assertDontSee('Not verified yet')
        ->assertSee(Js::from(route('api.governance.schools.geo'))->toHtml(), false);
});

test('the verification queue: a verifier verifies with a reason; the maker cannot', function () {
    $pending = Maps::pending($this->b['profile']);
    Livewire::actingAs(Maps::staff(['location.verify']), 'platform');

    Livewire::test(VerificationsPage::class)->assertOk()->assertSee('Voinjama Multilateral School')
        ->call('verify', $pending->id)->assertHasErrors('reason-'.$pending->id)
        ->set('reasons.'.$pending->id, 'Matches the photo from the visit')->call('verify', $pending->id)->assertHasNoErrors()
        ->assertSee('The location is verified');
    expect($pending->refresh()->status)->toBe(LocationStatus::Verified);
});

test('a maker sees their own capture in the queue, cannot verify it, and can withdraw it', function () {
    $maker = Maps::staff(['onboarding.manage', 'location.verify']);
    $capture = app(SchoolLocations::class)->capture($maker, $this->a['profile'],
        new LocationInput('5.881000', '-10.051000', CaptureMethod::Pin));
    Livewire::actingAs($maker, 'platform');

    Livewire::test(VerificationsPage::class)->assertOk()
        ->set('reasons.'.$capture->id, 'I am sure of it')->call('verify', $capture->id)->assertHasErrors('reason-'.$capture->id)
        ->set('reasons.'.$capture->id, 'Typed the wrong pin')->call('withdraw', $capture->id)->assertHasNoErrors();
    expect($capture->refresh()->status)->toBe(LocationStatus::Withdrawn);
});

test('the school location page captures typed coordinates without the map, and shows the history', function () {
    Livewire::actingAs(Maps::staff(['onboarding.manage']), 'platform');

    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])->assertOk()
        ->assertSee('5.880000')->assertSee('Verified')
        ->set('latitude', '5.882000')->set('longitude', '-10.052000')->call('capture')->assertHasNoErrors()
        ->assertSee('waits for a different person to verify');
    expect(SchoolLocation::query()->where('school_profile_id', $this->a['profile']->id)->where('status', 'pending')->value('method'))->toBe(CaptureMethod::Manual);
});

test('the capture form asks to confirm plausibility warnings before saving', function () {
    Livewire::actingAs(Maps::staff(['onboarding.manage']), 'platform');

    $page = Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])
        ->set('latitude', '-10.052000')->set('longitude', '5.882000')->call('capture')->assertHasErrors('confirm_warnings')
        ->assertSee('swapped');
    expect(SchoolLocation::query()->where('status', 'pending')->where('school_profile_id', $this->a['profile']->id)->exists())->toBeFalse();
    $page->set('confirm_warnings', true)->call('capture')->assertHasNoErrors();
});

test('the school location page: a viewer cannot capture; an unauthorized user gets 403, never a 404', function () {
    Livewire::actingAs(Maps::staff(['map.view']), 'platform');
    Livewire::test(SchoolLocationPage::class, ['code' => $this->a['code']])->assertOk()
        ->set('latitude', '5.882000')->set('longitude', '-10.052000')->call('capture')->assertHasErrors('form');

    Livewire::actingAs(Maps::staff(['onboarding.approve']), 'platform');
    Livewire::test(SchoolLocationPage::class, ['code' => '99999999'])->assertForbidden();
});

test('the releases page shows the release list and that the public map is off (EV-12)', function () {
    Livewire::actingAs(Maps::staff(['map.view']), 'platform');

    Livewire::test(MapReleasesPage::class)->assertOk()->assertSee('EV-12');
});

test('a school administrator proposes and withdraws a correction from the school page', function () {
    $admin = Identities::schoolUser($this->a['tenant'], [], ['school_administrator' => null]);

    Identities::in($this->a['tenant'], function () use ($admin) {
        Livewire::actingAs($admin, 'school');
        $page = Livewire::test(LocationCorrectionPage::class)->assertOk()->assertSee('5.880000')
            ->set('latitude', '5.879000')->set('longitude', '-10.049000')->set('reason', 'The pin is on the old building')
            ->call('submit')->assertHasNoErrors();
        $pending = SchoolLocation::query()->where('status', 'pending')->where('school_profile_id', $this->a['profile']->id)->sole();
        $page->call('withdraw', $pending->id)->assertHasNoErrors();
        expect($pending->refresh()->status)->toBe(LocationStatus::Withdrawn);
    });
});

test('a school user without location.propose_correction is refused the school location page', function () {
    $teacher = Identities::schoolUser($this->a['tenant'], [], ['teacher' => null]);

    Identities::in($this->a['tenant'], function () use ($teacher) {
        Livewire::actingAs($teacher, 'school');
        Livewire::test(LocationCorrectionPage::class)->assertForbidden();
    });
});

test('a District Education Officer\'s dashboard has a working map widget, not a placeholder (D14-3)', function () {
    config(['alt.ui.dev_placeholders' => false]);
    Identities::centralCatalog();
    $deo = Registries::governanceUser('DEO Buchanan');
    $deo->roles()->attach(CentralRole::query()->where('key', 'district_education_officer')->value('id'));
    app(GovernanceAssignments::class)->assign(Registries::actor(), $deo, GovernanceRole::Deo,
        $this->districtA->id, CarbonImmutable::now('UTC')->startOfDay(), null, false, 'Appointed');
    Identities::fullySignedIn($deo);

    $this->get(route('governance.home'))->assertOk()
        ->assertSee('data-widget="deo.map"', false)->assertSee(route('governance.map'), false)->assertDontSee('Coming in Prompt 14');
    $this->get(route('governance.map'))->assertOk()->assertSee('Buchanan Upper Basic School')->assertDontSee('Voinjama Multilateral School');
});
