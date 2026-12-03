<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Livewire;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Actions\RetentionAgreements;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Models\ReactivationRequest;
use App\Modules\TenantLifecycle\Models\RetentionAgreement;
use App\Modules\TenantLifecycle\Models\SchoolReactivationRequest;
use App\Modules\TenantLifecycle\Timeline\LifecycleTimings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One school's lifecycle on the platform console (Prompt 13 task 11, P12-F8; §9.10, OFF-01–OFF-03, OFF-08): status and
 * the D-20 dates, public status (D-22), cancellation, non-payment suspension, reactivation (D-23, with late requests
 * approved by a different Super Administrator), retention agreements (D-25), the notice log (D-24) and the link to an
 * open deletion request. Every action is authorized again by the service it calls.
 */
#[Title('School lifecycle')]
final class LifecyclePage extends ConsoleScreen
{
    public const PERMISSIONS = [LifecycleAuthority::LIFECYCLE, LifecycleAuthority::APPROVE_DELETION, LifecycleAuthority::EXPORT, LifecycleAuthority::EXPORT_APPROVE];

    #[Locked]
    public string $code = '';

    public string $category = '';

    public string $reason = '';

    public string $effectiveOn = '';

    public string $settlement = '';

    public string $agreementReference = '';

    public string $agreementSignedOn = '';

    public string $agreementGrace = '';

    public string $agreementRetention = '';

    /** @var array<string, string> request id => decision reason */
    public array $decision = [];

    protected function permissions(): array
    {
        return self::PERMISSIONS;
    }

    protected function authorizeComponent(): bool
    {
        return parent::authorizeComponent() || app(LifecycleAuthority::class)->isSuperAdministrator($this->platformUser());
    }

    public function mount(string $code): void
    {
        $this->authorizeBeforeLookup();
        abort_unless(preg_match('/^\d{8}$/', $code) === 1, 404);
        $this->tenant($code);
        $this->code = $code;
    }

    public function requestCancellation(TenantLifecycle $lifecycle): void
    {
        $this->validate(['category' => 'required|string', 'reason' => 'required|string|min:5|max:1000', 'effectiveOn' => 'nullable|date_format:Y-m-d']);
        $effective = $this->effectiveOn === '' ? null : CarbonImmutable::createFromFormat('Y-m-d', $this->effectiveOn, 'UTC')?->startOfDay();
        if ($this->attempt(fn () => $lifecycle->requestCancellation($this->actor(), $this->tenant($this->code), $this->category, $this->reason, $effective), 'Cancellation recorded. A notice with the data export offer is shown on the school\'s offboarding page; SMS and email delivery starts with the Notification Engine (Prompt 18).')) {
            $this->reset('reason', 'effectiveOn', 'category');
        }
    }

    public function withdrawCancellation(TenantLifecycle $lifecycle): void
    {
        $this->attempt(fn () => $lifecycle->withdrawCancellation($this->actor(), $this->tenant($this->code), $this->reason), 'Cancellation withdrawn. The school keeps normal access.', 'reason');
    }

    public function confirmCancellation(TenantLifecycle $lifecycle): void
    {
        $this->attempt(fn () => $lifecycle->confirmCancellation($this->actor(), $this->tenant($this->code), $this->reason), 'Cancelled. Access is suspended, the website shows a holding page and the directory listing is inactive. Nothing is deleted.', 'reason');
    }

    public function suspendForNonPayment(TenantLifecycle $lifecycle): void
    {
        $this->attempt(fn () => $lifecycle->suspendForNonPayment($this->actor(), $this->tenant($this->code), $this->reason), 'Suspended for non-payment. The school can still view and pay its charges.', 'reason');
    }

    public function reactivate(TenantLifecycle $lifecycle): void
    {
        $this->attempt(fn () => $lifecycle->reactivate($this->actor(), $this->tenant($this->code), $this->reason), 'Reactivated. Access, website and directory listing are restored and the deletion date is cleared.', 'reason');
    }

    public function requestLateReactivation(TenantLifecycle $lifecycle): void
    {
        $this->attempt(fn () => $lifecycle->requestLateReactivation($this->actor(), $this->tenant($this->code), $this->reason, $this->settlement), 'Reactivation requested. A different Platform Super Administrator must approve it before the scheduled deletion time.', 'reason');
    }

