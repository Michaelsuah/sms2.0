<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Livewire\OnboardingRecordPage;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Onboarding\Onboarding;

// AC1 (PLT-02, §8.5 Figure 6, §15.7): onboarding requires approval; applications never create tenants.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->district = Onboarding::district();
    $this->service = app(OnboardingService::class);
});

test('AC1: a public application creates a Draft only, never a tenant, and the applicant is told it was received', function () {
    $tenants = Tenant::query()->count();

    $record = $this->service->createFromApplication(Onboarding::data($this->district));

    expect($record->status)->toBe(OnboardingStatus::Draft)->and($record->source)->toBe('application')
        ->and($record->tenant_id)->toBeNull()->and($record->school_id)->toBeNull()
        ->and(Tenant::query()->count())->toBe($tenants)
        ->and(app(OnboardingNotifier::class)->sent())->toContain(['reference' => $record->reference, 'event' => OnboardingNotifier::RECEIVED])
        ->and(AuditEvent::query()->where('action', 'onboarding.application_received')->exists())->toBeTrue();
});

test('AC1: a draft or submitted record cannot be provisioned', function () {
    $maker = Onboarding::staff(['onboarding.manage']);
    $provisioner = Onboarding::staff(['tenant.provision']);
    $record = $this->service->createDraft($maker, Onboarding::data($this->district));

    expect(fn () => $this->service->startProvisioning($provisioner, $record))->toThrow(OnboardingRefused::class);
    $this->service->submit($maker, $record);
    expect(fn () => $this->service->startProvisioning($provisioner, $record))->toThrow(OnboardingRefused::class)
        ->and(ProvisioningRun::query()->count())->toBe(0)->and(Tenant::query()->count())->toBe(0);
});

test('AC1: only a holder of onboarding.approve approves, never the person who prepared or submitted the record (D12-1)', function () {
    $maker = Onboarding::staff(['onboarding.manage', 'onboarding.approve']);
    $record = $this->service->createDraft($maker, Onboarding::data($this->district));
    $this->service->submit($maker, $record);

    expect(fn () => $this->service->approve($maker, $record))->toThrow(OnboardingRefused::class, 'another administrator')
        ->and(fn () => $this->service->approve(Onboarding::staff(['onboarding.manage']), $record))->toThrow(AuthorizationException::class);

    $checker = Onboarding::staff(['onboarding.approve']);
    $this->service->approve($checker, $record, 'Documents checked on the visit');

    $event = AuditEvent::query()->where('action', 'onboarding.approved')->firstOrFail();
    expect($record->refresh()->status)->toBe(OnboardingStatus::Approved)->and($record->decided_by)->toBe($checker->id)
        ->and($event->actor_id)->toBe($checker->id)->and($event->reason)->toBe('Documents checked on the visit');
});

test('AC1: an incomplete record cannot be submitted, and a rejected record can never be provisioned', function () {
    $maker = Onboarding::staff(['onboarding.manage']);
    $incomplete = $this->service->createDraft($maker, ['school_name' => 'Half Done School']);
    expect(fn () => $this->service->submit($maker, $incomplete))->toThrow(ValidationException::class);

    $record = $this->service->createDraft($maker, Onboarding::data($this->district));
    $this->service->submit($maker, $record);
    $this->service->reject(Onboarding::staff(['onboarding.approve']), $record, 'School not yet registered with the education office');

    expect($record->refresh()->status)->toBe(OnboardingStatus::Rejected)
        ->and(fn () => $this->service->startProvisioning(Onboarding::staff(['tenant.provision']), $record))->toThrow(OnboardingRefused::class, 'rejected')
        ->and(app(OnboardingNotifier::class)->sent())->toContain(['reference' => $record->reference, 'event' => OnboardingNotifier::DECLINED]);
});

test('AC1: the provisioning run itself refuses a record without an approval, even if its status was tampered with', function () {
    $maker = Onboarding::staff(['onboarding.manage']);
    $record = $this->service->createDraft($maker, Onboarding::data($this->district));
    $record->forceFill(['status' => OnboardingStatus::Provisioning])->save(); // bypasses the service on purpose
    $run = new ProvisioningRun;
    $run->forceFill(['onboarding_record_id' => $record->id, 'started_by' => Onboarding::staff(['tenant.provision'])->id]);
    app(ProvisionSchool::class)->createSteps($run);

    $result = app(ProvisionSchool::class)->run($run->id);

    expect($result->status)->toBe(ProvisioningRun::FAILED)->and($result->last_error)->toContain('no approval')
        ->and(Tenant::query()->count())->toBe(0)->and(OnboardingRecord::query()->whereNotNull('school_id')->count())->toBe(0);
});

test('AC1 (S12-2): someone who changed another person\'s draft cannot approve it either', function () {
    $maker = Onboarding::staff(['onboarding.manage']);
    $editorApprover = Onboarding::staff(['onboarding.manage', 'onboarding.approve', 'onboarding.contacts_view']);
    $record = $this->service->createDraft($maker, Onboarding::data($this->district));
    $this->service->update($editorApprover, $record, ['admin_email' => 'takeover@example.test'] + Onboarding::data($this->district));
    $this->service->submit($maker, $record);

    expect(fn () => $this->service->approve($editorApprover, $record))->toThrow(OnboardingRefused::class, 'another administrator')
        ->and($record->refresh()->status)->toBe(OnboardingStatus::Submitted);
});

test('AC1 (Q-127, S12-3): an approver without contact access sees the future administrator\'s email, and that view is audited', function () {
    $maker = Onboarding::staff(['onboarding.manage']);
    $record = $this->service->createDraft($maker, Onboarding::data($this->district));
    $this->service->submit($maker, $record);
    $approver = Onboarding::staff(['onboarding.approve']);

    Livewire\Livewire::actingAs($approver, 'platform');
    Livewire\Livewire::test(OnboardingRecordPage::class, ['reference' => $record->reference])
        ->assertSee($record->admin_email)->assertDontSee('Musu Kollie')->assertDontSee('+231 770 000 001');
    expect(AuditEvent::query()->where('action', 'onboarding.admin_email_viewed')->where('actor_id', $approver->id)->where('sensitive_read', true)->exists())->toBeTrue();
});
