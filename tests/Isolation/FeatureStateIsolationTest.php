<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\EntitlementService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Livewire\SchoolFeatures;
use App\Modules\FeatureManagement\Livewire\SchoolModules;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\FeatureManagement\Models\OverrideEffect;
use App\Modules\FeatureManagement\Models\TenantFeatureOverride;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Preview\PreviewStore;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanJob;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// Prompt 08 §11 (TEN-06, FEA-03): feature states are per school, cache keys are school-prefixed, and activating a
// feature for school A changes nothing for school B. Every new path of the prompt has an A-vs-B test here.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleModule::registerPendingItems();
    SampleLoanJob::$ran = [];
    $this->admin = Features::platformUser();
    $this->a = Features::sampleSchool('iso-a');
    $this->b = Features::sampleSchool('iso-b');
});

test('isolation: activating a feature for A does not change B (state rows, gate inside each school)', function () {
    Features::activate($this->admin, $this->a);

    expect(TenantFeatureState::query()->where('tenant_id', $this->b->id)->count())->toBe(0)
        ->and(Identities::in($this->a, fn () => app(RuntimeFeatureGate::class)->permits('library', FeatureAction::Write)))->toBeTrue()
        ->and(Identities::in($this->b, fn () => app(RuntimeFeatureGate::class)->permits('library', FeatureAction::Write)))->toBeFalse()
        ->and(Identities::in($this->b, fn () => app(RuntimeFeatureGate::class)->permits('library', FeatureAction::View)))->toBeFalse();
});

test('isolation: cache keys are prefixed with the school and a change for A forgets only A', function () {
    $cache = app(FeatureStateCache::class);
    $gate = app(RuntimeFeatureGate::class);
    $gate->snapshot($this->a);
    $gate->snapshot($this->b);

    expect($cache->key($this->a->id))->toStartWith('t:'.$this->a->id.':features:')
        ->and($cache->key($this->b->id))->toStartWith('t:'.$this->b->id.':features:')
        ->and(cache()->has($cache->key($this->b->id)))->toBeTrue();

    Features::activate($this->admin, $this->a);

    expect(cache()->has(app(FeatureStateCache::class)->key($this->b->id)))->toBeTrue()
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->b, 'library'))->toBe(FeatureState::Inactive)
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->a, 'library'))->toBe(FeatureState::Active);
});

test('isolation: the impact preview of A holds only A\'s pending items and cannot be used for B', function () {
    Features::activate($this->admin, $this->a);
    Features::activate($this->admin, $this->b);
    $pendingA = Identities::in($this->a, fn () => SampleModule::add('A request', 'pending'));
    $pendingB = Identities::in($this->b, fn () => SampleModule::add('B request', 'pending'));

    $service = app(ActivationService::class);
    $id = $service->requestPreview($this->admin, $this->a, 'library', FeatureState::Inactive);

    expect(array_keys($service->preview($this->a, $id)->pendingItems))->toBe(['sample_loan:'.$pendingA])
        ->and(app(PreviewStore::class)->get($this->b->id, $id))->toBeNull()
        ->and(fn () => $service->deactivate($this->admin, $this->b, 'library', FeatureState::Inactive, 'Wrong school', $id, []))
        ->toThrow(FeatureChangeRefused::class, 'expired or belongs to another change');

    // Confirming A cancels A's item only.
    $service->deactivate($this->admin, $this->a, 'library', FeatureState::Inactive, 'Closing A', $id, ['sample_loan:'.$pendingA => ['action' => 'cancel', 'reason' => 'Closed']]);
    expect(Identities::in($this->b, fn () => SampleModule::db()->table(SampleModule::TABLE)->where('id', $pendingB)->value('status')))->toBe('pending')
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->b, 'library'))->toBe(FeatureState::Active);
});

test('isolation: a feature-aware job for B checks B\'s state, not the state of the school that dispatched it', function () {
    Features::activate($this->admin, $this->a);

    Identities::in($this->a, fn () => dispatch((new SampleLoanJob)->forTenant($this->b)));
    Identities::in($this->a, fn () => dispatch((new SampleLoanJob)->forCurrentTenant()));

    expect(SampleLoanJob::$ran)->toBe(['regular:'.$this->a->id]);
});

test('isolation: a change request lands on the requester\'s own school and each school sees only its own', function () {
    $principalA = Identities::schoolUser($this->a, [], ['principal' => null]);
    $principalB = Identities::schoolUser($this->b, [], ['principal' => null]);

    Identities::in($this->a, fn () => Livewire::actingAs($principalA, 'school')->test(SchoolModules::class)
        ->set('featureKey', 'library')->set('reason', 'Request from school A')->call('submit')->assertHasNoErrors());

    expect(FeatureChangeRequest::query()->sole()->tenant_id)->toBe($this->a->id);
    Identities::in($this->b, fn () => Livewire::actingAs($principalB, 'school')->test(SchoolModules::class)->assertDontSee('Request from school A'));

    // B cannot withdraw A's request.
    $request = FeatureChangeRequest::query()->sole();
    Identities::in($this->b, fn () => Livewire::actingAs($principalB, 'school')->test(SchoolModules::class)->call('withdraw', $request->id)->assertNotFound());
});

test('isolation: the routes of a module active in A answer 404 in B', function () {
    SampleModule::routes();
    Features::activate($this->admin, $this->a);

    Identities::in($this->a, fn () => $this->getJson('/_p08/loans')->assertOk());
    Identities::in($this->b, fn () => $this->getJson('/_p08/loans')->assertNotFound());
});

test('isolation: an override of A cannot be revoked from B\'s school page (no IDOR through the ID)', function () {
    app(EntitlementService::class)->override($this->admin, $this->a, 'library', OverrideEffect::Grant, 'Agreement A');
    $overrideA = TenantFeatureOverride::query()->where('tenant_id', $this->a->id)->sole();

    Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => $this->b->key])
        ->set('revokeReason', 'Trying another school')->call('revokeOverride', $overrideA->id)->assertNotFound();

    expect($overrideA->refresh()->revoked_at)->toBeNull();
});

test('isolation: the locked school and preview of a school page cannot be pointed at another school', function () {
    $page = Livewire::actingAs($this->admin, 'platform')->test(SchoolFeatures::class, ['school' => $this->a->key]);

    expect(fn () => $page->set('school', $this->b->key))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => $page->set('previewId', 'forged'))->toThrow(CannotUpdateLockedPropertyException::class);
});
