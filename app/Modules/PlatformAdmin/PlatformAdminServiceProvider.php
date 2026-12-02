<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\PlatformAdmin\Console\CloseExpiredSupportCommand;
use App\Modules\PlatformAdmin\Livewire\SchoolsTable;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/**
 * The AfroLandTech platform administration console (Prompt 12 tasks 5–6; PLT-01, GEO-05, AUZ-05; §8.2, §8.4):
 * schools and their details, lists, change requests, monitoring, platform audit, configuration and support access.
 */
final class PlatformAdminServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'platform-admin';
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/platform-admin'), 'platform-admin');
        Route::group([], base_path('routes/onboarding.php'));
        Livewire::component('platform-admin.schools-table', SchoolsTable::class);

        $menu = $this->app->make(DomainMenu::class);
        $console = implode('|', SchoolsTable::PERMISSIONS);
        $menu->register(new MenuItem(AuthGuard::Platform, 'Platform console', 'platform.console.schools', $console, icon: 'building-2'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Change requests', 'platform.console.change-requests', 'onboarding.manage', icon: 'inbox'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Categories and levels', 'platform.console.lists', 'onboarding.manage', icon: 'list-checks'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'My support sessions', 'platform.support.index', 'support.access', icon: 'shield-check'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Monitoring', 'platform.console.monitoring', 'tenant.provision|backup.manage|tenant.lifecycle', icon: 'chart-column'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Platform audit', 'platform.console.audit', 'audit.view', icon: 'history'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Platform configuration', 'platform.console.config', 'admins.manage|audit.view', icon: 'settings'));

        if ($this->app->runningInConsole()) {
            $this->commands([CloseExpiredSupportCommand::class]);
        }
    }
}
