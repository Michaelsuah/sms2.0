<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Console\ListTenantsCommand;
use App\Modules\Tenancy\Console\MigrateTenantsCommand;
use App\Modules\Tenancy\Console\ProvisionTenantCommand;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/**
 * Database-per-school tenancy (Prompt 05, ADR 0008, §9). Binds the Tenant Database Resolver's context as the
 * CurrentTenant that the Prompt 04 foundations use.
 */
final class TenancyServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'tenancy';
    }

    public function register(): void
    {
        // Fresh per request and per queued job; never shared between them.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(CurrentTenant::class, fn ($app) => $app->make(TenantContext::class));
        $this->app->singleton(TenantDatabaseResolver::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ProvisionTenantCommand::class, MigrateTenantsCommand::class, ListTenantsCommand::class]);
        }

        // Livewire re-applies only "persistent" middleware to /livewire/update; school components need their school.
        Livewire::addPersistentMiddleware([ResolveTenant::class]);

        // A queue worker starts every job with no school resolved, even if an earlier job died without cleaning up.
        Event::listen(Looping::class, fn () => $this->app->make(TenantDatabaseResolver::class)->deactivate());
    }
}
