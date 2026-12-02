<?php

declare(strict_types=1);

use App\Modules\Onboarding\Http\PhotoController;
use App\Modules\Onboarding\Livewire\OnboardingForm;
use App\Modules\Onboarding\Livewire\OnboardingIndex;
use App\Modules\Onboarding\Livewire\OnboardingRecordPage;
use App\Modules\Onboarding\Livewire\School\SchoolProfilePage;
use App\Modules\Onboarding\Livewire\School\SupportLogPage;
use App\Modules\PlatformAdmin\Livewire\AuditPage;
use App\Modules\PlatformAdmin\Livewire\ChangeRequestsPage;
use App\Modules\PlatformAdmin\Livewire\ConfigPage;
use App\Modules\PlatformAdmin\Livewire\ListsPage;
use App\Modules\PlatformAdmin\Livewire\MonitoringPage;
use App\Modules\PlatformAdmin\Livewire\SchoolDetail;
use App\Modules\PlatformAdmin\Livewire\SchoolsConsole;
use App\Modules\PlatformAdmin\Livewire\SupportPage;
use App\Modules\PlatformAdmin\Livewire\SupportView;
use Illuminate\Support\Facades\Route;

/*
| Prompt 12 routes: platform console, school onboarding, support access (platform domain) and the school's own
| profile and support log (school domain). Same chain as every signed-in route of the domain: domain → auth →
| (tenant) → session → device → MFA, then the permission. Screens open to several permissions (console, onboarding)
| authorize in the component on every request (AuthorizesComponent); single-permission screens also use
| authz.permission. URLs carry permanent codes and references only, never internal ids, except a support session id,
| which is checked against its owner. Route patterns are loose on purpose: the domain and permission refusals (403) come
| before any format check (Prompt 07 AC2); the screens validate the exact format after authorizing (404). Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('platform')])->prefix('platform')->name('platform.')->group(function () {
    Route::prefix('onboarding')->name('onboarding.')->group(function () {
        Route::livewire('/', OnboardingIndex::class)->name('index');
        Route::livewire('/new', OnboardingForm::class)->middleware('authz.permission:platform,onboarding.manage')->name('create');
        Route::livewire('/{reference}', OnboardingRecordPage::class)->where('reference', '[A-Za-z0-9-]{1,16}')->name('show');
        Route::livewire('/{reference}/edit', OnboardingForm::class)->where('reference', '[A-Za-z0-9-]{1,16}')->middleware('authz.permission:platform,onboarding.manage')->name('edit');
        Route::get('/{reference}/photo/{kind}', PhotoController::class)->where(['reference' => '[A-Za-z0-9-]{1,16}', 'kind' => '[a-z]{1,16}'])
            ->middleware(['authz.permission:platform,onboarding.contacts_view', 'throttle:60,1'])->name('photo');
    });

    Route::prefix('console')->name('console.')->group(function () {
        Route::livewire('/', SchoolsConsole::class)->name('schools');
        Route::livewire('/schools/{code}', SchoolDetail::class)->where('code', '[A-Za-z0-9]{1,16}')->name('school');
        Route::livewire('/lists', ListsPage::class)->middleware('authz.permission:platform,onboarding.manage')->name('lists');
        Route::livewire('/change-requests', ChangeRequestsPage::class)->middleware('authz.permission:platform,onboarding.manage')->name('change-requests');
        Route::livewire('/monitoring', MonitoringPage::class)->name('monitoring');
        Route::livewire('/audit', AuditPage::class)->middleware('authz.permission:platform,audit.view')->name('audit');
        Route::livewire('/configuration', ConfigPage::class)->name('config');
    });

    Route::prefix('support')->name('support.')->middleware('authz.permission:platform,support.access')->group(function () {
        Route::livewire('/', SupportPage::class)->name('index');
        Route::livewire('/{session}', SupportView::class)->where('session', '[0-9A-Za-z]{1,32}')->name('view');
    });
});

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/profile', SchoolProfilePage::class)->middleware('authz.permission:school,profile.request_change')->name('profile');
    Route::livewire('/support-access', SupportLogPage::class)->middleware('authz.permission:school,audit.view')->name('support-log');
});
