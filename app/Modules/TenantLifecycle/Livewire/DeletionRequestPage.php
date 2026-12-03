<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Livewire;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Classification\DataClassifications;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Models\DeletionEvidencePackage;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * The deletion approval screen (§9.10.8): the school, its lifecycle history, export records, the pre-deletion backup
 * reference and the classification summary, with the EV-01 block on academic records shown plainly. Submit (requester,
 * tenant.lifecycle), approve or reject (a Super Administrator and a tenant.approve_deletion holder, never the requester).
 */
#[Title('Deletion request')]
final class DeletionRequestPage extends ConsoleScreen
{
    #[Locked]
    public string $requestId = '';

    public string $reason = '';

    protected function permissions(): array
    {
        return DeletionRequestsPage::PERMISSIONS;
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return parent::authorizeComponent() || ($user instanceof CentralUser && app(LifecycleAuthority::class)->isSuperAdministrator($user));
    }

    public function mount(string $request): void
    {
        $this->authorizeBeforeLookup();
        abort_unless(preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $request) === 1, 404);
        DeletionRequest::query()->findOrFail($request);
        $this->requestId = $request;
    }

    public function submit(DeletionWorkflow $workflow): void
    {
        $this->attempt(fn () => $workflow->submit($this->actor(), $this->request(), $this->reason), 'Submitted. The pre-deletion backup is queued; two different approvers must now decide.', 'reason');
    }

    public function decide(bool $approve, DeletionWorkflow $workflow): void
    {
        $this->attempt(fn () => $workflow->decide($this->actor(), $this->request(), $approve, $this->reason), $approve ? 'Approval recorded.' : 'Deletion rejected. The school stays pending deletion; a new request can be raised.', 'reason');
    }

    public function raiseAgain(DeletionWorkflow $workflow): void
    {
        $request = $this->request();
        $new = null;
        if ($this->attempt(function () use ($workflow, $request, &$new) {
            $new = $workflow->raiseAgain($this->actor(), $request->tenant);
        }, 'A new deletion request was raised.') && $new instanceof DeletionRequest) {
            $this->redirectRoute('platform.console.deletion', ['request' => $new->id]);
        }
    }

    public function render(): View
    {
        $request = $this->request()->load(['tenant', 'requester', 'approvals.approver', 'preDeletionExport', 'auditEntries']);
        $tenant = $request->tenant;
        $authority = app(LifecycleAuthority::class);
        $actor = $this->actor();

        return view('tenant-lifecycle::platform.deletion', [
            'request' => $request,
            'tenant' => $tenant,
            'history' => TenantStatusChange::query()->where('tenant_id', $tenant->id)->orderByDesc('changed_at')->limit(30)->get(),
            'exports' => ExportJob::query()->where('tenant_id', $tenant->id)->orderByDesc('created_at')->limit(20)->get(),
            'structured' => StructuredExport::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(10)->get(),
            'summary' => $request->classification_summary ?? app(DataClassifications::class)->summary(),
            'classifications' => app(DataClassifications::class)->all(),
            'academicBlocked' => app(DataClassifications::class)->academicDeletionBlocked(),
            'gateOpen' => app(DataClassifications::class)->retentionGateOpen(),
            'evidence' => DeletionEvidencePackage::query()->where('deletion_request_id', $request->id)->first(),
            'mayLifecycle' => $authority->allows($actor, LifecycleAuthority::LIFECYCLE),
            'mayDecide' => $request->requested_by !== $actor->id && ($authority->isSuperAdministrator($actor) || $authority->allows($actor, LifecycleAuthority::APPROVE_DELETION)),
            'isRequester' => $request->requested_by === $actor->id,
        ]);
    }

    private function request(): DeletionRequest
    {
        return DeletionRequest::query()->findOrFail($this->requestId);
    }
}
