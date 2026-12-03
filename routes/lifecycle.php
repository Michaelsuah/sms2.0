<?php

declare(strict_types=1);

use App\Modules\TenantExport\Http\ExportDownloadController;
use App\Modules\TenantExport\Http\StructuredExportDownloadController;
use App\Modules\TenantExport\Livewire\ExportsPage;
use App\Modules\TenantLifecycle\Livewire\DeletionRequestPage;
use App\Modules\TenantLifecycle\Livewire\DeletionRequestsPage;
use App\Modules\TenantLifecycle\Livewire\LifecyclePage;
use App\Modules\TenantLifecycle\Livewire\School\OffboardingPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 13 routes: tenant lifecycle, deletion approval and tenant export (platform domain), and the school's own
| offboarding page and structured export download (school domain). Same chain as routes/onboarding.php. The school
| routes use tenant:offboarding (ResolutionPurpose::Offboarding) so a Suspended or Archived school can still reach its
| notices and its export (D-24, §9.10.5) and nothing else. Multi-permission screens authorize in the component on every
| request; single-permission routes also use authz.permission. Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('platform')])->prefix('platform')->name('platform.')->group(function () {
    Route::prefix('console')->name('console.')->group(function () {
        Route::livewire('/schools/{code}/lifecycle', LifecyclePage::class)->where('code', '[A-Za-z0-9]{1,16}')->name('school.lifecycle');
        Route::livewire('/schools/{code}/exports', ExportsPage::class)->where('code', '[A-Za-z0-9]{1,16}')->name('school.exports');
        Route::livewire('/deletions', DeletionRequestsPage::class)->name('deletions');
        Route::livewire('/deletions/{request}', DeletionRequestPage::class)->where('request', '[0-9A-Za-z]{1,32}')->name('deletion');
    });

    // D13-1: the single-use, 15-minute link to an encrypted export bundle. Refusals are 404 (no oracle).
    Route::get('/exports/download/{download}/{token}', ExportDownloadController::class)
        ->where(['download' => '[0-9A-Za-z]{1,32}', 'token' => '[0-9A-Za-z]{1,128}'])
        ->middleware(['authz.permission:platform,tenant.export', 'throttle:10,1'])->name('exports.download');
});

Route::middleware(['web', ...$chain('school', 'tenant:offboarding')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/offboarding', OffboardingPage::class)->name('offboarding');
    Route::get('/offboarding/exports/{export}', StructuredExportDownloadController::class)->where('export', '[0-9A-Za-z]{1,32}')
        ->middleware(['authz.permission:school,export.data', 'throttle:20,1'])->name('offboarding.export');
});
