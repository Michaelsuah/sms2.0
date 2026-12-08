<?php

declare(strict_types=1);

use App\Modules\SchoolConfig\Livewire\AuditLogPage;
use App\Modules\SchoolConfig\Livewire\RolesPage;
use App\Modules\SchoolConfig\Livewire\SettingsPage;
use App\Modules\SchoolConfig\Livewire\UsersPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 15 routes: School Configuration base set (§8.3, §22, §16.2, §18.2; PLT-04). School domain, same chain as every
| signed-in school route, then the permission (feature-aware middleware, P07-F4). The components check the permission
| and feature again on every Livewire request, and the services check them inside every action. Every route is listed
| in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () {
    Route::livewire('/settings', SettingsPage::class)->middleware('authz.permission:school,config.manage')->name('settings');
    Route::livewire('/users', UsersPage::class)->middleware('authz.permission:school,users.manage')->name('users');
    Route::livewire('/roles', RolesPage::class)->middleware('authz.permission:school,roles.manage')->name('roles');
    Route::livewire('/audit', AuditLogPage::class)->middleware('authz.permission:school,audit.view')->name('audit');
});
