<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Dashboard\Livewire\FeatureOverviewWidget;
use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\Dashboard\Widgets\DefaultWidgets;
use App\Modules\Dashboard\Widgets\WidgetRegistry;
use App\Support\Modules\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * Role dashboards and guided setup (Prompt 09, §30.2, §30.3, ADR 0012). The signed-in home route of every domain
 * (routes/identity.php) renders DashboardController.
 */
final class DashboardServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'dashboard';
    }

    public function register(): void
    {
        $this->app->singleton(WidgetRegistry::class, function () {
            $registry = new WidgetRegistry;
            foreach (DefaultWidgets::all() as $widget) {
                $registry->register($widget);
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/dashboard'), 'dashboard');
        Livewire::component('dashboard.setup-checklist', SetupChecklistWidget::class);
        Livewire::component('dashboard.feature-overview', FeatureOverviewWidget::class);
    }
}
