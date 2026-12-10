<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar;

use App\Modules\AcademicCalendar\Actions\AcademicAuthority;
use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\AcademicCalendar\Api\StructureReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Academic Year & Session Management (Prompt 15; ACS-01–ACS-07; §9.11, §10.3, §10.3.2; ADR 0020): academic levels and
 * curriculum versions, academic years, versioned and lockable structures with separate final examinations, controlled
 * corrections (D-60), and the AcademicCalendar API that every other module uses (§9.11.6). Routes: routes/academic.php.
 */
final class AcademicCalendarServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'academic-calendar';
    }

    public function register(): void
    {
        // One registry per application: modules add their record types in their own providers (Prompts 19, 20).
        $this->app->singleton(StructureReferences::class);
        // Tables of other modules that hold a year or level id (Prompt 17 school records); no foreign keys across modules.
        $this->app->singleton(CalendarReferences::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/academic-calendar'), 'academic-calendar');
        Route::group([], base_path('routes/academic.php'));

        $menu = $this->app->make(DomainMenu::class);
        $menu->register(new MenuItem(AuthGuard::School, 'Academic set-up', 'school.academic.years', AcademicAuthority::MANAGE, AcademicAuthority::FEATURE, icon: 'calendar-days'));
        $menu->register(new MenuItem(AuthGuard::School, 'Structure corrections', 'school.academic.corrections', AcademicAuthority::APPROVE, AcademicAuthority::FEATURE, icon: 'file-pen-line'));
    }
}
