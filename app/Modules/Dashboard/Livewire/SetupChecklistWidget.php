<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Guided setup on the School Administrator's dashboard (§30.3, Prompt 09 task 5). Loaded lazily (§24.1). Read-only:
 * steps are completed by the modules that do the work. Authorized on mount and on every later request: a school
 * staff identity of the resolved school holding config.manage, with the Dashboard feature permitting viewing.
 */
#[Lazy]
final class SetupChecklistWidget extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'dashboard';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        // The person's own resolved school only (defence in depth; Permissions also refuses elsewhere, code review N7).
        return $user instanceof SchoolUser && $user->schoolTenantId() !== null && $user->schoolTenantId() === app(TenantContext::class)->tenantId()
            && app(Permissions::class)->has($user, 'config.manage');
    }

    public function placeholder(): View
    {
        return view('dashboard::widgets.loading', ['title' => 'Getting your school ready']);
    }

    public function render(SetupChecklist $checklist): View
    {
        /** @var SchoolUser $user */
        $user = auth('school')->user();
        $steps = $checklist->stepsFor($user);
        $progress = $checklist->progress();

        return view('dashboard::widgets.setup-checklist', [
            'steps' => $steps,
            'progress' => $progress,
            'next' => collect($steps)->first(fn (array $s) => ! $s['done']),
        ]);
    }
}
