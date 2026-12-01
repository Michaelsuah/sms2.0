<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Console\ApplySchedulesCommand;
use App\Modules\FeatureManagement\Console\CatalogDocumentCommand;
use App\Modules\FeatureManagement\Console\SyncFeaturesCommand;
use App\Modules\FeatureManagement\Http\Middleware\RequireFeature;
use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\FeatureManagement\Notices\LogFeatureNoticeChannel;
use App\Modules\FeatureManagement\Runtime\FeatureStateCache;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/**
 * Central feature catalog and activation framework (Prompt 08, FEA-01–FEA-06, §8.7, D-04, D-49, D-66, ADR 0011).
 */
final class FeatureManagementServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'feature-management';
    }

    public function register(): void
    {
        // Request/job scoped: catalog rows and memoised feature states never outlive one request or one job.
        $this->app->scoped(CatalogRepository::class);
        $this->app->scoped(FeatureStateCache::class);
        $this->app->scoped(RuntimeFeatureGate::class);
        $this->app->scoped(ActivationService::class);
        // Replaces Prompt 07's fail-closed stub: feature state is now part of every authorization decision (§8.7.3).
        $this->app->bind(FeatureGate::class, fn ($app) => $app->make(RuntimeFeatureGate::class));
        // Interim channel until the Notification Engine (Prompt 18) binds its own.
        $this->app->bindIf(FeatureNoticeChannel::class, LogFeatureNoticeChannel::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('feature', RequireFeature::class);

        // A school's lifecycle status (D-49 ceiling) and plan are part of its feature states: forget them after the
        // change commits (code review S3). Listening here keeps the Tenancy module independent of this one.
        Tenant::updated(function (Tenant $tenant) {
            if ($tenant->wasChanged(['status', 'plan_ref'])) {
                $tenant->getConnection()->afterCommit(fn () => app(FeatureStateCache::class)->forgetTenant($tenant->id));
            }
        });
        // /livewire/update re-applies the page's feature middleware (with its parameters) on every request.
        Livewire::addPersistentMiddleware([RequireFeature::class]);

        $this->loadViewsFrom(resource_path('views/features'), 'features');
        Route::group([], base_path('routes/features.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::Platform, 'Feature catalog', 'platform.features.catalog', 'features.activate', icon: 'toggle-right'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'School features', 'platform.features.schools', 'features.activate', icon: 'school'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Bulk activation', 'platform.features.bulk', 'features.activate', icon: 'layers'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Feature history and requests', 'platform.features.history', 'features.activate', icon: 'history'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Plans and entitlements', 'platform.features.plans', 'plans.manage', icon: 'clipboard-list'));
        $menu->register(new MenuItem(AuthGuard::School, 'Our modules', 'school.features', 'features.request', icon: 'toggle-right'));

        if ($this->app->runningInConsole()) {
            $this->commands([SyncFeaturesCommand::class, ApplySchedulesCommand::class, CatalogDocumentCommand::class]);
        }
    }
}
