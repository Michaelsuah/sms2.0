<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Livewire\CorrectionsPage;
use App\Modules\AcademicCalendar\Livewire\LevelsPage;
use App\Modules\AcademicCalendar\Livewire\StructurePage;
use App\Modules\AcademicCalendar\Livewire\YearsPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 15 routes: Academic Year & Session Management (§9.11, §10.3, §10.3.2; ACS-01–ACS-07). School domain only, same
| chain as every signed-in school route: domain → auth → tenant → session → device → MFA. The permission is checked by
| route middleware where one permission opens the page, and by the component on mount and on every Livewire request
| (academic.structure_manage, or the correction approver permission on the corrections page), together with the
| academic_year feature state. A structure id in the URL is looked up in the RESOLVED school only (TEN-03). Every route
| is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school/academic')->name('school.academic.')->group(function () {
    Route::middleware('authz.permission:school,academic.structure_manage')->group(function () {
        Route::livewire('/levels', LevelsPage::class)->name('levels');
        Route::livewire('/years', YearsPage::class)->name('years');
        Route::livewire('/structures/{structure}', StructurePage::class)->where('structure', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')->name('structure');
    });
    Route::livewire('/corrections', CorrectionsPage::class)->name('corrections');
});
