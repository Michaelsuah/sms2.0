<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\DeliveryReportController;
use App\Modules\Notifications\Http\Controllers\PushSubscriptionController;
use App\Modules\Notifications\Livewire\Platform\PlatformInboxPage;
use App\Modules\Notifications\Livewire\Platform\SmsCreditsConsole;
use App\Modules\Notifications\Livewire\School\InboxPage;
use App\Modules\Notifications\Livewire\School\NotificationSettingsPage;
use App\Modules\Notifications\Livewire\School\SendSmsPage;
use App\Modules\Notifications\Livewire\School\SmsCreditsPage;
use App\Modules\Notifications\Livewire\School\SmsHistoryPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 18 routes: Notification Engine and SMS credits (§12, §12.5). Every signed-in route uses the domain chain, then
| the permission (feature-aware, P07-F4); the components and services check permission, scope and feature again on
| every Livewire request and action. The inboxes need only a signed-in account of the domain: they show the user's own
| notices. The delivery-report webhook is not a page: no session, no CSRF, no tenant in the URL; signature-checked and
| throttled (DeliveryReportController). Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/sms/send', SendSmsPage::class)->middleware('authz.permission:school,sms.send')->name('sms.send');
    Route::livewire('/sms/history', SmsHistoryPage::class)->middleware('authz.permission:school,sms.history_view')->name('sms.history');
    Route::livewire('/sms/credits', SmsCreditsPage::class)->middleware('authz.permission:school,sms.credits_view')->name('sms.credits');
    Route::livewire('/notifications/settings', NotificationSettingsPage::class)->middleware('authz.permission:school,notifications.configure')->name('notifications.settings');
    Route::livewire('/notifications', InboxPage::class)->name('notifications');
    Route::post('/notifications/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('/notifications/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:20,1')->name('push.unsubscribe');
});

Route::middleware(['web', ...$chain('platform')])->prefix('platform')->name('platform.')->group(function () {
    Route::livewire('/sms', SmsCreditsConsole::class)->middleware('authz.permission:platform,sms.view')->name('sms');
    Route::livewire('/notifications', PlatformInboxPage::class)->name('notifications');
});

Route::post('/integrations/sms/{provider}/reports', DeliveryReportController::class)
    ->where('provider', '[a-z]{2,20}')->middleware('throttle:120,1')->name('integrations.sms.reports');
