<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Livewire;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Permanent deletion requests across schools (§9.10.8, OFF-06). Open to lifecycle staff, deletion approvers and Super Administrators. */
#[Title('Deletion requests')]
final class DeletionRequestsPage extends ConsoleScreen
{
    public const PERMISSIONS = [LifecycleAuthority::LIFECYCLE, LifecycleAuthority::APPROVE_DELETION];

    protected function permissions(): array
    {
        return self::PERMISSIONS;
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return parent::authorizeComponent() || ($user instanceof CentralUser && app(LifecycleAuthority::class)->isSuperAdministrator($user));
    }

    public function render(): View
    {
        return view('tenant-lifecycle::platform.deletions', [
            'requests' => DeletionRequest::query()->with('tenant')->orderByRaw("FIELD(status, 'awaiting_approval', 'raised', 'approved', 'executing', 'failed') DESC")->orderByDesc('raised_at')->limit(100)->get(),
        ]);
    }
}
