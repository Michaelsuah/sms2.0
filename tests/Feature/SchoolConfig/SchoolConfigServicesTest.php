<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\SchoolConfig\Livewire\AuditLogPage;
use App\Modules\SchoolConfig\Settings\SchoolConfiguration;
use App\Modules\SchoolConfig\Users\StaffAccounts;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\TenantAuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;

// Prompt 15 task 1 (PLT-04; §8.3, §16.2, §18.2, §22): school configuration base set, enforced on the server and audited.

uses(RefreshDatabase::class);

function p15Png(int $w = 64, int $h = 64): string
{
    $img = imagecreatetruecolor($w, $h);
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

test('branding keeps white text readable and every change is audited with before and after', function () {
    $school = Academic::school('p15-brand');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $config = app(SchoolConfiguration::class);
        expect($config->saveBranding($admin, 'Bright Star Academy', '#ffee88', '#b45309'))->toHaveKey('primary_colour')
            ->and($config->saveBranding($admin, 'Bright Star Academy', 'teal', '#b45309'))->toHaveKey('primary_colour')
            ->and(TenantAuditEvent::query()->where('action', 'school.branding_changed')->count())->toBe(0);

        expect($config->saveBranding($admin, 'Bright  Star   Academy', '#14606C', '#B45309'))->toBe([]);
        expect($config->branding())->toMatchArray(['display_name' => 'Bright Star Academy', 'primary_colour' => '#14606c']);
        $event = TenantAuditEvent::query()->where('action', 'school.branding_changed')->firstOrFail();
        expect($event->before['display_name'])->toBe('')->and($event->after['display_name'])->toBe('Bright Star Academy');
    });
});

test('the logo must be a real small picture of the declared type and is kept in file storage, not MySQL', function () {
    $school = Academic::school('p15-logo');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $config = app(SchoolConfiguration::class);
        expect($config->saveLogo($admin, '<?php echo 1;', 'png'))->toHaveKey('logo')
            ->and($config->saveLogo($admin, p15Png(), 'jpg'))->toHaveKey('logo')
            ->and($config->saveLogo($admin, p15Png(2400, 20), 'png'))->toHaveKey('logo')
            ->and($config->saveLogo($admin, str_repeat('x', 600 * 1024), 'png'))->toHaveKey('logo');

        expect($config->saveLogo($admin, p15Png(), 'png'))->toBe([]);
        expect($config->branding()['logo_file_id'])->toBeString();
        expect(TenantAuditEvent::query()->where('action', 'school.logo_changed')->count())->toBe(1);
    });
});

test('timezone, terminology and operating currency accept only listed values and are audited', function () {
    $school = Academic::school('p15-terms');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $config = app(SchoolConfiguration::class);
        expect($config->timezone())->toBe('Africa/Monrovia')
            ->and($config->saveTimezone($admin, 'Mars/Olympus'))->toHaveKey('timezone')
            ->and($config->saveTimezone($admin, 'Africa/Accra'))->toBe([])
            ->and($config->timezone())->toBe('Africa/Accra');

        expect($config->saveTerminology($admin, ['student' => 'Pupil', 'guardian' => '', 'class' => 'Form', 'class_sponsor' => 'Form master']))->toHaveKey('terms.guardian')
            ->and($config->saveTerminology($admin, ['student' => '<b>x</b>', 'guardian' => 'Parent', 'class' => 'Form', 'class_sponsor' => 'Form master']))->toHaveKey('terms.student')
            ->and($config->saveTerminology($admin, ['student' => 'Pupil', 'guardian' => 'Parent', 'class' => 'Form', 'class_sponsor' => 'Form master']))->toBe([])
            ->and($config->terminology()['student'])->toBe('Pupil');

        expect($config->saveCurrency($admin, 'EUR'))->toHaveKey('currency')
            ->and($config->saveCurrency($admin, 'USD'))->toBe([])
            ->and($config->operatingCurrency())->toBe('USD');

        expect(TenantAuditEvent::query()->whereIn('action', ['school.timezone_changed', 'school.terminology_changed', 'school.currency_changed'])->count())->toBe(3);
    });
});

test('only a holder of config.manage can change settings; a teacher is refused on the server', function () {
    $school = Academic::school('p15-cfg-deny');
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    Identities::in($school, function () use ($teacher) {
        expect(fn () => app(SchoolConfiguration::class)->saveTimezone($teacher, 'Africa/Accra'))->toThrow(AuthorizationException::class);
        expect(fn () => app(StaffAccounts::class)->invite($teacher, 'Musu Kollie', 'musu@example.test', '', ['teacher'], 'New teacher'))
            ->toThrow(AuthorizationException::class);
    });
});

test('inviting a staff member creates an account that must be activated, with its roles and an audit trail', function () {
    $school = Academic::school('p15-invite');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $staff = app(StaffAccounts::class);
        expect($staff->invite($admin, '', 'bad', 'abc', [], 'x'))->toHaveKeys(['name', 'email', 'phone', 'roles', 'reason']);
        expect($staff->invite($admin, 'Musu  Kollie', 'Musu@Example.test', '+231 77 000 0000', ['teacher'], 'New mathematics teacher'))->toBe([]);

        $user = SchoolUser::query()->where('email', 'musu@example.test')->firstOrFail();
        expect($user->name)->toBe('Musu Kollie')->and((bool) $user->activation_required)->toBeTrue()
            ->and($user->roles()->pluck('key')->all())->toBe(['teacher'])
            ->and(TenantAuditEvent::query()->where('action', 'identity.account.created')->count())->toBe(1);

        expect($staff->invite($admin, 'Another', 'musu@example.test', '', ['teacher'], 'Duplicate email'))->toHaveKey('email');
    });
});

test('a custom role starts with no permissions and nobody adds a segregated permission to a role they hold', function () {
    $school = Academic::school('p15-roles');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $roles = app(RoleManager::class);
        $role = $roles->createRole($admin, AuditDomain::School, 'custom_exam_officer', 'Exam officer', 'Exams desk needs its own role');
        expect($role->permissions()->count())->toBe(0);

        $held = Role::query()->where('key', 'school_administrator')->firstOrFail();
        expect(fn () => $roles->grantPermission($admin, $held, 'academic.structure_correction_approve', 'Give myself approval'))
            ->toThrow(AuthorizationException::class, 'must be granted to your role by someone else');
    });
});

test('the audit log page filters by area and shows plain values, never raw JSON', function () {
    $school = Academic::school('p15-audit');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        app(SchoolConfiguration::class)->saveTimezone($admin, 'Africa/Accra');
        Livewire::actingAs($admin, 'school');
        Livewire::test(AuditLogPage::class)->set('area', 'school.')->assertSee('Africa/Accra')->assertDontSee('{"name"');
    });
});
