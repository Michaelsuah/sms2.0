<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Livewire\BulkActivation;
use App\Modules\FeatureManagement\Livewire\FeatureCatalogPage;
use App\Modules\FeatureManagement\Livewire\FeatureHistory;
use App\Modules\FeatureManagement\Livewire\PlansPage;
use App\Modules\FeatureManagement\Livewire\SchoolFeatures;
use App\Modules\FeatureManagement\Livewire\SchoolList;
use App\Modules\FeatureManagement\Livewire\SchoolModules;
use App\Modules\FeatureManagement\Models\ChangeRequestStatus;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\FeatureManagement\Models\Plan;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Requests\ChangeRequestService;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanComponent;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// Prompt 08 tasks 9 and 10 (§8.7.2, §8.4.1, FEA-02): platform screens and the school's view and change requests.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleModule::registerPendingItems();
    $this->admin = Features::platformUser(['features.activate', 'plans.manage']);
    $this->school = Features::sampleSchool('screens');
});

test('platform screens render for a holder of features.activate and refuse everyone else', function () {
    foreach ([FeatureCatalogPage::class, SchoolList::class, BulkActivation::class, FeatureHistory::class] as $screen) {
        Livewire::actingAs($this->admin, 'platform')->test($screen)->assertOk();
    }
    Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => $this->school->key])->assertOk()->assertSee('Library Management');
    Livewire::actingAs($this->admin, 'platform')->test(PlansPage::class)->assertOk();

    $other = Features::platformUser(['audit.view']);
    Livewire::actingAs($other, 'platform')->test(FeatureCatalogPage::class)->assertForbidden();
    Livewire::actingAs($other, 'platform')->test(SchoolFeatures::class, ['school' => $this->school->key])->assertForbidden();
    Livewire::actingAs(Features::platformUser(['features.activate']), 'platform')->test(PlansPage::class)->assertForbidden();
});

test('the catalog screen shows release status, dependencies and adoption', function () {
    Features::activate($this->admin, $this->school);

    Livewire::actingAs($this->admin, 'platform')->test(FeatureCatalogPage::class)
        ->assertSee('Live Virtual Classroom')->assertSee('learning')->assertSee('Pilot')
        ->set('releaseKey', 'library')->set('releaseStatus', 'generally_available')->set('releaseReason', 'Pilot finished')
        ->call('setRelease')->assertHasNoErrors()->assertSee('Release status changed');
});

test('school screen: grant, activate, preview with pending item, confirm with a cancellation, history', function () {
    Identities::in($this->school, fn () => SampleModule::add('Requested book', 'pending'));

    $page = Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => $this->school->key]);
    $page->set('activateKey', 'library')->set('activateReason', 'Pilot')->call('activate')->assertHasErrors('activate'); // not entitled

    $page->set('overrideKey', 'library')->set('overrideEffect', 'grant')->set('overrideReason', 'Pilot agreement')->call('addOverride')->assertHasNoErrors();
    $page->set('activateKey', 'library')->set('activateReason', 'Pilot')->call('activate')->assertHasNoErrors()->assertSee('Activated.');

    $page->set('deactivateKey', 'library')->set('deactivateTarget', 'inactive')->call('previewDeactivation')->assertHasNoErrors()
        ->assertSee('Pending items: 1')->assertSee('Pending loan request');

    $ref = array_key_first(app(ActivationService::class)->preview($this->school, $page->get('previewId'))->pendingItems);
    $page->call('confirmDeactivation')->assertHasErrors('deactivate');
    $page->set("resolutions.{$ref}.action", 'cancel')->set("resolutions.{$ref}.reason", 'Library closed')->set('deactivateReason', 'Closed for repairs')
        ->call('confirmDeactivation')->assertHasNoErrors();

    expect(app(RuntimeFeatureGate::class)->stateFor($this->school, 'library'))->toBe(FeatureState::Inactive);
    $page->call('$refresh')->assertSee('Closed for repairs');
});

test('the school id is never sent to the browser; an unknown school key is 404', function () {
    Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => $this->school->key])->assertDontSee($this->school->id);
    Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => 'nope'])->assertNotFound();
});

test('bulk screen reports a result per school', function () {
    $second = Features::sampleSchool('screens-2');
    Livewire::actingAs($this->admin, 'platform')->test(BulkActivation::class)
        ->set('featureKey', 'library')->set('mode', 'schools')->set('schools', [$this->school->key, $second->key])
        ->set('action', 'activate')->set('reason', 'Term rollout')->call('run')
        ->assertSee($this->school->key)->assertSee('not entitled');
});

