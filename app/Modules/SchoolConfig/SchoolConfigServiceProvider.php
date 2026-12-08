<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * School Configuration base set (Prompt 15 task 1; PLT-04; §8.3, §15.1, §22, §16.2, §18.2): school settings (display
 * name, branding, logo, timezone display, operating currency, terminology), staff accounts and roles on top of the
 * Prompt 07 authorization model, and the school audit log viewer. Routes: routes/school-config.php.
 */
final class SchoolConfigServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'school-config';
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/school-config'), 'school-config');
        Route::group([], base_path('routes/school-config.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::School, 'School settings', 'school.settings', SchoolConfigAuthority::CONFIG[0], SchoolConfigAuthority::CONFIG[1], icon: 'settings'));
        $menu->register(new MenuItem(AuthGuard::School, 'Staff accounts', 'school.users', SchoolConfigAuthority::USERS[0], SchoolConfigAuthority::USERS[1], icon: 'users'));
        $menu->register(new MenuItem(AuthGuard::School, 'Roles and permissions', 'school.roles', SchoolConfigAuthority::ROLES[0], SchoolConfigAuthority::ROLES[1], icon: 'shield'));
        $menu->register(new MenuItem(AuthGuard::School, 'Audit log', 'school.audit', SchoolConfigAuthority::AUDIT[0], SchoolConfigAuthority::AUDIT[1], icon: 'scroll-text'));
    }
}
