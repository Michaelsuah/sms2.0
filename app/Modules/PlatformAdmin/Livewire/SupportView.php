<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Authorization\Policies\SupportAccessPolicy;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\PlatformAdmin\Support\SupportSessions;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * Read-only view of one school during an open support session (AUZ-05, §8.4, Q-075 safe default). Every render opens
 * the school only through SupportSessions::read(), which re-checks the session's owner, end time and support.access.
 * It shows setup progress, staff accounts by status (no names) and the school's recent log; never welfare, clinic,
 * discipline or HR disciplinary records (SupportAccessPolicy). It writes nothing to the school.
 */
#[Title('Support session')]
final class SupportView extends ConsoleScreen
{
    #[Locked]
    public string $session = '';

    protected function permissions(): array
    {
        return [OnboardingAuthority::SUPPORT];
    }

    protected function featureKey(): string
    {
        return 'foundation.tenancy';
    }

    public function mount(string $session): void
    {
        $this->authorizeBeforeLookup();
        $record = SupportSessionRecord::query()->whereKey($session)->where('staff_id', $this->actor()->id)->first() ?? abort(404);
        $this->session = $record->id;
    }

    public function end(SupportSessions $sessions): void
    {
        $this->requireWritable();
        $sessions->end($this->actor(), $this->record());
        session()->flash('alt.toast', ['type' => 'success', 'message' => 'Support session ended. It is recorded in both logs.']);
        $this->redirectRoute('platform.support.index');
    }

    public function render(SupportSessions $sessions): View
    {
        $record = $this->record();
        $data = null;
        $ended = null;

        try {
            $data = $sessions->read($this->actor(), $record, function () {
                $policy = app(SupportAccessPolicy::class);
                abort_unless($policy->mayRead('platform.tenancy'), 403);

                return [
                    'progress' => app(SetupChecklist::class)->progress(),
                    'staff' => SchoolUser::query()->where('user_type', 'staff')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
                    'log' => TenantAuditEvent::query()->where(fn ($q) => $q->where('action', 'like', 'support.%')->orWhere('action', 'like', 'setup.%')
                        ->orWhere('action', 'like', 'profile.%')->orWhere('action', 'like', 'identity.%'))->orderByDesc('occurred_at')->limit(30)->get(['occurred_at', 'action', 'actor_type']),
                ];
            });
        } catch (OnboardingRefused $e) {
            $ended = $e->getMessage();
        }

        return view('platform-admin::livewire.support-view', ['record' => $record->refresh()->load('tenant'), 'data' => $data, 'ended' => $ended]);
    }

    private function record(): SupportSessionRecord
    {
        return SupportSessionRecord::query()->whereKey($this->session)->where('staff_id', $this->actor()->id)->first() ?? abort(404);
    }
}
