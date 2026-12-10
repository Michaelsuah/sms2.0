<?php

declare(strict_types=1);

namespace App\Modules\Staff;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Authorization\Menus\MenuItem;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Base staff records (Prompt 17; HR-01; §10.10 rows 1, 2 and 4; ADR 0022 §1–§3): staff profile, employee numbers, employment type, positions and departments, account link. The rest of Human Resources is Prompt 25. Routes: routes/school-records.php.
 */
final class StaffServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'staff';
    }

    public function boot(): void
    {
        $this->app->make(DomainMenu::class)->register(new MenuItem(AuthGuard::School, 'Staff', 'school.staff.index', 'staff.view', 'hr.staff_records', icon: 'user-round'));
    }
}
