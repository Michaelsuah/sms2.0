<?php

declare(strict_types=1);

use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\ProfileChanges;
use App\Modules\Onboarding\Livewire\School\SchoolProfilePage;
use App\Modules\Onboarding\Models\PrincipalContact;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Models\SchoolProfileHistory;
use App\Modules\Registry\Models\School;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Onboarding\Onboarding;

// AC5 (PLT-03, §8.5 "source of truth"): schools view their own profile and submit change requests, which AfroLandTech
// applies through an audited workflow.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->record = Onboarding::provisioned(overrides: ['school_name' => 'Kakata Mission School']);
    $this->tenant = Onboarding::tenant($this->record);
    $this->admin = Identities::schoolUser($this->tenant, [], ['school_administrator' => null]);
    $this->profile = SchoolProfile::forTenant($this->tenant->id);
});

test('AC5: the school administrator sees the own profile read-only, without the Principal\'s contact details', function () {
    Identities::in($this->tenant, function () {
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(SchoolProfilePage::class)->assertOk()->assertSee('Kakata Mission School')
            ->assertSee(School::query()->findOrFail($this->record->school_id)->code)->assertSee('Musu Kollie')
            ->assertDontSee('+231 770 000 001')->assertDontSee('principal@demo-mission.example')
            ->call('confirmProfile');
        expect(SetupChecklistItem::query()->where('key', 'school_profile')->value('status'))->toBe('done');
    });
});

test('AC5: a new Principal request is applied by AfroLandTech: dated history, audit in both logs, outcome visible to the school', function () {
    Identities::in($this->tenant, function () {
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(SchoolProfilePage::class)->set('field', 'principal')->set('name', 'Comfort Gbelee')->set('phone', '+231 880 000 002')
            ->set('message', 'Our Principal retired in November.')->call('submit')->assertHasNoErrors()->assertSee('was sent to AfroLandTech');
    });
    $request = ProfileChangeRequest::query()->sole();
    expect($request->status)->toBe('submitted')->and($request->requested_by_ref)->toBe($this->admin->opaqueRef());

    $this->travel(1)->days();
    app(ProfileChanges::class)->apply(Onboarding::staff(['onboarding.manage']), $request, 'Confirmed by phone with the school board');

    $principals = PrincipalContact::query()->where('school_profile_id', $this->profile->id)->orderBy('effective_from')->get();
    expect($request->refresh()->status)->toBe('applied')
        ->and($principals->pluck('name')->all())->toBe(['Musu Kollie', 'Comfort Gbelee'])
        ->and($principals[0]->effective_to)->not->toBeNull()->and($principals[1]->effective_to)->toBeNull()
        ->and(SchoolProfileHistory::query()->where('change_request_id', $request->id)->exists())->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'profile.change_applied')->where('tenant_key', $this->tenant->key)->exists())->toBeTrue();

    Identities::in($this->tenant, function () {
        expect(TenantAuditEvent::query()->whereIn('action', ['profile.change_requested', 'profile.change_applied'])->count())->toBe(2);
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(SchoolProfilePage::class)->assertSee('Applied')->assertSee('Confirmed by phone with the school board')->assertSee('Comfort Gbelee');
    });
});

test('AC5: AfroLandTech can decline with a reason; a decided request cannot be decided again', function () {
    $request = Identities::in($this->tenant, fn () => app(ProfileChanges::class)->submit($this->admin, 'estimated_enrolment', ['estimated_enrolment' => 650], null));
    $staff = Onboarding::staff(['onboarding.manage']);

    app(ProfileChanges::class)->decline($staff, $request, 'Send the new figure with the next term report');

    expect($request->refresh()->status)->toBe('declined')->and($this->profile->refresh()->estimated_enrolment)->toBe(420)
        ->and(fn () => app(ProfileChanges::class)->apply($staff, $request, 'Changed my mind'))->toThrow(OnboardingRefused::class, 'already decided');
});

test('AC5: a name change also needs registry.manage, because the official name lives in the registry', function () {
    $request = Identities::in($this->tenant, fn () => app(ProfileChanges::class)->submit($this->admin, 'school_name', ['name' => 'Kakata Mission High School'], null));

    expect(fn () => app(ProfileChanges::class)->apply(Onboarding::staff(['onboarding.manage']), $request, 'Name confirmed'))->toThrow(OnboardingRefused::class, 'registry.manage');
    app(ProfileChanges::class)->apply(Onboarding::staff(['onboarding.manage', 'registry.manage']), $request, 'Name confirmed by certificate');

    expect(School::query()->findOrFail($this->record->school_id)->name)->toBe('Kakata Mission High School');
});

test('AC5: only staff with profile.request_change may ask, and a request is validated', function () {
    $teacher = Identities::schoolUser($this->tenant, [], ['teacher' => null]);
    Identities::in($this->tenant, function () use ($teacher) {
        Livewire::actingAs($teacher, 'school');
        Livewire::test(SchoolProfilePage::class)->assertForbidden();

        expect(fn () => app(ProfileChanges::class)->submit($this->admin, 'principal', ['name' => ''], null))->toThrow(ValidationException::class)
            ->and(fn () => app(ProfileChanges::class)->submit($this->admin, 'other', [], ''))->toThrow(OnboardingRefused::class);
    });
});
