<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\RegistryAuthority;
use App\Support\Audit\AuditEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Audited edit history of the registries and governance assignments (§8.5 "every action is recorded in the platform
 * audit log", task 9). Read from the platform audit log; filter by action or by code.
 */
#[Title('Registry history')]
final class RegistryHistoryPage extends RegistryScreen
{
    public string $code = '';

    public string $kind = '';

    public function render(): View
    {
        // Governance-assignment events (reasons, authorization references) are shown only to holders of
        // governance.users_manage as well (security review S10-3).
        $user = $this->actor()->user;
        $assignments = $user !== null && app(RegistryAuthority::class)->allows($user, RegistryAuthority::ASSIGNMENTS);
        $kind = in_array($this->kind, ['county', 'district', 'school', 'assignment'], true) ? $this->kind : '';
        $code = trim($this->code);

        $events = AuditEvent::query()
            ->where(fn ($q) => $assignments
                ? $q->where('action', 'like', 'registry.%')->orWhere('action', 'like', 'governance.assignment%')
                : $q->where('action', 'like', 'registry.%'))
            ->when($kind !== '', fn ($q) => $q->where('action', 'like', ($kind === 'assignment' ? 'governance.assignment' : 'registry.'.$kind).'%'))
            // Codes are digits only (validated), so they carry no LIKE wildcard.
            ->when(preg_match('/^\d{2,8}$/', $code) === 1, fn ($q) => $q->where(fn ($w) => $w->where('after', 'like', '%"'.$code.'"%')->orWhere('before', 'like', '%"'.$code.'"%')))
            ->orderByDesc('occurred_at')->limit(200)->get();

        return view('registry::livewire.history', ['events' => $events, 'showAssignments' => $assignments]);
    }
}
