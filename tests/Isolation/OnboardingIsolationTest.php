<?php

declare(strict_types=1);

use App\Modules\Identity\Livewire\Activate;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\ProfileChanges;
use App\Modules\Onboarding\Directory\TransferDirectory;
use App\Modules\Onboarding\Livewire\School\SchoolProfilePage;
use App\Modules\Onboarding\Livewire\School\SupportLogPage;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\PlatformAdmin\Livewire\SchoolDetail;
use App\Modules\PlatformAdmin\Support\SupportSessions;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 12 §11 (TEN-03, AUZ-05, PLT-03): provisioning touches exactly one new school database; a school sees only its
// own profile and change requests; support sessions reach one school and expire; activation links stay in their school.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->messages = RecordingMessenger::install();
    $district = Onboarding::district();
    $this->a = Onboarding::provisioned($district, ['school_name' => 'Alpha Mission School']);
    $this->b = Onboarding::provisioned($district, ['school_name' => 'Bravo Public School']);
    $this->tenantA = Onboarding::tenant($this->a);
    $this->tenantB = Onboarding::tenant($this->b);
    $this->adminA = Identities::schoolUser($this->tenantA, [], ['school_administrator' => null]);
    $this->adminB = Identities::schoolUser($this->tenantB, [], ['school_administrator' => null]);
});

test('isolation: provisioning school B changed nothing in school A\'s database', function () {
    // School A has its invited administrator and the fixture administrator only; B's invitation went to B.
    expect(Identities::in($this->tenantA, fn () => SchoolUser::query()->where('email', $this->b->admin_email)->exists()))->toBeFalse()
        ->and(Identities::in($this->tenantB, fn () => SchoolUser::query()->where('email', $this->a->admin_email)->exists()))->toBeFalse()
        ->and($this->tenantA->database()->first()->database)->not->toBe($this->tenantB->database()->first()->database);
});

test('isolation: a school A administrator sees only A\'s profile and A\'s change requests', function () {
    Identities::in($this->tenantB, fn () => app(ProfileChanges::class)->submit($this->adminB, 'other', [], 'Bravo needs a new phone number listed'));

    Identities::in($this->tenantA, function () {
        expect(app(ProfileChanges::class)->ownProfile()->id)->toBe(SchoolProfile::forTenant($this->tenantA->id)->id)
            ->and(app(ProfileChanges::class)->ownRequests())->toHaveCount(0);
        Livewire::actingAs($this->adminA, 'school');
        Livewire::test(SchoolProfilePage::class)->assertSee('Alpha Mission School')->assertDontSee('Bravo Public School')->assertDontSee('Bravo needs');
    });
});

test('isolation: a school A administrator is refused while school B is resolved, and a request A submits lands on A', function () {
    Identities::in($this->tenantB, function () {
        Livewire::actingAs($this->adminA, 'school');
        Livewire::test(SchoolProfilePage::class)->assertForbidden();
        Livewire::test(SupportLogPage::class)->assertForbidden();
        expect(fn () => app(ProfileChanges::class)->submit($this->adminA, 'other', [], 'Trying from the wrong school'))->toThrow(AuthorizationException::class);
    });

    $request = Identities::in($this->tenantA, fn () => app(ProfileChanges::class)->submit($this->adminA, 'other', [], 'Please add our second campus'));
    expect($request->tenant_id)->toBe($this->tenantA->id)->and(ProfileChangeRequest::query()->where('tenant_id', $this->tenantB->id)->count())->toBe(0);
});

test('isolation: a change request of school B cannot be decided from school A\'s console page', function () {
    $request = Identities::in($this->tenantB, fn () => app(ProfileChanges::class)->submit($this->adminB, 'other', [], 'Bravo request'));
    $codeA = School::query()->findOrFail($this->a->school_id)->code;

    Livewire::actingAs(Onboarding::staff(['onboarding.manage']), 'platform');
    Livewire::test(SchoolDetail::class, ['code' => $codeA])->set('decision.'.$request->id, 'Applied from the wrong page')
        ->call('applyChange', $request->id)->assertNotFound();
    expect($request->refresh()->status)->toBe('submitted');
});

test('isolation: a support session opens only its own school and writes only to that school\'s log', function () {
    $staff = Onboarding::staff(['support.access']);
    $session = app(SupportSessions::class)->start($staff, $this->tenantA, 'Helping school A with sign-in questions', 10);

    $emails = app(SupportSessions::class)->read($staff, $session, fn () => SchoolUser::query()->pluck('email')->all());
    expect($emails)->toContain($this->a->admin_email)->not->toContain($this->b->admin_email)
        ->and(Identities::in($this->tenantB, fn () => TenantAuditEvent::query()->where('action', 'like', 'support.%')->count()))->toBe(0)
        ->and(Identities::in($this->tenantA, fn () => TenantAuditEvent::query()->where('action', 'support.access_started')->count()))->toBe(1);

    // Another staff member cannot use it; after expiry nobody can.
    expect(fn () => app(SupportSessions::class)->read(Onboarding::staff(['support.access']), $session, fn () => 1))->toThrow(AuthorizationException::class);
    $this->travel(11)->minutes();
    expect(fn () => app(SupportSessions::class)->read($staff, $session, fn () => 1))->toThrow(OnboardingRefused::class)
        ->and(SupportSessionRecord::query()->whereNull('ended_at')->count())->toBe(0);
});

test('isolation: an activation link of school A does not work under school B\'s code', function () {
    $link = $this->messages->for('account_activation_invitation')[0]->text;
    preg_match('/activate\/(\d{8})\/([A-Za-z0-9]{48})/', $link, $m);
    $codeB = School::query()->findOrFail($this->b->school_id)->code;

    Livewire::test(Activate::class, ['side' => 'school', 'token' => $m[2], 'school' => $codeB])->assertSee('not valid or has expired');
    Livewire::test(Activate::class, ['side' => 'school', 'token' => $m[2], 'school' => $m[1]])->assertSee('Choose a password');
});

test('isolation: the transfer directory shows only name, code, county and district, from central data only', function () {
    $rows = app(TransferDirectory::class)->search('Mission');

    expect($rows)->toHaveCount(1)->and(array_keys($rows[0]))->toBe(TransferDirectory::FIELDS)
        ->and($rows[0]['name'])->toBe('Alpha Mission School')
        ->and(collect($rows)->flatten()->implode(' '))->not->toContain('Musu')->not->toContain('@');

    // No school database is opened by the search.
    expect(app(TenantContext::class)->tenantId())->toBeNull();
});
