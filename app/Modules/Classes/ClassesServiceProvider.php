<?php

declare(strict_types=1);

namespace App\Modules\Classes;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Class Management and Class-Subject Management (Prompt 17; CLS-01; §10.3): class levels with graduating classes, class sections per year, and the teachers of each class and subject (the subject teacher's assignment scope). Also holds the shared pieces of the Prompt 17 school-record screens (SchoolRecordsAuthority, RecordsPage, views 'school-records::'). Routes: routes/school-records.php.
 */
final class ClassesServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'classes';
    }

    public function boot(): void
    {
        // Year and level ids held by this module's tables (no cross-module foreign keys, §9.11.6; ADR 0022 §2).
        $references = $this->app->make(CalendarReferences::class);
        $references->register('class_level', 'class_levels', null, 'academic_level_id');
        $references->register('class_section', 'class_sections', 'academic_year_id', null);
        $references->register('class_subject_assignment', 'class_subject_assignments', 'academic_year_id', null);
        $this->loadViewsFrom(resource_path('views/school-records'), 'school-records');
        Route::group([], base_path('routes/school-records.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::School, 'Classes', 'school.classes.index', 'classes.manage', 'classes', icon: 'school'));
        $menu->register(new MenuItem(AuthGuard::School, 'Teachers by class', 'school.class_subjects.index', 'class_subjects.assign', 'class_subjects', icon: 'users'));
    }
}
