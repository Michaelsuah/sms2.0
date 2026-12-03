<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Livewire\School;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Models\SchoolReactivationRequest;
use App\Modules\TenantLifecycle\Notifications\ParentNoticeTemplate;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's own lifecycle page (Prompt 13 task 11; §9.10.5, D-24, D13-3). Reachable while the school is Active,
 * Cancellation Requested, Suspended or Archived (route group tenant:offboarding); it never opens other modules. Shows
 * the lifecycle banner and dates, AfroLandTech's notices (D-24, D-46; suppressed ones never), the structured export
 * (export.data), the parent notice template (D-24) and, for holders of the individually granted
 * subscription.request_cancellation, requesting or withdrawing a cancellation.
 */
#[Layout('platform-admin::layout')]
#[Title('Your school on AfroLandTech')]
final class OffboardingPage extends Component
{
    use AuthorizesComponent;

    public const VIEW_PERMISSIONS = ['export.data', 'subscription.request_cancellation', 'subscription.view', 'audit.view'];

    public string $category = 'school_request';

    public string $reason = '';

    public ?string $notice = null;

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && ! $user->isSuspended() && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->hasAny($user, self::VIEW_PERMISSIONS);
    }

    public function requestExport(StructuredExports $exports): void
    {
        $this->run(fn () => $exports->request($this->user()), 'Your export is being prepared. It appears below when ready.', 'export');
    }

    public function requestCancellation(TenantLifecycle $lifecycle): void
    {
        $this->run(fn () => $lifecycle->requestCancellation($this->user(), $this->tenant(), $this->category, $this->reason),
            'Your cancellation request is recorded. AfroLandTech will contact you; nothing changes until it takes effect, and you can withdraw it until then.', 'reason');
    }

    public function withdrawCancellation(TenantLifecycle $lifecycle): void
    {
        $this->run(fn () => $lifecycle->withdrawCancellation($this->user(), $this->tenant(), $this->reason), 'Your cancellation request is withdrawn.', 'reason');
    }

    public function requestReactivation(TenantLifecycle $lifecycle): void
    {
        $this->run(fn () => $lifecycle->requestReactivationBySchool($this->user(), $this->tenant(), $this->reason),
            'Your reactivation request is with AfroLandTech. They will contact you; the result appears below.', 'reactivationReason');
    }

    public function render(): View
    {
        $tenant = $this->tenant();
        $user = $this->user();
        $permissions = app(Permissions::class);
        $school = School::query()->where('code', $tenant->school_code)->first();

        return view('tenant-lifecycle::school.offboarding', [
            'tenant' => $tenant,
            'notices' => LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('external_delivery', '!=', 'suppressed')->orderByDesc('recorded_at')->limit(30)->get(),
            'exports' => StructuredExport::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(10)->get(),
            'mayExport' => $permissions->has($user, StructuredExports::PERMISSION),
            'mayCancel' => $permissions->has($user, 'subscription.request_cancellation'),
            'parentNotice' => $tenant->cancelled_at !== null ? app(ParentNoticeTemplate::class)->render($tenant, $school->name ?? 'Our school') : null,
            'reactivationRequests' => SchoolReactivationRequest::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(5)->get(),
            'categories' => array_intersect_key(TenantLifecycle::CANCELLATION_CATEGORIES, array_flip(TenantLifecycle::SCHOOL_CANCELLATION_CATEGORIES)),
        ]);
    }

    private function run(Closure $work, string $done, string $errorKey): void
    {
        $this->notice = null;
        $this->resetErrorBag();
        // Security review S13-11: ten school actions a minute per person are plenty; more is refused.
        $key = 'offboarding-action:'.$this->user()->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError($errorKey, 'Too many attempts. Wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);
        try {
            $work();
            $this->notice = $done;
            $this->reason = '';
        } catch (LifecycleRefused $e) {
            $this->addError($errorKey, $e->getMessage());
        }
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(app(TenantContext::class)->requireTenantId());
    }

    private function user(): SchoolUser
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser ? $user : abort(403);
    }
}
