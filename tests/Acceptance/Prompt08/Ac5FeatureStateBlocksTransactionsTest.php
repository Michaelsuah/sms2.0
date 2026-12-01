<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Runtime\FeatureState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanComponent;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// AC5 (§33.6 "Feature-state tests: inactive and read-only modules block new transactions server-side", FEA-03,
// FEA-04). A sample module that exists only in the test suite (tests/Fixtures/FeatureManagement/SampleModule) is used
// through its routes, its Livewire screen and a permission-guarded route, in each state.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleModule::routes();
    $this->admin = Features::platformUser();
    $this->school = Features::sampleSchool('ac5');
    Identities::in($this->school, fn () => SampleModule::add('Existing loan'));
});

function inSampleSchool($test, Closure $work): mixed
{
    return Identities::in($test->school, $work);
}

test('§33.6 Active: reads and new transactions are allowed', function () {
    Features::activate($this->admin, $this->school);

    inSampleSchool($this, function () {
        $this->getJson('/_p08/loans')->assertOk()->assertJson(['loans' => 1]);
        $this->postJson('/_p08/loans', ['title' => 'Atlas'])->assertCreated();
        expect(SampleModule::count())->toBe(2);
    });
});

test('§33.6 Read-only: view, print and export allowed; a new transaction is refused (403) and nothing is written', function () {
    Features::activate($this->admin, $this->school);
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);

    inSampleSchool($this, function () {
        $this->getJson('/_p08/loans')->assertOk()->assertJson(['loans' => 1]);
        $this->get('/_p08/loans/print')->assertOk()->assertSee('Printable list of 1 loans');
        $this->postJson('/_p08/loans', ['title' => 'Atlas'])->assertForbidden()->assertJson(['title' => 'Read-only']);
        $this->post('/_p08/loans', ['title' => 'Atlas'])->assertForbidden()->assertSee('read-only for your school');
        expect(SampleModule::count())->toBe(1);
    });
});

test('§33.6 Inactive: reads and new transactions are refused (404, friendly page); the records are untouched', function () {
    Features::activate($this->admin, $this->school);
    Features::deactivate($this->admin, $this->school, FeatureState::Inactive);

    inSampleSchool($this, function () {
        $this->get('/_p08/loans')->assertNotFound()->assertSee('not active for your school')->assertSee('not deleted');
        $this->postJson('/_p08/loans', ['title' => 'Atlas'])->assertNotFound();
        expect(SampleModule::count())->toBe(1);
    });
});

test('§33.6 never activated (no state row) behaves as Inactive', function () {
    inSampleSchool($this, function () {
        $this->getJson('/_p08/loans')->assertNotFound();
        $this->postJson('/_p08/loans')->assertNotFound();
        expect(SampleModule::count())->toBe(1);
    });
});

test('§33.6 Livewire: a component of an inactive module cannot be mounted; in Read-only its write action is refused', function () {
    // Livewire turns the refusal (FeatureUnavailable, an HTTP exception) into the response status.
    inSampleSchool($this, fn () => Livewire::test(SampleLoanComponent::class)->assertStatus(404));

    Features::activate($this->admin, $this->school);
    inSampleSchool($this, function () {
        $component = Livewire::test(SampleLoanComponent::class);
        $component->call('save');
        expect(SampleModule::count())->toBe(2);
    });

    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);
    inSampleSchool($this, function () {
        Livewire::test(SampleLoanComponent::class)->assertSee('Loans: 2')->call('save')->assertStatus(403);
        expect(SampleModule::count())->toBe(2);
    });
});

test('§33.6 the permission route middleware is feature-aware too: GET needs view, POST needs write (P07-F4)', function () {
    $librarian = Identities::schoolUser($this->school, [], ['librarian' => null]);
    Route::middleware(['web', 'authz.permission:school,library.manage'])->get('/_p08/perm', fn () => 'ok');
    Route::middleware(['web', 'authz.permission:school,library.manage'])->post('/_p08/perm', fn () => 'ok');

    $call = fn (string $method) => inSampleSchool($this, function () use ($librarian, $method) {
        $this->actingAs($librarian, 'school');

        return $this->call($method, '/_p08/perm')->getStatusCode();
    });

    expect([$call('GET'), $call('POST')])->toBe([404, 404]);

    Features::activate($this->admin, $this->school);
    expect([$call('GET'), $call('POST')])->toBe([200, 200]);

    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly);
    expect([$call('GET'), $call('POST')])->toBe([200, 403]);
});
