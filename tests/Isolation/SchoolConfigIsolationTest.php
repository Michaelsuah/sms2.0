<?php

declare(strict_types=1);

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\SchoolConfig\Livewire\AuditLogPage;
use App\Modules\SchoolConfig\Livewire\UsersPage;
use App\Modules\SchoolConfig\Settings\SchoolConfiguration;
use App\Modules\SchoolConfig\Users\StaffAccounts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 §11 (TEN-03, TEN-06, PLT-04): school A vs school B for the school configuration paths. Settings, staff
// invitations, roles and the audit log only ever touch the RESOLVED school.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Academic::school('p15-cfg-iso-a');
    $this->b = Academic::school('p15-cfg-iso-b');
    $this->adminA = Academic::admin($this->a);
    $this->adminB = Academic::admin($this->b);
});

test('isolation: settings saved in A never show in B', function () {
    Identities::in($this->a, function () {
        app(SchoolConfiguration::class)->saveBranding($this->adminA, 'Harbel Mission School', '#14606c', '#b45309');
        app(SchoolConfiguration::class)->saveTimezone($this->adminA, 'Africa/Accra');
    });

    Identities::in($this->b, function () {
        $config = app(SchoolConfiguration::class);
        expect($config->branding()['display_name'])->toBe('')->and($config->timezone())->toBe('Africa/Monrovia');
        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(AuditLogPage::class)->assertDontSee('Africa/Accra')->assertDontSee('Harbel Mission School');
    });
});

test('isolation: A\'s administrator cannot change B\'s settings or invite staff into B', function () {
    Identities::in($this->b, function () {
        expect(fn () => app(SchoolConfiguration::class)->saveTimezone($this->adminA, 'Africa/Accra'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(StaffAccounts::class)->invite($this->adminA, 'Kpana Flomo', 'kpana@example.test', '', ['teacher'], 'Wrong school'))
            ->toThrow(AuthorizationException::class)
            ->and(SchoolUser::query()->where('email', 'kpana@example.test')->exists())->toBeFalse();
    });
});

test('isolation: a staff member invited in A exists only in A and is not listed on B\'s users page', function () {
    Identities::in($this->a, fn () => app(StaffAccounts::class)->invite($this->adminA, 'Kpana Flomo', 'kpana@example.test', '', ['teacher'], 'New science teacher'));

    Identities::in($this->b, function () {
        expect(SchoolUser::query()->where('email', 'kpana@example.test')->exists())->toBeFalse();
        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(UsersPage::class)->assertDontSee('Kpana Flomo');
    });
    Identities::in($this->a, fn () => expect(SchoolUser::query()->where('email', 'kpana@example.test')->exists())->toBeTrue());
});
