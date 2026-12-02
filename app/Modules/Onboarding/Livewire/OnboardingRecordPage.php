<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Onboarding\Models\ProvisioningRun;
use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\Registry\Models\School;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One onboarding record (Prompt 12 tasks 1, 3, 4; AC1, AC2): its profile, the duplicate-name warning (Q-026), and
 * the next action the signed-in person may take: submit (onboarding.manage), approve or reject (onboarding.approve,
 * never the preparer: D12-1), start or resume set-up (tenant.provision). Set-up progress refreshes itself while the
 * queue works. Contacts and photos show only to holders of onboarding.contacts_view; each such view is audited.
 */
#[Title('Onboarding record')]
final class OnboardingRecordPage extends ConsoleScreen
{
    #[Locked]
    public string $reference = '';

    public string $note = '';

    public string $rejectReason = '';

    protected function permissions(): array
    {
        return [OnboardingAuthority::MANAGE, OnboardingAuthority::APPROVE, OnboardingAuthority::PROVISION];
    }

    public function mount(string $reference): void
    {
        $this->authorizeBeforeLookup();
        $record = $this->record($reference);
        $this->reference = $record->reference;
        if ($this->can(OnboardingAuthority::CONTACTS)) {
            app(AuditLogger::class)->recordRead('onboarding.contacts_viewed', $record, actor: AuditActor::fromUser($this->actor()));
        } elseif ($this->can(OnboardingAuthority::APPROVE) && $record->status === OnboardingStatus::Submitted) {
            // Q-127 safe default (security review S12-3): an approver sees the email that will become the School
            // Administrator's sign-in, so they can check it before approving. Only that field; audited.
            app(AuditLogger::class)->recordRead('onboarding.admin_email_viewed', $record, actor: AuditActor::fromUser($this->actor()));
        }
    }

    public function submit(OnboardingService $service): void
    {
        $this->attempt(fn () => $service->submit($this->actor(), $this->record($this->reference)), 'Sent for approval. Another administrator must approve it.');
    }

    public function approve(OnboardingService $service): void
    {
        $this->attempt(fn () => $service->approve($this->actor(), $this->record($this->reference), $this->note), 'Approved. The school can now be set up.');
        $this->note = '';
    }

    public function reject(OnboardingService $service): void
    {
        $this->attempt(fn () => $service->reject($this->actor(), $this->record($this->reference), $this->rejectReason), 'Rejected. Tell the applicant: automatic notices start with Prompt 18.', 'rejectReason');
        $this->rejectReason = '';
    }

    public function provision(OnboardingService $service): void
    {
        $this->attempt(fn () => $service->startProvisioning($this->actor(), $this->record($this->reference)), 'Set-up has started. This page shows each step as it finishes.');
    }

    public function render(OnboardingService $service): View
    {
        $record = $this->record($this->reference);
        $run = $record->run()->with('steps')->first();
        $actor = $this->actor();

        return view('platform-admin::livewire.onboarding-record', [
            'record' => $record,
            'run' => $run,
            'labels' => ProvisionSchool::STEPS,
            'similar' => in_array($record->status, [OnboardingStatus::Draft, OnboardingStatus::Submitted], true) ? $service->similarSchools($record) : [],
            'levels' => $record->levelNames(),
            'school' => $record->school_id === null ? null : School::query()->find($record->school_id),
            'contacts' => $this->can(OnboardingAuthority::CONTACTS),
            'approverEmail' => ! $this->can(OnboardingAuthority::CONTACTS) && $this->can(OnboardingAuthority::APPROVE) && $record->status === OnboardingStatus::Submitted
                ? $record->admin_email : null,
            'mayEdit' => $record->status->editable() && $this->can(OnboardingAuthority::MANAGE),
            'maySubmit' => $record->status === OnboardingStatus::Draft && $this->can(OnboardingAuthority::MANAGE),
            'mayDecide' => $record->status === OnboardingStatus::Submitted && $this->can(OnboardingAuthority::APPROVE),
            'preparedByMe' => $record->preparedBy($actor->id),
            'mayProvision' => $this->can(OnboardingAuthority::PROVISION) && ($record->status === OnboardingStatus::Approved
                || ($record->status === OnboardingStatus::Provisioning && $run?->status === ProvisioningRun::FAILED)),
            'polling' => $run !== null && in_array($run->status, [ProvisioningRun::QUEUED, ProvisioningRun::RUNNING], true),
        ]);
    }

    private function record(string $reference): OnboardingRecord
    {
        return OnboardingRecord::query()->with(['county', 'district', 'category'])->where('reference', $reference)->first() ?? abort(404);
    }
}
