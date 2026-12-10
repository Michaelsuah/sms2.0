<?php

declare(strict_types=1);

namespace Tests\Fixtures\SchoolRecords;

use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\Authorization\Scope\ReportType;
use App\Modules\Authorization\Scope\ScopeTarget;
use App\Modules\Classes\Actions\ClassSubjects;
use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\AssistantSponsorGrant;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\EmploymentType;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffStatus;
use App\Modules\Subjects\Models\Subject;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\FeatureManagement\Features;

/**
 * Class-subject and sponsor assignments for tests that exercise the scope evaluator (Prompt 17 replaced the Prompt 07
 * opaque-reference assignments with real records; ADR 0022). Readable codes ('AY-2026', 'G10A', 'MATH') name a year,
 * class section and subject of the CURRENT school; each is created on first use and its ULID is what the evaluator
 * matches. Must be called inside the school (Identities::in).
 *
 * Assignments go through the real actions (Sponsors, ClassSubjects) with their rules, audit and features. One
 * exception: a class-subject assignment for an account that cannot teach (no grades.enter) is refused by the action,
 * so it is written directly as a fixed-term cover until the end of the year; tests use it to show that an assignment
 * without the permission grants nothing (§10.3.1).
 */
final class Assignments
{
    public const FEATURES = ['classes', 'subjects', 'class_subjects', 'class_sponsors', 'hr.staff_records'];

    public static function classSubject(SchoolUser $admin, SchoolUser $user, string $year, string $class, string $subject, CarbonImmutable $from, string $reason): ClassSubjectAssignment
    {
        self::features();
        $section = self::section($year, $class);
        $subjectRow = self::subject($subject, $section);
        $staff = self::staff($user);

        if (! app(TeachingStaff::class)->isTeaching($staff)) {
            $row = new ClassSubjectAssignment;
            $row->forceFill(['academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id, 'subject_id' => $subjectRow->id,
                'staff_id' => $staff->id, 'effective_from' => $from->toDateString(), 'effective_to' => AcademicYear::query()->findOrFail($section->academic_year_id)->ends_on->toDateString(),
                'assigned_by' => $admin->identityId(), 'reason' => $reason])->save();

            return $row;
        }

        return app(ClassSubjects::class)->assign($admin, $section, $subjectRow, $staff, $from, $reason);
    }

    public static function endClassSubject(SchoolUser $admin, ClassSubjectAssignment $assignment, CarbonImmutable $to, string $reason): void
    {
        app(ClassSubjects::class)->end($admin, $assignment, $to, $reason);
    }

    public static function sponsor(SchoolUser $admin, SchoolUser $user, string $year, string $class, CarbonImmutable $from, string $reason, SponsorType $type = SponsorType::Primary): ClassSponsorAssignment
    {
        self::features();

        return app(Sponsors::class)->assign($admin, self::section($year, $class), self::staff($user), $type, $from, $reason);
    }

    public static function assistant(SchoolUser $admin, SchoolUser $user, string $year, string $class, CarbonImmutable $from, string $reason): ClassSponsorAssignment
    {
        return self::sponsor($admin, $user, $year, $class, $from, $reason, SponsorType::Assistant);
    }

    public static function endSponsor(SchoolUser $admin, ClassSponsorAssignment $assignment, CarbonImmutable $to, string $reason): void
    {
        app(Sponsors::class)->end($admin, $assignment, $to, $reason);
    }

    public static function grant(SchoolUser $admin, ClassSponsorAssignment $assignment, ReportType $report, string $action, string $reason): AssistantSponsorGrant
    {
        return app(Sponsors::class)->grant($admin, $assignment, $report, $action, $reason);
    }

    /** ScopeTarget::classSubject() for the year, class and subject named by these codes. */
    public static function classSubjectTarget(string $year, string $class, string $subject): ScopeTarget
    {
        $section = self::section($year, $class);

        return ScopeTarget::classSubject($section->academic_year_id, $section->id, self::subject($subject, $section)->id);
    }

    /** ScopeTarget::gradeSheet() for the year, class and (optional) subject named by these codes. */
    public static function gradeSheetTarget(string $year, string $class, ReportType $type, string $action, ?string $subject = null): ScopeTarget
    {
        $section = self::section($year, $class);

        return ScopeTarget::gradeSheet($section->academic_year_id, $section->id, $type, $action, $subject === null ? null : self::subject($subject, $section)->id);
    }

    /** The staff record of a school account, created (and linked) on first use. */
    public static function staff(SchoolUser $user): StaffMember
    {
        $existing = StaffMember::query()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }
        $staff = new StaffMember;
        $staff->forceFill(['employee_number' => 'FX-'.Str::upper(Str::random(8)), 'first_name' => 'Fixture', 'last_name' => 'Teacher '.Str::upper(Str::random(4)),
            'employment_type' => EmploymentType::FullTime, 'start_date' => CarbonImmutable::today()->subYear()->toDateString(),
            'status' => StaffStatus::Active, 'user_id' => $user->id])->save();

        return $staff;
    }

    /** An Active year with this label that runs from about four months ago to about eight months ahead. */
    public static function year(string $label): AcademicYear
    {
        $year = AcademicYear::query()->where('label', $label)->first();
        if ($year !== null) {
            return $year;
        }
        $year = new AcademicYear;
        $year->forceFill(['label' => $label, 'starts_on' => CarbonImmutable::today()->subMonths(4)->toDateString(),
            'ends_on' => CarbonImmutable::today()->addMonths(8)->toDateString(), 'status' => AcademicYearStatus::Active,
            'activated_at' => CarbonImmutable::now('UTC')])->save();

        return $year;
    }

    public static function section(string $year, string $class): ClassSection
    {
        $yearRow = self::year($year);
        $existing = ClassSection::query()->where('academic_year_id', $yearRow->id)->where('name', $class)->first();
        if ($existing !== null) {
            return $existing;
        }
        $academicLevel = AcademicLevel::query()->where('name', 'Fixture level')->first()
            ?? self::make(new AcademicLevel, ['catalog_key' => 'senior_high', 'name' => 'Fixture level', 'grading_model' => 'numeric']);
        $level = ClassLevel::query()->where('name', 'Level '.$class)->first()
            ?? self::make(new ClassLevel, ['academic_level_id' => $academicLevel->id, 'name' => 'Level '.$class]);
        $section = new ClassSection;
        $section->forceFill(['academic_year_id' => $yearRow->id, 'class_level_id' => $level->id, 'name' => $class])->save();

        return $section;
    }

    /** A subject with this code, taught at the level of $section. */
    public static function subject(string $code, ClassSection $section): Subject
    {
        $subject = Subject::query()->where('code', $code)->first()
            ?? self::make(new Subject, ['code' => $code, 'name' => 'Subject '.$code]);
        $academicLevelId = ClassLevel::query()->whereKey($section->class_level_id)->value('academic_level_id');
        DB::connection('tenant')->table('subject_academic_levels')->insertOrIgnore(['subject_id' => $subject->id, 'academic_level_id' => $academicLevelId]);

        return $subject;
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $attributes
     * @return T
     */
    private static function make($model, array $attributes)
    {
        $model->forceFill($attributes)->save();

        return $model;
    }

    public static function features(): void
    {
        $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->requireTenantId());
        Features::enable($tenant, ...self::FEATURES);
    }
}
