<?php

declare(strict_types=1);

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Livewire\School\SupportLogPage;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\PlatformAdmin\Livewire\SchoolDetail;
use App\Modules\PlatformAdmin\Livewire\SupportView;
use App\Modules\PlatformAdmin\Support\SupportSessions;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Onboarding\Onboarding;

// AC4 (AUZ-05, §8.4, §16.1): support access is time-limited, reasoned, and audited in both places (platform log and
// the school's own log, which the school sees).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->record = Onboarding::provisioned();
    $this->tenant = Onboarding::tenant($this->record);
    $this->code = School::query()->findOrFail($this->record->school_id)->code;
    $this->staff = Onboarding::staff(['support.access']);
    $this->sessions = app(SupportSessions::class);
});

test('AC4: support access needs support.access and a written reason, and lasts at most the configured time', function () {
    expect(fn () => $this->sessions->start(Onboarding::staff(['onboarding.manage']), $this->tenant, 'Help with set-up questions', 30))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->sessions->start($this->staff, $this->tenant, 'short', 30))->toThrow(OnboardingRefused::class, 'reason')
        ->and(fn () => $this->sessions->start($this->staff, $this->tenant, 'Help with set-up questions', 121))->toThrow(OnboardingRefused::class, 'minutes')
        ->and(SupportSessionRecord::query()->count())->toBe(0);

    $session = $this->sessions->start($this->staff, $this->tenant, 'Help with set-up questions', 30);
    expect($session->expires_at->diffInMinutes($session->started_at, true))->toEqual(30.0)
        ->and(app(TenantContext::class)->tenantId())->toBeNull(); // nothing stays resolved after starting
});

test('AC4: starting and ending are audited in the platform log AND in the school log, which the school can see', function () {
    $session = $this->sessions->start($this->staff, $this->tenant, 'Investigating a sign-in problem reported by the school', 30);
    $this->sessions->end($this->staff, $session);

    $platform = AuditEvent::query()->where('tenant_key', $this->tenant->key)->where('action', 'like', 'support.%')->pluck('action')->all();
    expect($platform)->toContain('support.access_started', 'support.access_ended');

    Identities::in($this->tenant, function () {
        expect(TenantAuditEvent::query()->where('action', 'like', 'support.%')->pluck('action')->all())->toContain('support.access_started', 'support.access_ended')
            ->and(TenantAuditEvent::query()->where('action', 'support.access_started')->value('reason'))->toBe('Investigating a sign-in problem reported by the school');

        $admin = Identities::schoolUser($this->tenant, [], ['school_administrator' => null]);
        Livewire::actingAs($admin, 'school');
        Livewire::test(SupportLogPage::class)->assertOk()->assertSee('Access started')->assertSee('Access ended')->assertSee('Investigating a sign-in problem');
    });
});

test('AC4: a session expires on time: reads are refused afterwards and the school log records the expiry', function () {
    $session = $this->sessions->start($this->staff, $this->tenant, 'Checking the setup checklist with the school', 5);
    expect($this->sessions->read($this->staff, $session, fn () => SchoolUser::query()->count()))->toBe(1);

    $this->travel(6)->minutes();

    expect(fn () => $this->sessions->read($this->staff, $session, fn () => SchoolUser::query()->count()))->toThrow(OnboardingRefused::class, 'ended')
        ->and($session->refresh()->end_reason)->toBe('expired')
        ->and(AuditEvent::query()->where('tenant_key', $this->tenant->key)->where('action', 'support.access_expired')->exists())->toBeTrue();
    Identities::in($this->tenant, fn () => expect(TenantAuditEvent::query()->where('action', 'support.access_expired')->exists())->toBeTrue());
});

test('AC4: the scheduled command closes sessions nobody opened again', function () {
    $this->sessions->start($this->staff, $this->tenant, 'Checking the setup checklist with the school', 2);
    $this->travel(3)->minutes();

    $this->artisan('support:close-expired')->assertSuccessful();

    expect(SupportSessionRecord::query()->whereNull('ended_at')->count())->toBe(0);
});

test('AC4: the support view is read-only, owner-only, and started with a reason from the school page', function () {
    Livewire::actingAs($this->staff, 'platform');
    Livewire::test(SchoolDetail::class, ['code' => $this->code])
        ->set('supportReason', 'Helping the bursar find the fee screen')->set('supportMinutes', '15')
        ->call('startSupport')->assertHasNoErrors()->assertRedirect();
    $session = SupportSessionRecord::query()->sole();

    Livewire::test(SupportView::class, ['session' => $session->id])->assertOk()->assertSee('Read-only')->assertSee('Setup steps done');
    Livewire::actingAs(Onboarding::staff(['support.access']), 'platform');
    Livewire::test(SupportView::class, ['session' => $session->id])->assertNotFound();
});
