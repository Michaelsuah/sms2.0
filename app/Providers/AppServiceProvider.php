<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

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
    }
}
