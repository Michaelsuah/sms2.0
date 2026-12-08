<?php

declare(strict_types=1);

use App\Modules\Mapping\Http\LocationApiController;
use App\Modules\Mapping\Http\LocationPhotoController;
use App\Modules\Mapping\Http\SchoolGeoController;
use App\Modules\Mapping\Livewire\GovernanceMapPage;
use App\Modules\Mapping\Livewire\MapReleasesPage;
use App\Modules\Mapping\Livewire\School\LocationCorrectionPage;
use App\Modules\Mapping\Livewire\SchoolLocationPage;
use App\Modules\Mapping\Livewire\SchoolMapPage;
use App\Modules\Mapping\Livewire\VerificationsPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 14 routes: School Network Map, location capture and verification (§8.8, MAP-01–MAP-05). Same chain as every
| signed-in route of the domain: domain → auth → (tenant) → session → device → MFA. Screens authorize in the component
| on every request (domain + permission + platform.mapping feature state); the JSON endpoints authorize in the controller
| on every request. The GeoJSON endpoints live under /api/v1/{domain} (api-development skill) and use the session (same
| origin). Writes need an Idempotency-Key (offline submissions, §14.7). There is NO public map route: it stays disabled
| until EV-12 is closed (Prompt 33). Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('platform')])->prefix('platform')->name('platform.')->group(function () {
    Route::prefix('map')->name('map.')->group(function () {
        Route::livewire('/', SchoolMapPage::class)->name('index');
        Route::livewire('/verifications', VerificationsPage::class)->name('verifications');
        Route::livewire('/releases', MapReleasesPage::class)->name('releases');
        Route::get('/locations/{location}/photo', LocationPhotoController::class)->where('location', '[0-9A-Za-z]{1,26}')
            ->middleware('throttle:60,1')->name('location.photo');
    });
    Route::livewire('/console/schools/{code}/location', SchoolLocationPage::class)->where('code', '[A-Za-z0-9]{1,16}')->name('console.school.location');
});

Route::middleware(['web', ...$chain('governance')])->prefix('governance')->name('governance.')->group(function () {
    Route::livewire('/map', GovernanceMapPage::class)->name('map');
});

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/location', LocationCorrectionPage::class)->name('location');
});

// JSON API (§8.8.4, §14.7).
Route::middleware(['web', ...$chain('platform')])->prefix('api/v1/platform')->name('api.platform.')->group(function () {
    Route::get('/schools/geo', [SchoolGeoController::class, 'platform'])->middleware('throttle:120,1')->name('schools.geo');
    Route::post('/schools/{code}/locations', [LocationApiController::class, 'capture'])->where('code', '[A-Za-z0-9]{1,16}')
        ->middleware(['throttle:30,1', 'idempotent'])->name('schools.locations');
});

Route::middleware(['web', ...$chain('governance')])->prefix('api/v1/governance')->name('api.governance.')->group(function () {
    Route::get('/schools/geo', [SchoolGeoController::class, 'governance'])->middleware('throttle:120,1')->name('schools.geo');
});

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('api/v1/school')->name('api.school.')->group(function () {
    Route::post('/location-corrections', [LocationApiController::class, 'correction'])->middleware(['throttle:10,1', 'idempotent'])->name('location-corrections');
});