    public function decideReactivation(string $id, bool $approve, TenantLifecycle $lifecycle): void
    {
        $request = ReactivationRequest::query()->whereKey($id)->where('tenant_id', $this->tenant($this->code)->id)->first() ?? abort(404);
        $this->attempt(fn () => $lifecycle->decideLateReactivation($this->actor(), $request, $approve, (string) ($this->decision[$id] ?? '')), $approve ? 'Reactivation approved. The school is active again.' : 'Reactivation rejected.', 'decision-'.$id);
    }

    public function declineSchoolReactivation(string $id, TenantLifecycle $lifecycle): void
    {
        $request = SchoolReactivationRequest::query()->whereKey($id)->where('tenant_id', $this->tenant($this->code)->id)->first() ?? abort(404);
        $this->attempt(fn () => $lifecycle->declineSchoolReactivation($this->actor(), $request, (string) ($this->decision[$id] ?? '')), 'The school\'s request is declined; the school sees your reason.', 'decision-'.$id);
    }

    public function recordAgreement(RetentionAgreements $agreements): void
    {
        $this->validate(['agreementReference' => 'required|string|max:128', 'agreementSignedOn' => 'required|date_format:Y-m-d', 'agreementGrace' => 'required|integer|min:0', 'agreementRetention' => 'required|integer|min:1']);
        $signed = CarbonImmutable::createFromFormat('Y-m-d', $this->agreementSignedOn, 'UTC') ?: CarbonImmutable::now('UTC');
        if ($this->attempt(fn () => $agreements->record($this->actor(), $this->tenant($this->code), $this->agreementReference, $signed, (int) $this->agreementGrace, (int) $this->agreementRetention), 'Agreement recorded. A different Platform Super Administrator must approve it.', 'agreementReference')) {
            $this->reset('agreementReference', 'agreementSignedOn', 'agreementGrace', 'agreementRetention');
        }
    }

    public function decideAgreement(string $id, bool $approve, RetentionAgreements $agreements): void
    {
        $agreement = RetentionAgreement::query()->whereKey($id)->where('tenant_id', $this->tenant($this->code)->id)->first() ?? abort(404);
        $this->attempt(fn () => $agreements->decide($this->actor(), $agreement, $approve, (string) ($this->decision[$id] ?? '')), $approve ? 'Agreement approved. It applies if this school is cancelled.' : 'Agreement rejected.', 'decision-'.$id);
    }

    public function render(): View
    {
        $tenant = $this->tenant($this->code);
        $authority = app(LifecycleAuthority::class);
        $actor = $this->actor();

        return view('tenant-lifecycle::platform.lifecycle', [
            'tenant' => $tenant,
            'school' => School::query()->where('code', $this->code)->first(),
            'history' => TenantStatusChange::query()->where('tenant_id', $tenant->id)->orderByDesc('changed_at')->limit(30)->get(),
            'notices' => LifecycleNotice::query()->where('tenant_id', $tenant->id)->orderByDesc('recorded_at')->limit(30)->get(),
            'reactivations' => ReactivationRequest::query()->with('requester')->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(10)->get(),
            'schoolRequests' => SchoolReactivationRequest::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(10)->get(),
            'agreements' => RetentionAgreement::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(10)->get(),
            'deletion' => DeletionRequest::query()->where('tenant_id', $tenant->id)->latest('raised_at')->first(),
            'defaults' => LifecycleTimings::platformDefault(),
            'timings' => LifecycleTimings::for($tenant),
            'categories' => TenantLifecycle::CANCELLATION_CATEGORIES,
            'mayLifecycle' => $authority->allows($actor, LifecycleAuthority::LIFECYCLE),
            'isSuper' => $authority->isSuperAdministrator($actor),
            'warningStarted' => $tenant->cancelled_at !== null && $tenant->finalWarningStarted(),
            'statuses' => TenantStatus::class,
        ]);
    }

    private function tenant(string $code): Tenant
    {
        return Tenant::query()->where('school_code', $code)->first() ?? abort(404);
    }

    private function platformUser(): ?CentralUser
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser ? $user : null;
    }
}
