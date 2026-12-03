<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Auth\CentralUserProvider;
use App\Modules\Identity\Auth\SchoolUserProvider;
use App\Modules\Identity\Console\CreateUserCommand;
use App\Modules\Identity\Console\DemoAccountsCommand;
use App\Modules\Identity\Http\Middleware\EnforceSession;
use App\Modules\Identity\Http\Middleware\EnsureDeviceAllowed;
use App\Modules\Identity\Http\Middleware\EnsureMfa;
use App\Modules\Identity\Http\Middleware\RequiresRecentAuth;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Notifications\DefaultSecurityMessenger;
use App\Support\Notifications\FakeSmsGateway;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;
use App\Support\Security\LoggingSecurityAlerts;
use App\Support\Security\SecurityAlerts;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/**
 * Identity and authentication for the four domains (Prompt 06, ADR 0009, AUT-01–AUT-04, D-61).
 */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    public const MIDDLEWARE = [
        'identity.session' => EnforceSession::class,
        'identity.device' => EnsureDeviceAllowed::class,
        'identity.mfa' => EnsureMfa::class,
        'identity.recent' => RequiresRecentAuth::class,
    ];

    public function moduleKey(): string
    {
        return 'identity';
    }

    public function register(): void
    {
        // Until the Notification Engine (Prompt 18) and security monitoring (Prompt 38) rebind them.
        $this->app->singleton(SmsGateway::class, FakeSmsGateway::class);
        $this->app->bindIf(SecurityMessenger::class, DefaultSecurityMessenger::class);
        $this->app->bindIf(SecurityAlerts::class, LoggingSecurityAlerts::class);
    }

    public function boot(Router $router): void
    {
        // Prompt 12: activation pages have their own counter per address. An unnamed throttle shares one counter per IP
        // across every route that uses one, so busy pages could lock people out of their activation link (a whole
        // school often sits behind one address).
        RateLimiter::for('activation', fn (Request $request) => Limit::perMinute(30)->by('activation|'.$request->ip()));
        Auth::provider('central', fn ($app, array $config) => new CentralUserProvider($app['hash'], (string) $config['domain']));
        Auth::provider('school', fn ($app, array $config) => new SchoolUserProvider($app, $app['hash'], (string) $config['user_type']));

        foreach (self::MIDDLEWARE as $alias => $class) {
            $router->aliasMiddleware($alias, $class);
        }

        // Livewire re-applies only persistent middleware to /livewire/update: every identity control must run there too.
        Livewire::addPersistentMiddleware(array_values(self::MIDDLEWARE));

        $this->loadViewsFrom(resource_path('views/identity'), 'identity');
        Route::group([], base_path('routes/identity.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class, DemoAccountsCommand::class]);
        }
    }
}
