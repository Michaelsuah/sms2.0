<?php

declare(strict_types=1);

namespace App\Modules\Registry;

use App\Modules\Authorization\Geo\GeoAssignmentSource;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Registry\Assignments\RegistryGeoAssignments;
use App\Modules\Registry\Console\FlagVacanciesCommand;
use App\Modules\Registry\Console\ImportCountiesCommand;
use App\Modules\Registry\Console\ReleaseIssuanceHoldCommand;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Global registries and codes, and governance assignments (Prompt 10; GEO-01, GEO-02, GEO-03, GEO-06, GOV-01;
 * §8.5, §8.6.4, §16.4, D-39, D-52; ADR 0013). Central only.
 */
final class RegistryServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'registry';
    }

    public function register(): void
    {
        // Replaces Prompt 07's fail-closed NoGeoAssignments: governance scope now comes from the assignment records.
        $this->app->bind(GeoAssignmentSource::class, RegistryGeoAssignments::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/registry'), 'registry');
        Route::group([], base_path('routes/registry.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::Platform, 'Counties', 'platform.registry.counties', 'registry.manage', icon: 'map'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Districts', 'platform.registry.districts', 'registry.manage', icon: 'landmark'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'School registry', 'platform.registry.schools', 'registry.manage', icon: 'school'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Registry history', 'platform.registry.history', 'registry.manage', icon: 'history'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Governance assignments', 'platform.governance.assignments', 'governance.users_manage', icon: 'users'));

        if ($this->app->runningInConsole()) {
            $this->commands([ImportCountiesCommand::class, FlagVacanciesCommand::class, ReleaseIssuanceHoldCommand::class]);
        }
    }
}
