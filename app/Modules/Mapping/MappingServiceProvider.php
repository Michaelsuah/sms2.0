<?php

declare(strict_types=1);

namespace App\Modules\Mapping;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Mapping\Console\ExpireLocationsCommand;
use App\Modules\Mapping\Console\RegisterReleaseCommand;
use App\Modules\Mapping\Geo\BoundaryData;
use App\Modules\Mapping\Geo\GeoCache;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * School Network Mapping (Prompt 14; MAP-01–MAP-05; §8.8, §18.8, D-07, D-62; ADR 0019): location capture, correction
 * and maker-checker verification, scoped GeoJSON endpoints, the internal and governance maps, and versioned base-map
 * releases for the isolated tile container. Routes are in routes/mapping.php.
 */
final class MappingServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'mapping';
    }

    public function register(): void
    {
        $this->app->singleton(GeoCache::class);
        $this->app->singleton(BoundaryData::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/mapping'), 'mapping');
        Route::group([], base_path('routes/mapping.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::Platform, 'School Network Map', 'platform.map.index', 'map.view', 'platform.mapping', icon: 'map-pinned'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Location verification', 'platform.map.verifications', 'location.verify', 'platform.mapping', icon: 'map-pin-check'));
        $menu->register(new MenuItem(AuthGuard::Governance, 'School map', 'governance.map', 'map.view', 'platform.mapping', icon: 'map-pinned'));
        $menu->register(new MenuItem(AuthGuard::School, 'School location', 'school.location', 'location.propose_correction', 'platform.mapping', icon: 'map-pin'));

        if ($this->app->runningInConsole()) {
            $this->commands([RegisterReleaseCommand::class, ExpireLocationsCommand::class]);
        }
    }
}
