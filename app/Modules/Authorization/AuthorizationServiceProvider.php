<?php

declare(strict_types=1);

namespace App\Modules\Authorization;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Console\CatalogDocumentCommand;
use App\Modules\Authorization\Console\SyncCatalogCommand;
use App\Modules\Authorization\Geo\GeoScope;
use App\Modules\Authorization\Http\Middleware\EnsureDomain;
use App\Modules\Authorization\Http\Middleware\RequirePermission;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Authorization\Scope\GuardianLinks;
use App\Modules\Authorization\Scope\NoGuardianLinks;
use App\Modules\Authorization\Scope\NoSchoolAssignments;
use App\Modules\Authorization\Scope\SchoolAssignments;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlatformContext;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/**
 * Authorization for the four domains (Prompt 07, ADR 0010, AUZ-01–AUZ-06, §16, §18.5, D-03, D-60).
 */
final class AuthorizationServiceProvider extends ModuleServiceProvider
{
    public const MIDDLEWARE = [
        'authz.domain' => EnsureDomain::class,
        'authz.permission' => RequirePermission::class,
    ];

    public function moduleKey(): string
    {
        return 'authorization';
    }

    public function register(): void
    {
        // Request/job scoped: permission answers are memoised for one request or one job, never across them.
        $this->app->scoped(Permissions::class);
        $this->app->singleton(DomainMenu::class);

        // Fail-closed defaults until the owning prompts bind the real sources (tracked in the register).
        // FeatureGate is bound by the Feature Management module (Prompt 08, RuntimeFeatureGate) and GeoAssignmentSource
        // by the Registry module (Prompt 10, RegistryGeoAssignments).
        $this->app->bindIf(GuardianLinks::class, NoGuardianLinks::class);           // Prompt 16
        $this->app->bindIf(SchoolAssignments::class, NoSchoolAssignments::class);   // Prompt 17 (ClassSponsors module binds the tables)
        // Scoped: the assignment memo lives for one request or job (P07-F7).
        $this->app->scoped(ScopeEvaluator::class);
    }

    public function boot(Router $router): void
    {
        foreach (self::MIDDLEWARE as $alias => $class) {
            $router->aliasMiddleware($alias, $class);
        }

        // Livewire re-applies only persistent middleware to /livewire/update: domain and permission checks run there too.
        Livewire::addPersistentMiddleware(array_values(self::MIDDLEWARE));

        // §16.4: the mandatory governance scope filter, on Eloquent and query builders alike.
        $macro = function (GeoScope $scope, array $columns) {
            // Laravel binds $this to the builder when the macro is called; PHPStan cannot see that rebinding.
            /** @var EloquentBuilder<Model>|QueryBuilder $this @phpstan-ignore varTag.nativeType */
            return $scope->apply($this, $columns);
        };
        EloquentBuilder::macro('withinGeoScope', $macro);
        QueryBuilder::macro('withinGeoScope', $macro);

        // AUZ-05: support access is the individually granted platform permission support.access (Prompt 05 API).
        Gate::define(PlatformContext::ABILITY, fn ($user, ?Tenant $tenant = null) => $user instanceof CentralUser
            && $user->domain === 'platform' && $tenant !== null && app(Permissions::class)->has($user, 'support.access'));

        $menu = $this->app->make(DomainMenu::class);
        foreach (AuthGuard::cases() as $guard) {
            $menu->register(new MenuItem($guard, 'Home', $guard->homeRoute(), icon: 'house'));
            $menu->register(new MenuItem($guard, 'Where you are signed in', $guard->route('sessions'), icon: 'monitor-smartphone'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCatalogCommand::class, CatalogDocumentCommand::class]);
        }
    }
}
