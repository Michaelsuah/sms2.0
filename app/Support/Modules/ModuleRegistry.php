<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Registers the module service providers listed in config('alt.modules') (ADR 0004).
 */
final class ModuleRegistry
{
    /**
     * @param  list<class-string>  $providers
     */
    public static function register(Application $app, array $providers): void
    {
        foreach ($providers as $provider) {
            if (! is_subclass_of($provider, ModuleServiceProvider::class)) {
                throw new InvalidArgumentException("{$provider} in config('alt.modules') must extend ".ModuleServiceProvider::class.'.');
            }

            $app->register($provider);
        }
    }
}
