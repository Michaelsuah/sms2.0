<?php

declare(strict_types=1);

use App\Modules\SchoolConfig\Livewire\AuditLogPage;
use App\Modules\SchoolConfig\Livewire\RolesPage;
use App\Modules\SchoolConfig\Livewire\SettingsPage;
use App\Modules\SchoolConfig\Livewire\UsersPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 task 1 (PLT-04; §8.3, §22, §16.2, §18.2): the school configuration screens render for the administrator.

uses(RefreshDatabase::class);

test('the four school configuration pages render for the School Administrator', function () {
    $school = Academic::school('p15-cfg');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        Livewire::actingAs($admin, 'school');
        Livewire::test(SettingsPage::class)->assertOk()->assertSee('Words your school uses');
        Livewire::test(UsersPage::class)->assertOk()->assertSee('Invite a staff member');
        Livewire::test(RolesPage::class)->assertOk()->assertSee('Permission catalog');
        Livewire::test(AuditLogPage::class)->assertOk()->assertSee('Audit log');
    });
});
