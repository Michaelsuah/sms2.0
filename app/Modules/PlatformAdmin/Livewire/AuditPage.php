<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Support\Audit\AuditEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

/**
 * Platform-level audit of cross-tenant administrative actions (§8.2 "Platform-Level Audit", PLT-01, AUD-01). Read-only,
 * audit.view. Before/after values are not shown here: they are kept for investigations (§18.1).
 */
#[Title('Platform audit')]
final class AuditPage extends ConsoleScreen
{
    use WithPagination;

    public string $action = '';

    public string $school = '';

    protected function permissions(): array
    {
        return [OnboardingAuthority::AUDIT];
    }

    protected function featureKey(): string
    {
        return 'foundation.audit';
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $action = preg_replace('/[^a-z0-9_.]/', '', mb_strtolower($this->action));
        $school = preg_match('/^[a-z0-9-]{1,40}$/', $this->school) === 1 ? $this->school : '';

        return view('platform-admin::livewire.audit', [
            'events' => AuditEvent::query()->where('domain', 'platform')
                ->when($action !== '', fn ($q) => $q->where('action', 'like', str_replace('_', '\\_', $action).'%'))
                ->when($school !== '', fn ($q) => $q->where('tenant_key', $school))
                ->orderByDesc('occurred_at')->paginate(50, ['occurred_at', 'action', 'actor_type', 'actor_display', 'tenant_key', 'subject_type', 'subject_id', 'reason']),
        ]);
    }
}
