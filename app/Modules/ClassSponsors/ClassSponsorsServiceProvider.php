<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Authorization\Scope\SchoolAssignments;
use App\Modules\ClassSponsors\Livewire\SponsoredClassWidget;
use App\Modules\ClassSponsors\Livewire\UnsponsoredClassesWidget;
use App\Modules\ClassSponsors\Scope\EloquentSchoolAssignments;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * Class Sponsor and Assistant Sponsor assignment (Prompt 17; CLS-02; §10.3.1) and the real source of the assignment scope (SchoolAssignments → EloquentSchoolAssignments; AUZ-03). Routes: routes/school-records.php.
 */
final class ClassSponsorsServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'class-sponsors';
    }

    public function register(): void
    {
        // Replaces the fail-closed default of the Authorization module (NoSchoolAssignments).
        $this->app->bind(SchoolAssignments::class, EloquentSchoolAssignments::class);
    }

    public function boot(): void
    {
        // Year and level ids held by this module's tables (no cross-module foreign keys, §9.11.6; ADR 0022 §2).
        $references = $this->app->make(CalendarReferences::class);
        $references->register('class_sponsor_assignment', 'class_sponsor_assignments', 'academic_year_id', null);
        // Dashboard widgets (§30.2) owned by this module.
        Livewire::component('school-records.sponsored-class', SponsoredClassWidget::class);
        Livewire::component('school-records.unsponsored-classes', UnsponsoredClassesWidget::class);
        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Class Sponsors', 'school.sponsors.index', 'sponsors.assign', 'class_sponsors', icon: 'shield-check'));
    }
}
