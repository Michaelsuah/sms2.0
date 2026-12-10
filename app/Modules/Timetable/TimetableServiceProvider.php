<?php

declare(strict_types=1);

namespace App\Modules\Timetable;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Timetable\Livewire\MyLessonsTodayWidget;
use App\Support\Modules\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * Timetable Management (Prompt 17; CLS-03; §10.3): school-defined slots, rooms and lessons with clash detection, class/teacher/student views, and the workload counts for Prompt 25. Routes: routes/school-records.php.
 */
final class TimetableServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'timetable';
    }

    public function boot(): void
    {
        // Year and level ids held by this module's tables (no cross-module foreign keys, §9.11.6; ADR 0022 §2).
        $references = $this->app->make(CalendarReferences::class);
        $references->register('timetable_slot', 'timetable_slots', 'academic_year_id', null);
        $references->register('timetable_entry', 'timetable_entries', 'academic_year_id', null);
        // Dashboard widgets (§30.2) owned by this module.
        Livewire::component('school-records.my-lessons-today', MyLessonsTodayWidget::class);
        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Timetable', 'school.timetable.index', 'timetable.view', 'timetable', icon: 'calendar'));
    }
}
