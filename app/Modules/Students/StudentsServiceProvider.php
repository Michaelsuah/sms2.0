<?php

declare(strict_types=1);

namespace App\Modules\Students;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Students\Actions\StudentAuthority;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Students, Guardians and Admissions (Prompt 16; STU-01–STU-04, LID-03; §10.2–§10.2.3; ADR 0021): the school's
 * student records, Student ID generator, registration flow with the Learner Identity Service, lifecycle, guardians,
 * school form fields and the admissions foundation. School database only. Routes: routes/students.php.
 */
final class StudentsServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'students';
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/students'), 'students');
        Route::group([], base_path('routes/students.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::School, 'Students', 'school.students.index', StudentAuthority::VIEW, StudentAuthority::FEATURE, icon: 'users'));
        $menu->register(new MenuItem(AuthGuard::School, 'Admissions', 'school.admissions.index', StudentAuthority::ADMISSIONS, StudentAuthority::ADMISSIONS_FEATURE, icon: 'clipboard-list'));
        $menu->register(new MenuItem(AuthGuard::School, 'Student form fields', 'school.students.fields', StudentAuthority::CONFIGURE, StudentAuthority::CONFIG_FEATURE, icon: 'list-checks'));
    }
}
