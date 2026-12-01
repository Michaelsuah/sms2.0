<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Livewire\BulkActivation;
use App\Modules\FeatureManagement\Livewire\FeatureCatalogPage;
use App\Modules\FeatureManagement\Livewire\FeatureHistory;
use App\Modules\FeatureManagement\Livewire\PlansPage;
use App\Modules\FeatureManagement\Livewire\SchoolFeatures;
use App\Modules\FeatureManagement\Livewire\SchoolList;
use App\Modules\FeatureManagement\Livewire\SchoolModules;
use Illuminate\Support\Facades\Route;

/*
| Feature management routes (Prompt 08, §8.7.2, §8.4.1, FEA-02). Same chain as every signed-in route of the domain
| (routes/identity.php): domain → auth → tenant (school) → session → device → MFA, then the permission. The permission
| middleware is feature-aware (P07-F4): platform.features must be released (it is: pilot).
|
| Platform: features.activate for activation screens (only the platform permission changes states, §8.7 security);
| plans.manage for plan entitlements. School: features.request — the school sees its modules and asks; it never
| changes a state (§8.4.1, §22). Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.($guard === 'school' ? 'school' : $guard), 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('platform')])->prefix('platform/features')->name('platform.features.')->group(function () {
    Route::middleware('authz.permission:platform,features.activate')->group(function () {
        Route::livewire('/', FeatureCatalogPage::class)->name('catalog');
        Route::livewire('/schools', SchoolList::class)->name('schools');
        Route::livewire('/schools/{school}', SchoolFeatures::class)->where('school', '[A-Za-z0-9-]{1,32}')->name('school');
        Route::livewire('/bulk', BulkActivation::class)->name('bulk');
        Route::livewire('/history', FeatureHistory::class)->name('history');
    });

    Route::livewire('/plans', PlansPage::class)->middleware('authz.permission:platform,plans.manage')->name('plans');
});

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/features', SchoolModules::class)->middleware('authz.permission:school,features.request')->name('features');
});
