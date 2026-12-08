<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Livewire;

use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The school's audit log (§18.2, AUD-01; Prompt 15 task 1), read from the resolved school's database only, including
 * AfroLandTech support access (AUZ-05) as its own filter. Read-only: the log is append-only. Viewing is not itself
 * a sensitive read; the detailed values (before/after) are shown as provided by the Redactor at write time.
 */
#[Layout('platform-admin::layout')]
#[Title('Audit log')]
final class AuditLogPage extends Component
{
    use ConfigPage;
    use WithPagination;

    public string $area = '';

    public string $from = '';

    public string $to = '';

    public string $actor = '';

    public const AREAS = [
        '' => 'Everything', 'support.' => 'AfroLandTech support access', 'academic.' => 'Academic years and structures',
        'authorization.' => 'Roles and permissions', 'identity.' => 'Accounts and sign-in', 'school.' => 'School settings',
        'approval.' => 'Approvals (two-person checks)', 'setup.' => 'Setup checklist',
    ];

    protected function access(): array
    {
        return SchoolConfigAuthority::AUDIT;
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $area = array_key_exists($this->area, self::AREAS) ? $this->area : '';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) === 1 ? $this->from : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) === 1 ? $this->to : null;
        $actor = trim($this->actor);

        return view('school-config::audit', [
            'events' => TenantAuditEvent::query()
                ->when($area !== '', fn ($q) => $q->where('action', 'like', $area.'%'))
                ->when($from !== null, fn ($q) => $q->where('occurred_at', '>=', $from.' 00:00:00'))
                ->when($to !== null, fn ($q) => $q->where('occurred_at', '<=', $to.' 23:59:59'))
                ->when($actor !== '', fn ($q) => $q->where('actor_display', 'like', '%'.addcslashes($actor, '%_').'%'))
                ->orderByDesc('occurred_at')->paginate(50),
            'areas' => self::AREAS,
        ]);
    }
}
