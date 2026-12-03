<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\ProfileChanges;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\PlatformAdmin\Support\SupportSessions;
use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One school in the platform console (Prompt 12 task 5, PLT-01, AC3): lifecycle status and history, its database
 * (status only: credentials are never shown, §9.3), features, the onboarding profile and its history, pending change
 * requests (apply or decline, AC5), the platform audit history of the school, and the support access log with the
 * way to start a support session (AC4). Looked up by the permanent school code; the tenant id is never shown.
 */
#[Title('School')]
final class SchoolDetail extends ConsoleScreen
{
    #[Locked]
    public string $code = '';

    public string $supportReason = '';

    public string $supportMinutes = '30';

    /** @var array<string, string> change request id => decision reason */
    public array $decision = [];

    protected function permissions(): array
    {
        return SchoolsTable::PERMISSIONS;
    }

    public function mount(string $code): void
    {
        $this->authorizeBeforeLookup();
        abort_unless(preg_match('/^\d{8}$/', $code) === 1, 404);
        $this->tenant($code);
        $this->code = $code;
        $this->supportMinutes = (string) config('alt.tenancy.support_access_default_minutes');
        if ($this->can(OnboardingAuthority::CONTACTS) && ($profile = $this->profile()) !== null) {
            app(AuditLogger::class)->recordRead('onboarding.contacts_viewed', $profile, actor: AuditActor::fromUser($this->actor()));
        }
    }

    public function startSupport(SupportSessions $sessions): void
    {
        $record = null;
        $ok = $this->attempt(function () use ($sessions, &$record) {
            $record = $sessions->start($this->actor(), $this->tenant($this->code), $this->supportReason, (int) $this->supportMinutes);
        }, 'Support session started. The school can see it in its own log.', 'supportReason');

        if ($ok && $record instanceof SupportSessionRecord) {
            $this->supportReason = '';
            $this->redirectRoute('platform.support.view', ['session' => $record->id]);
        }
    }

    public function applyChange(string $id, ProfileChanges $changes): void
    {
        $request = $this->changeRequest($id);
        $this->attempt(fn () => $changes->apply($this->actor(), $request, (string) ($this->decision[$id] ?? '')), 'Change applied. The school sees it in its profile history.', 'change-'.$id);
    }

    public function declineChange(string $id, ProfileChanges $changes): void
    {
        $request = $this->changeRequest($id);
        $this->attempt(fn () => $changes->decline($this->actor(), $request, (string) ($this->decision[$id] ?? '')), 'Change request declined. The school sees the reason.', 'change-'.$id);
    }

    public function render(): View
    {
        $tenant = $this->tenant($this->code);
        $school = School::query()->where('code', $this->code)->firstOrFail();
        $profile = $this->profile();
        $district = app(CurrentDistrict::class)->currentDistrictOn($school);
        $snapshot = app(RuntimeFeatureGate::class)->snapshot($tenant);
        $contacts = $this->can(OnboardingAuthority::CONTACTS);
        $actor = $this->actor();

        return view('platform-admin::livewire.school-detail', [
            'tenant' => $tenant,
            'school' => $school,
            'district' => $district,
            'database' => $tenant->database()->first(),
            'statusHistory' => TenantStatusChange::query()->where('tenant_id', $tenant->id)->orderByDesc('changed_at')->limit(20)->get(),
            'activeFeatures' => count(array_filter($snapshot->states, fn (FeatureState $s) => $s === FeatureState::Active)),
            'profile' => $profile,
            'levels' => $profile?->levels()->pluck('name')->all() ?? [],
            'principals' => $contacts && $profile !== null ? $profile->principals()->get() : collect(),
            'contacts' => $contacts,
            'profileHistory' => $profile?->history()->limit(20)->get() ?? collect(),
            'changeRequests' => ProfileChangeRequest::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(30)->get(),
            'mayDecide' => $this->can(OnboardingAuthority::MANAGE),
            'audit' => $this->can(OnboardingAuthority::AUDIT)
                ? AuditEvent::query()->where('tenant_key', $tenant->key)->orderByDesc('occurred_at')->limit(30)->get() : collect(),
            'supportLog' => SupportSessionRecord::query()->with('staff')->where('tenant_id', $tenant->id)->orderByDesc('started_at')->limit(20)->get(),
            'maySupport' => $this->can(OnboardingAuthority::SUPPORT),
            'openSupport' => $this->can(OnboardingAuthority::SUPPORT) ? app(SupportSessions::class)->open($actor, $tenant) : null,
            'maxMinutes' => (int) config('alt.tenancy.support_access_max_minutes'),
            'onboarding' => $profile?->onboarding_record_id === null ? null : OnboardingRecord::query()->find($profile->onboarding_record_id),
            'mayFeatures' => $this->can('features.activate'),
            // Prompt 13 (P12-F8): lifecycle and export screens, each authorized again on its own route.
            'mayLifecycle' => $this->can(LifecycleAuthority::LIFECYCLE) || $this->can(LifecycleAuthority::APPROVE_DELETION) || app(LifecycleAuthority::class)->isSuperAdministrator($actor),
            'mayExports' => $this->can(LifecycleAuthority::EXPORT) || $this->can(LifecycleAuthority::EXPORT_APPROVE),
        ]);
    }

    private function tenant(string $code): Tenant
    {
        return Tenant::query()->where('school_code', $code)->first() ?? abort(404);
    }

    private function profile(): ?SchoolProfile
    {
        return SchoolProfile::forTenant($this->tenant($this->code)->id);
    }

    /** A change request of THIS school only: an id from the browser never reaches another school's request. */
    private function changeRequest(string $id): ProfileChangeRequest
    {
        return ProfileChangeRequest::query()->whereKey($id)->where('tenant_id', $this->tenant($this->code)->id)->first() ?? abort(404);
    }
}
