<?php

declare(strict_types=1);

use App\Modules\Classes\Livewire\ClassesPage;
use App\Modules\Classes\Livewire\ClassSubjectsPage;
use App\Modules\ClassSponsors\Livewire\SponsorsPage;
use App\Modules\Enrollment\Livewire\EnrollmentPage;
use App\Modules\Staff\Livewire\StaffMemberPage;
use App\Modules\Staff\Livewire\StaffPage;
use App\Modules\Subjects\Livewire\SubjectsPage;
use App\Modules\Timetable\Livewire\TimetablePage;
use Illuminate\Support\Facades\Route;

/*
| Prompt 17 routes: base staff records, classes, subjects, teachers by class, Class Sponsors, enrolment and the timetable
| (§10.2, §10.3, §10.3.1, §10.10; HR-01, CLS-01–CLS-03, STU-05). School domain only, same chain as every signed-in school
| route: domain → auth → tenant → session → device → MFA. Route middleware checks the permission that opens the page;
| the component checks the permission and the feature state on mount and on every Livewire request (RecordsPage), and
| every action checks again in its service. Ids in the URL are looked up in the RESOLVED school only (TEN-03). Every
| route is listed in tests/Authorization/matrix.php.
*/

$chain = fn (string $guard, ?string $tenant = null) => array_values(array_filter([
    'authz.domain:'.$guard, 'auth:'.$guard, $tenant, 'identity.session:'.$guard, 'identity.device:'.$guard, 'identity.mfa:'.$guard,
]));

$ulid = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

Route::middleware(['web', ...$chain('school', 'tenant')])->prefix('school')->name('school.')->group(function () use ($ulid) {
    Route::middleware('authz.permission:school,staff.view')->group(function () use ($ulid) {
        Route::livewire('/staff', StaffPage::class)->name('staff.index');
        Route::livewire('/staff/{staff}', StaffMemberPage::class)->where('staff', $ulid)->name('staff.show');
    });
    Route::livewire('/classes', ClassesPage::class)->middleware('authz.permission:school,classes.manage')->name('classes.index');
    Route::livewire('/subjects', SubjectsPage::class)->middleware('authz.permission:school,subjects.manage')->name('subjects.index');
    Route::livewire('/teachers-by-class', ClassSubjectsPage::class)->middleware('authz.permission:school,class_subjects.assign')->name('class_subjects.index');
    Route::livewire('/class-sponsors', SponsorsPage::class)->middleware('authz.permission:school,sponsors.assign')->name('sponsors.index');
    Route::livewire('/enrolment', EnrollmentPage::class)->middleware('authz.permission:school,enrollment.manage')->name('enrollment.index');
    Route::livewire('/timetable', TimetablePage::class)->middleware('authz.permission:school,timetable.view')->name('timetable.index');
});
