<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire\School;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * AfroLandTech support access to THIS school, as recorded in the school's own log (§8.4 "Support access only,
 * audited", AUZ-05, AC4; P07-F2). Read from the resolved school's database only. Needs audit.view.
 */
#[Layout('platform-admin::layout')]
#[Title('AfroLandTech support access')]
final class SupportLogPage extends Component
{
    use AuthorizesComponent;

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && ! $user->isSuspended() && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->has($user, 'audit.view');
    }

    public function render(): View
    {
        return view('platform-admin::school.support-log', [
            'events' => TenantAuditEvent::query()->where('action', 'like', 'support.%')->orderByDesc('occurred_at')->limit(100)
                ->get(['occurred_at', 'action', 'actor_display', 'reason', 'after']),
        ]);
    }
}