test('plans screen creates a plan and saves its entitlements', function () {
    Livewire::actingAs($this->admin, 'platform')->test(PlansPage::class)
        ->set('newKey', 'standard')->set('newName', 'Standard')->call('createPlan')->assertHasNoErrors()
        ->set('selected', ['library'])->set('reason', 'Standard bundle')->call('saveEntitlements')->assertHasNoErrors();

    expect(Plan::query()->where('key', 'standard')->sole()->featureKeys())->toBe(['library']);
});

test('the school sees its modules and requests a change; it can never change a state itself (§8.4.1)', function () {
    $principal = Identities::schoolUser($this->school, [], ['principal' => null]);

    Identities::in($this->school, function () use ($principal) {
        Livewire::actingAs($principal, 'school')->test(SchoolModules::class)->assertOk()
            ->assertSee('Student Management')->assertSee('Library Management')
            ->set('featureKey', 'library')->set('change', 'activate')->set('reason', 'We opened a library room')
            ->call('submit')->assertHasNoErrors()->assertSee('sent to AfroLandTech')
            ->call('submit')->assertHasErrors('request'); // duplicate open request

        expect(TenantAuditEvent::query()->where('action', 'features.change_requested')->sole()->actor_id)->toBe($principal->id);
    });

    $request = FeatureChangeRequest::query()->sole();
    expect($request->tenant_id)->toBe($this->school->id)->and($request->requested_by)->toBe($principal->id)
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->school, 'library'))->toBe(FeatureState::Inactive)
        ->and(TenantFeatureStateChange::query()->count())->toBe(0);

    Livewire::actingAs($this->admin, 'platform')->test(FeatureHistory::class)->assertSee('We opened a library room')
        ->set("notes.{$request->id}", 'Approved for next term')->call('decide', $request->id, true)->assertHasNoErrors();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)->and($request->decided_by)->toBe($this->admin->id);
});

test('a school user without features.request is refused, on the screen and in the service', function () {
    $teacher = Identities::schoolUser($this->school, [], ['teacher' => null]);

    Identities::in($this->school, function () use ($teacher) {
        Livewire::actingAs($teacher, 'school')->test(SchoolModules::class)->assertForbidden();
        expect(fn () => app(ChangeRequestService::class)->submit($teacher, 'library', 'activate', 'Please switch it on'))->toThrow(AuthorizationException::class);
    });
});

test('a Livewire request after deactivation is refused even though the page was opened while active (hydrate)', function () {
    Features::activate($this->admin, $this->school);
    $page = Identities::in($this->school, fn () => Livewire::test(SampleLoanComponent::class)->assertOk());

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);
    Identities::in($this->school, fn () => $page->call('save')->assertNotFound());
    expect(Identities::in($this->school, fn () => SampleModule::count()))->toBe(0);
});

test('a request can be withdrawn only by the person who made it, not by another user of the same school', function () {
    $principal = Identities::schoolUser($this->school, [], ['principal' => null]);
    $admin = Identities::schoolUser($this->school, [], ['school_administrator' => null]);

    Identities::in($this->school, function () use ($principal, $admin) {
        app(ChangeRequestService::class)->submit($principal, 'library', 'activate', 'We opened a library room');
        $request = FeatureChangeRequest::query()->sole();

        Livewire::actingAs($admin, 'school')->test(SchoolModules::class)->call('withdraw', $request->id)->assertForbidden();
        expect($request->refresh()->status)->toBe(ChangeRequestStatus::Open);

        Livewire::actingAs($principal, 'school')->test(SchoolModules::class)->call('withdraw', $request->id)->assertOk();
        expect($request->refresh()->status)->toBe(ChangeRequestStatus::Withdrawn);
    });
});

test('the permission middleware refuses a permission that is not in the catalog (403) before any feature check', function () {
    $principal = Identities::schoolUser($this->school, [], ['principal' => null]);
    Route::middleware(['web', 'authz.permission:school,no.such_permission'])->get('/_p08/unknown', fn () => 'ok');

    Identities::in($this->school, function () use ($principal) {
        $this->actingAs($principal, 'school');
        $this->get('/_p08/unknown')->assertForbidden();
    });
});

test('an unknown feature key is refused for every action, archive export included', function () {
    Identities::in($this->school, fn () => expect(app(RuntimeFeatureGate::class)->permits('no.such', FeatureAction::ArchiveExport))->toBeFalse()
        ->and(app(RuntimeFeatureGate::class)->permits('library', FeatureAction::ArchiveExport))->toBeTrue());
});
