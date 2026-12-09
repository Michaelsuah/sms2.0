<?php

declare(strict_types=1);

use App\Modules\Admissions\Livewire\AdmissionsPage;
use App\Modules\Students\Livewire\FormFieldsPage;
use App\Modules\Students\Livewire\RegisterPage;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Livewire\StudentsPage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 16 routes: students, registration, guardians, form fields and admissions (§10.2–§10.2.3; STU-01–STU-04,
| LID-02, LID-03). School domain only, same chain as every signed-in school route: domain → auth → tenant → session →
| device → MFA. Route middleware checks the permission that opens the page; the component checks the permission and the
| feature state on mount and on every Livewire request, and every action checks again in its service. Ids in the URL are
| looked up in the RESOLVED school only (TEN-03). Every route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

$ulid = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () use ($ulid) {
    Route::middleware('authz.permission:school,students.view')->group(function () use ($ulid) {
        Route::livewire('/students', StudentsPage::class)->name('students.index');
        Route::livewire('/students/{student}', StudentPage::class)->where('student', $ulid)->name('students.show');
    });
    Route::livewire('/students/register', RegisterPage::class)->middleware('authz.permission:school,students.register')->name('students.register');
    Route::livewire('/students/register/applicant/{applicant}', RegisterPage::class)->where('applicant', $ulid)
        ->middleware(['authz.permission:school,students.register', 'authz.permission:school,admissions.manage'])->name('students.register_applicant');
    Route::livewire('/students/form-fields', FormFieldsPage::class)->middleware('authz.permission:school,config.manage')->name('students.fields');
    Route::livewire('/admissions', AdmissionsPage::class)->middleware('authz.permission:school,admissions.manage')->name('admissions.index');
});
