<?php

namespace App\Providers;

use App\Http\Controllers\Dev\ComponentGalleryController;
use App\Livewire\Ui\Gallery\DemoTable;
use App\View\Shell\ShellComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The Vite dev server is a local-only convenience; every other environment uses built assets.
        if (! $this->app->isLocal()) {
            Vite::useHotFile(storage_path('framework/vite-dev-server-disabled'));
        }

        // Prompt 09 (§30): the signed-in layout gets its menu, user and domain switch from one composer, and every
        // paginator uses the AfroLandTech pagination view.
        View::composer('components.alt.layout.app', ShellComposer::class);
        Paginator::defaultView('components.alt.pagination');
        Paginator::defaultSimpleView('components.alt.pagination');

        if (ComponentGalleryController::enabled()) {
            Livewire::component('ui.gallery.demo-table', DemoTable::class);
        }
    }
}
