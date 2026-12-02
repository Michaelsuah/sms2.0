<?php

declare(strict_types=1);

namespace App\Modules\Onboarding;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Onboarding\Console\ReinviteAdministratorCommand;
use App\Modules\Onboarding\Livewire\OnboardingRecordsTable;
use App\Modules\Onboarding\Notifications\LogOnboardingNotifier;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Support\Modules\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * School onboarding and provisioning (Prompt 12; GEO-04, PLT-02, PLT-03, TEN-09; §8.5, §9.9, §15.7; ADR 0017).
 * Routes are in routes/onboarding.php (loaded by PlatformAdminServiceProvider with the console).
 */
final class OnboardingServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'onboarding';
    }

    public function register(): void
    {
        // D12-3: no notice reaches a person until the Notification Engine (Prompt 18) rebinds this.
        $this->app->singleton(OnboardingNotifier::class, LogOnboardingNotifier::class);
    }

    public function boot(): void
    {
        Livewire::component('onboarding.records-table', OnboardingRecordsTable::class);

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::Platform, 'School onboarding', 'platform.onboarding.index', 'onboarding.manage|onboarding.approve|tenant.provision', icon: 'clipboard-list'));
        $menu->register(new MenuItem(AuthGuard::School, 'School profile', 'school.profile', 'profile.request_change', icon: 'school'));
        $menu->register(new MenuItem(AuthGuard::School, 'AfroLandTech support access', 'school.support-log', 'audit.view', icon: 'shield-check'));

        if ($this->app->runningInConsole()) {
            $this->commands([ReinviteAdministratorCommand::class]);
        }
    }
}
