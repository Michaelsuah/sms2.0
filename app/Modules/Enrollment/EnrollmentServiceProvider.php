<?php

declare(strict_types=1);

namespace App\Modules\Enrollment;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Enrollment Management (Prompt 17; STU-05; §10.2, §10.2.3): learners placed in a class section per academic year, never refused for age. Routes: routes/school-records.php.
 */
final class EnrollmentServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'enrollment';
    }

    public function boot(): void
    {
        // Year and level ids held by this module's tables (no cross-module foreign keys, §9.11.6; ADR 0022 §2).
        $references = $this->app->make(CalendarReferences::class);
        $references->register('enrollment', 'enrollments', 'academic_year_id', null);
        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Enrolment', 'school.enrollment.index', 'enrollment.manage', 'students.enrollment', icon: 'clipboard-list'));
    }
}
