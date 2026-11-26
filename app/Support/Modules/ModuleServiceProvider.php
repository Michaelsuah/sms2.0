<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\ServiceProvider;

/**
 * Base service provider for a module in app/Modules/<Module>/ (ADR 0004). Register it in config('alt.modules').
 *
 * A module provider binds its own services, routes, Livewire components and policies. It never touches another
 * module's internals; shared code lives in app/Support.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** The module's kebab-case key, used for storage paths, audit domains and the feature catalog (Prompt 08). */
    abstract public function moduleKey(): string;
}
