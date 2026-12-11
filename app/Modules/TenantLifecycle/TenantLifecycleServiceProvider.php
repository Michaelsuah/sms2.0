<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\TenantLifecycle\Console\DeleteTenantCommand;
use App\Modules\TenantLifecycle\Console\LifecycleTickCommand;
use App\Modules\TenantLifecycle\Console\SyncClassificationsCommand;
use App\Modules\TenantLifecycle\Livewire\DeletionRequestsPage;
use App\Modules\TenantLifecycle\Livewire\School\OffboardingPage;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Tenant lifecycle, offboarding, retention and authorized deletion (Prompt 13; OFF-01–OFF-08; §9.10, D-20–D-25; ADR 0018).
 * Routes are in routes/lifecycle.php (also the TenantExport screens).
 */
final class TenantLifecycleServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'tenant-lifecycle';
    }

    public function register(): void
    {
        // LifecycleNotifier is bound by the Notification Engine (Prompt 18, NotificationsServiceProvider).
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/tenant-lifecycle'), 'tenant-lifecycle');
        Route::group([], base_path('routes/lifecycle.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::Platform, 'Deletion requests', 'platform.console.deletions', implode('|', DeletionRequestsPage::PERMISSIONS), icon: 'trash-2'));
        $menu->register(new MenuItem(AuthGuard::School, 'Your school on AfroLandTech', 'school.offboarding', implode('|', OffboardingPage::VIEW_PERMISSIONS), icon: 'info'));

        if ($this->app->runningInConsole()) {
            $this->commands([LifecycleTickCommand::class, SyncClassificationsCommand::class, DeleteTenantCommand::class]);
        }
    }
}
