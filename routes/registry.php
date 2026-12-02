<?php

declare(strict_types=1);

use App\Modules\Registry\Livewire\CountiesPage;
use App\Modules\Registry\Livewire\CountyPage;
use App\Modules\Registry\Livewire\DistrictPage;
use App\Modules\Registry\Livewire\DistrictsPage;
use App\Modules\Registry\Livewire\GovernanceAssignmentsPage;
use App\Modules\Registry\Livewire\RegistryHistoryPage;
use App\Modules\Registry\Livewire\SchoolPage;
use App\Modules\Registry\Livewire\SchoolsPage;
use Illuminate\Support\Facades\Route;

/*
| Registry and governance-assignment routes (Prompt 10, §8.5, §8.6.4). Platform domain only, same chain as every
| signed-in platform route: domain → auth → session → device → MFA, then the permission. The permission middleware is
| feature-aware: platform.geography (registry.manage) and governance.assignments (governance.users_manage) must be
| released. Codes in URLs are the permanent public codes; internal ids are never shown. Every route is listed in
| tests/Authorization/matrix.php.
*/

$chain = ['authz.domain:platform', 'auth:platform', 'identity.session:platform', 'identity.device:platform', 'identity.mfa:platform'];

Route::middleware(['web', ...$chain, 'authz.permission:platform,registry.manage'])->prefix('platform/registry')->name('platform.registry.')->group(function () {
    Route::livewire('/counties', CountiesPage::class)->name('counties');
    Route::livewire('/counties/{county}', CountyPage::class)->name('county');
    Route::livewire('/districts', DistrictsPage::class)->name('districts');
    Route::livewire('/districts/{district}', DistrictPage::class)->name('district');
    Route::livewire('/schools', SchoolsPage::class)->name('schools');
    Route::livewire('/schools/{schoolCode}', SchoolPage::class)->name('school');
    Route::livewire('/history', RegistryHistoryPage::class)->name('history');
});

Route::middleware(['web', ...$chain, 'authz.permission:platform,governance.users_manage'])->prefix('platform/governance')->name('platform.governance.')->group(function () {
    Route::livewire('/assignments', GovernanceAssignmentsPage::class)->name('assignments');
});
