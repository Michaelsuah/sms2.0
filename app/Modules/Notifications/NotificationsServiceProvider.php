<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Integrations\Push\PushProvider;
use App\Integrations\Push\WebPushProvider;
use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\FeatureManagement\Preview\PendingItemsProvider;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\Notifications\Adapters\EngineFeatureNoticeChannel;
use App\Modules\Notifications\Adapters\EngineIdentityReviewNotifier;
use App\Modules\Notifications\Adapters\EngineLifecycleNotifier;
use App\Modules\Notifications\Adapters\EngineOnboardingNotifier;
use App\Modules\Notifications\Adapters\ScheduledSmsPendingItems;
use App\Modules\Notifications\Console\DispatchScheduledCommand;
use App\Modules\Notifications\Console\ReconcileSmsCommand;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\SmsCreditAlertListener;
use App\Modules\Notifications\Security\EngineSecurityMessenger;
use App\Modules\Notifications\Security\EngineSmsGateway;
use App\Modules\Onboarding\Notifications\OnboardingNotifier;
use App\Modules\SmsCredits\Events\EmergencyCreditsUsed;
use App\Modules\SmsCredits\Events\LowBalanceReached;
use App\Modules\SmsCredits\Events\PlatformBalanceNegative;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotifier;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

/**
 * The central, SMS-first Notification Engine (Prompt 18; NOT-01–NOT-03, COM-04, COM-05, §12; ADR 0023). Every module
 * notifies through it: the interim notifiers of Prompts 06, 08, 12, 13 and 16 are bound here to engine-backed
 * adapters. Routes: routes/notifications.php (school SMS pages, inbox, push subscription, platform SMS console, the
 * provider delivery-report webhook). Scheduled: notifications:dispatch-scheduled (every minute), sms:reconcile
 * (nightly), both in routes/console.php.
 */
final class NotificationsServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'notifications';
    }

    public function register(): void
    {
        // The fake keeps what it "sent" for tests and development; one instance per process.
        $this->app->singleton(FakeSmsProvider::class);
        $this->app->bind(PushProvider::class, WebPushProvider::class);
        $this->app->scoped(NotificationEngine::class);

        $this->app->bind(SecurityMessenger::class, EngineSecurityMessenger::class);
        $this->app->bind(SmsGateway::class, EngineSmsGateway::class);
        // Singletons: Prompt 12 and 13 tests read what was handed over in this process.
        $this->app->singleton(OnboardingNotifier::class, EngineOnboardingNotifier::class);
        $this->app->singleton(LifecycleNotifier::class, EngineLifecycleNotifier::class);
        $this->app->bind(IdentityReviewNotifier::class, EngineIdentityReviewNotifier::class);
        $this->app->bind(FeatureNoticeChannel::class, EngineFeatureNoticeChannel::class);
        // P08-F2: scheduled SMS are pending items of the SMS feature (impact preview before Read-only or Inactive).
        $this->app->tag([ScheduledSmsPendingItems::class], PendingItemsProvider::TAG);
    }

    public function boot(): void
    {
        Event::listen(EmergencyCreditsUsed::class, [SmsCreditAlertListener::class, 'emergency']);
        Event::listen(LowBalanceReached::class, [SmsCreditAlertListener::class, 'lowBalance']);
        Event::listen(PlatformBalanceNegative::class, [SmsCreditAlertListener::class, 'platformNegative']);

        $this->loadViewsFrom(resource_path('views/notifications'), 'notifications');
        Route::group([], base_path('routes/notifications.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::School, 'Notices', 'school.notifications', null, icon: 'inbox'));
        $menu->register(new MenuItem(AuthGuard::School, 'Send SMS', 'school.sms.send', 'sms.send', icon: 'send'));
        $menu->register(new MenuItem(AuthGuard::School, 'SMS history', 'school.sms.history', 'sms.history_view', icon: 'history'));
        $menu->register(new MenuItem(AuthGuard::School, 'SMS credits', 'school.sms.credits', 'sms.credits_view', icon: 'wallet'));
        $menu->register(new MenuItem(AuthGuard::School, 'Notification settings', 'school.notifications.settings', 'notifications.configure', icon: 'bell'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'Notices', 'platform.notifications', null, icon: 'inbox'));
        $menu->register(new MenuItem(AuthGuard::Platform, 'SMS credits', 'platform.sms', 'sms.view', icon: 'wallet'));

        if ($this->app->runningInConsole()) {
            $this->commands([DispatchScheduledCommand::class, ReconcileSmsCommand::class]);
        }
    }
}
