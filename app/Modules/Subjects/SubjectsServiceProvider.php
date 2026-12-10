<?php

declare(strict_types=1);

namespace App\Modules\Subjects;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Subject Management (Prompt 17; CLS-01; §10.3): the school subject catalog and its link to the curriculum versions of Prompt 15 (P15-F4). Routes: routes/school-records.php.
 */
final class SubjectsServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'subjects';
    }

    public function boot(): void
    {
        // Year and level ids held by this module's tables (no cross-module foreign keys, §9.11.6; ADR 0022 §2).
        $references = $this->app->make(CalendarReferences::class);
        $references->register('subject_level', 'subject_academic_levels', null, 'academic_level_id');
        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Subjects', 'school.subjects.index', 'subjects.manage', 'subjects', icon: 'book-open'));
    }
}
