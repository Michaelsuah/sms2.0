<?php

declare(strict_types=1);

use App\Modules\Authorization\Access\LastAdministrator;
use App\Modules\Authorization\Access\RoleManager;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\SchoolConfig\Users\StaffAccounts;
use App\Modules\Students\Livewire\StudentPage;
use App\Modules\Students\Models\Student;
use App\Support\Audit\TenantAuditEvent;
use App\Support\Files\FileStore;
use App\Support\Files\TenantFileObject;
use App\Support\Security\AtomicLimit;
use App\Support\Security\SecurityAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 17 security follow-ups (D17-4): P15-F10 (Q-147 (a): a school never loses its last administrator; suspending
// an administrator raises an alert), P15-F11 (staff invitations rate-limited per administrator), P16-F16 (rate limits
// counted and checked in one step) and P16-F18 (a student photo uploaded through the screen is stored without metadata).

uses(RefreshDatabase::class);

function p17fuAlerts(): object
{
    $alerts = new class implements SecurityAlerts
    {
        /** @var list<string> */
        public array $raised = [];

        public function raise(string $type, array $context = []): void
        {
            $this->raised[] = $type;
        }
    };
    app()->instance(SecurityAlerts::class, $alerts);

    return $alerts;
}

test('P15-F10: the last administrator cannot remove their own role or roles.manage from it, nor be left alone by a suspension', function () {
    $school = Academic::school('p17-fu-last');
    $only = Academic::admin($school);
    Identities::in($school, function () use ($only) {
        $role = Role::query()->where('key', 'school_administrator')->firstOrFail();
        $roles = app(RoleManager::class);

        expect(fn () => $roles->removeRole($only, $only, $role, 'Stepping down as administrator'))->toThrow(LastAdministrator::class)
            ->and(fn () => $roles->revokePermission($only, $role, 'roles.manage', 'Tidying the administrator role'))->toThrow(LastAdministrator::class)
            ->and(fn () => $roles->revokePermission($only, $role, 'users.manage', 'Tidying the administrator role'))->toThrow(LastAdministrator::class)
            ->and(SchoolUser::query()->findOrFail($only->id)->roles()->whereKey($role->id)->exists())->toBeTrue()
            ->and($role->permissions()->whereIn('key', ['roles.manage', 'users.manage'])->count())->toBe(2);
    });
});

test('P15-F10: with a second active administrator the change is allowed; an unactivated invitee does not count', function () {
    $school = Academic::school('p17-fu-second');
    $first = Academic::admin($school);
    $invited = Academic::admin($school, ['activation_required' => true]);
    Identities::in($school, function () use ($first, $invited, $school) {
        $role = Role::query()->where('key', 'school_administrator')->firstOrFail();
        expect(fn () => app(RoleManager::class)->removeRole($invited, $first, $role, 'Handing over administration'))->toThrow(LastAdministrator::class);

        $second = Academic::admin($school);
        app(RoleManager::class)->removeRole($second, $first, $role, 'Handing over administration');
        expect(SchoolUser::query()->findOrFail($first->id)->roles()->whereKey($role->id)->exists())->toBeFalse();
    });
});

test('P15-F10: suspending an administrator raises an alert; suspending the last one is refused', function () {
    $alerts = p17fuAlerts();
    $school = Academic::school('p17-fu-suspend');
    $a = Academic::admin($school);
    $b = Academic::admin($school);
    $teacher = Identities::schoolUser($school, [], ['teacher' => null]);
    // An account that may suspend accounts (identity.administer, level 100) but cannot manage roles or staff accounts.
    $deputy = Identities::schoolUser($school, [], ['deputy_records_officer' => 100]);
    Identities::in($school, function () use ($a, $b, $teacher, $deputy, $alerts) {
        $admin = app(IdentityAdministration::class);
        $admin->suspend($a, $teacher, 'Left the school in December');
        expect($alerts->raised)->toBe([]);

        $admin->suspend($a, $b, 'Account shared with a relative');
        expect($alerts->raised)->toBe(['identity.administrator_suspended'])
            ->and(SchoolUser::query()->findOrFail($b->id)->status)->toBe('suspended');

        expect(fn () => $admin->suspend($deputy, $a, 'Suspending the remaining administrator'))->toThrow(LastAdministrator::class)
            ->and(SchoolUser::query()->findOrFail($a->id)->status)->toBe('active')
            ->and($alerts->raised)->toHaveCount(1);
    });
});

test('P15-F11: an administrator can send only so many invitations an hour; the refusal is audited', function () {
    config()->set('alt.staff_invitations.per_administrator_per_hour', 2);
    $school = Academic::school('p17-fu-invite');
    $admin = Academic::admin($school);
    Identities::in($school, function () use ($admin) {
        $accounts = app(StaffAccounts::class);
        expect($accounts->invite($admin, 'Musu Kollie', 'musu.kollie@example.test', '', ['teacher'], 'New mathematics teacher'))->toBe([])
            ->and($accounts->invite($admin, 'Kpana Flomo', 'kpana.flomo@example.test', '', ['teacher'], 'New science teacher'))->toBe([])
            ->and($accounts->invite($admin, 'Garmai Sumo', 'garmai.sumo@example.test', '', ['teacher'], 'New English teacher'))->toHaveKey('form')
            ->and(SchoolUser::query()->where('email', 'garmai.sumo@example.test')->exists())->toBeFalse()
            ->and(TenantAuditEvent::query()->where('action', 'identity.invitation_rate_limited')->count())->toBe(1);
    });
});

test('P16-F16: the limit counts the attempt before checking it, so the count never runs past the limit unnoticed', function () {
    RateLimiter::clear('p17-fu-atomic');
    $results = [];
    for ($i = 0; $i < 5; $i++) {
        $results[] = AtomicLimit::exceeded('p17-fu-atomic', 3, 60);
    }

    expect($results)->toBe([false, false, false, true, true])
        ->and(RateLimiter::attempts('p17-fu-atomic'))->toBe(5);
});

test('P16-F18: a student photo uploaded through the student page is stored without its EXIF metadata', function () {
    $school = Learners::school('p17-fu-exif');
    $registrar = Learners::registrar($school);
    $student = Learners::register($school, $registrar);

    $image = imagecreatetruecolor(16, 16);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0".'FAKE-PHONE-MODEL-5678 GPS 6.30,-10.80';
    $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    Identities::in($school, function () use ($registrar, $student, $withExif) {
        Livewire::actingAs($registrar, 'school');
        Livewire::test(StudentPage::class, ['student' => $student->id])
            ->set('photo', UploadedFile::fake()->createWithContent('learner.jpg', $withExif))
            ->call('uploadPhoto')->assertHasNoErrors();

        $file = TenantFileObject::query()->findOrFail(Student::query()->findOrFail($student->id)->photo_file_id);
        $stored = app(FileStore::class)->contents($file);

        expect($stored)->not->toContain('Exif')->not->toContain('FAKE-PHONE-MODEL')->not->toContain('GPS 6.30')
            ->and(imagecreatefromstring($stored))->toBeInstanceOf(GdImage::class);
    });
});
