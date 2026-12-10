<?php

declare(strict_types=1);

namespace Tests\Fixtures\SchoolRecords;

use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\Classes\Actions\ClassRecords;
use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Actions\Subjects;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

/**
 * Prompt 17 school records built through the real actions, as a School Administrator would (§10.3, §10.10). Fake,
 * Liberian-plausible names. Everything except school(), admin() and teacher() must run inside the school
 * (Identities::in).
 */
final class Records
{
    /** A provisioned school with the Prompt 15 features and the Prompt 17 base set usable. */
    public static function school(string $label): Tenant
    {
        $tenant = Academic::school($label);
        Features::enable($tenant, ...[...Assignments::FEATURES, 'students', 'students.enrollment', 'timetable']);

        return $tenant;
    }

    public static function admin(Tenant $tenant): SchoolUser
    {
        return Academic::admin($tenant);
    }

    /** A Teacher account with a linked staff record (a teaching staff member, ADR 0022 §3). */
    public static function teacher(Tenant $tenant, SchoolUser $admin, string $first = 'Comfort', string $last = 'Kollie'): array
    {
        $user = Identities::schoolUser($tenant, [], ['teacher' => null]);
        $staff = Identities::in($tenant, function () use ($admin, $user, $first, $last) {
            $staff = self::staff($admin, $first, $last);
            app(StaffRecords::class)->linkAccount($admin, $staff, $user->id, 'Teacher account for the timetable');

            return $staff->refresh();
        });

        return [$user, $staff];
    }

    public static function staff(SchoolUser $admin, string $first = 'Musu', string $last = 'Flomo'): StaffMember
    {
        return app(StaffRecords::class)->create($admin, ['first_name' => $first, 'last_name' => $last, 'sex' => 'female',
            'employment_type' => 'full_time', 'start_date' => '2026-08-15', 'phone' => '0777123456', 'position_title' => 'Teacher']);
    }

    /** The 2026/2027 year (1 Sep 2026 – 31 Jul 2027), created once. */
    public static function year(SchoolUser $admin): AcademicYear
    {
        return AcademicYear::query()->where('label', '2026/2027')->first() ?? Academic::year($admin);
    }

    /** A class section of the 2026/2027 year, its class level and academic level created when missing. */
    public static function section(SchoolUser $admin, string $name = 'Grade 10A', string $levelName = 'Grade 10', ?int $capacity = null): ClassSection
    {
        $year = self::year($admin);
        $level = ClassLevel::query()->where('name', $levelName)->first()
            ?? app(ClassRecords::class)->addLevel($admin, self::academicLevel($admin)->id, $levelName, $levelName === 'Grade 12');

        return app(ClassRecords::class)->addSection($admin, $year->id, $level, $name, $capacity);
    }

    /** A subject taught at the level of the sections (the one academic level of these fixtures). */
    public static function subject(SchoolUser $admin, string $code = 'MATH', string $name = 'Mathematics'): Subject
    {
        return Subject::query()->where('code', $code)->first()
            ?? app(Subjects::class)->add($admin, $code, $name, [self::academicLevel($admin)->id]);
    }

    public static function academicLevel(SchoolUser $admin): AcademicLevel
    {
        return AcademicLevel::query()->orderBy('position')->first() ?? Academic::level($admin, 'sss', 'Senior High');
    }
}
