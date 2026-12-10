<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Server-side authority for every student, guardian, form-field and admissions action (§16, §8.7.3; STU-01–STU-04,
 * LID-02–LID-04): a school STAFF account of the school resolved for this request (TEN-03), not suspended, holding the
 * permission, with the module's feature state permitting the action. Checked inside every action, never only by
 * hiding a control (ADR 0021 §12).
 */
final class StudentAuthority
{
    public const FEATURE = 'students';

    public const GUARDIANS_FEATURE = 'guardians';

    public const ADMISSIONS_FEATURE = 'admissions';

    public const CONFIG_FEATURE = 'school_configuration';

    public const IDENTITY_FEATURE = 'platform.learner_identity';

    public const VIEW = 'students.view';

    public const REGISTER = 'students.register';

    public const EDIT = 'students.edit';

    public const ADMISSIONS = 'admissions.manage';

    public const CONFIGURE = 'config.manage';

    /**
     * Viewing ALL student records is school-wide only for these (reviews C16-3, F16-7, S16-8; AfroLandTech decision D16-2). STU-01 says
     * teachers view ASSIGNED students and guardian contacts are restricted; class assignments arrive with enrolment
     * (Prompt 17). Since Prompt 17 a holder of students.view alone (a Teacher) sees only the learners enrolled in the
     * classes of their active assignments, without guardian contacts (D17-1); with no assignment, none at all.
     */
    public const SCHOOL_WIDE = ['academic.school_wide_scope', self::REGISTER, self::EDIT, self::ADMISSIONS];

    /** The feature each permission is exercised under. */
    private const FEATURES = [
        self::VIEW => self::FEATURE, self::REGISTER => self::FEATURE, self::EDIT => self::FEATURE,
        self::ADMISSIONS => self::ADMISSIONS_FEATURE, self::CONFIGURE => self::CONFIG_FEATURE,
    ];

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        $feature = self::FEATURES[$permission] ?? null;

        return $feature !== null && $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School
            && $user->authGuard()->userType() === 'staff' && ! $user->isSuspended()
            && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->permissions->has($user, $permission) && $this->features->allows($feature, $action->value)
            && ($permission !== self::VIEW || $this->schoolWide($user) || $this->assigned($user));
    }

    /**
     * Whether the user sees every student of the school (school-wide scope, D16-2). Anyone else who may view students
     * sees only the learners enrolled in a class they hold an active assignment for (D17-1, P16-F21).
     */
    public function seesAll(?Identity $user): bool
    {
        return $user instanceof SchoolUser && $this->schoolWide($user);
    }

    /**
     * Narrows a student query to what the user may see (D17-1): unchanged for school-wide scope; otherwise only learners
     * with an enrolment active today in a class section of one of the user's active class-subject, Class Sponsor or Assistant
     * Sponsor assignments (§16.2). One query, not one check per row (P07-F7).
     *
     * @param  Builder<Student>  $query
     */
    public function restrict(Builder $query, SchoolUser $user): void
    {
        if ($this->schoolWide($user)) {
            return;
        }
        $sections = $this->assignedSections($user);
        // Enrolments active today (a move dated in the future changes nothing yet, C17-10), and never a learner who has
        // left the school: a withdrawn or transferred learner is not a teacher's learner any more (C17-2).
        $today = CarbonImmutable::now('UTC')->toDateString();
        $left = array_map(fn (StudentStatus $s) => $s->value, array_values(array_filter(StudentStatus::cases(), fn (StudentStatus $s) => $s->hasLeft())));
        $query->whereNotIn('students.status', $left)
            ->whereExists(fn ($q) => $q->from('enrollments')->whereColumn('enrollments.student_id', 'students.id')
                ->where('enrollments.effective_from', '<=', $today)
                ->where(fn ($w) => $w->whereNull('enrollments.effective_to')->orWhere('enrollments.effective_to', '>=', $today))
                ->whereIn('enrollments.class_section_id', $sections === [] ? ['-'] : $sections));
    }

    public function canSee(?Identity $user, Student $student): bool
    {
        if (! $user instanceof SchoolUser || ! $this->allows($user, self::VIEW)) {
            return false;
        }
        $query = Student::query()->whereKey($student->id);
        $this->restrict($query, $user);

        return $query->exists();
    }

    /** A teacher (no school-wide scope) holding at least one active assignment. */
    private function assigned(SchoolUser $user): bool
    {
        return $this->assignedSections($user) !== [];
    }

    /** @return list<string> class section ids of the user's active assignments today */
    private function assignedSections(SchoolUser $user): array
    {
        return array_values(array_unique(array_map(fn ($a) => $a->classRef, app(ScopeEvaluator::class)->activeAssignments($user))));
    }

    private function schoolWide(SchoolUser $user): bool
    {
        foreach (self::SCHOOL_WIDE as $permission) {
            if ($this->permissions->has($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /** @phpstan-assert SchoolUser $user */
    public function require(?Identity $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** @phpstan-assert SchoolUser $user */
    public function requireView(?Identity $user, string $permission = self::VIEW): void
    {
        if (! $this->allows($user, $permission)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** Registration also needs the central Learner Identity Service to be released (§29.A.1). */
    public function requireRegistration(?Identity $user): void
    {
        $this->require($user, self::REGISTER);
        if (! $this->features->allows(self::IDENTITY_FEATURE, FeatureAction::Write->value)) {
            throw new AuthorizationException('The Learner Identity Service is not available. Try again later.');
        }
    }

    /** Guardian changes: the student permission under the Parents/Guardians feature too. */
    public function requireGuardians(?Identity $user): void
    {
        $this->require($user, self::EDIT);
        if (! $this->features->allows(self::GUARDIANS_FEATURE, FeatureAction::Write->value)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
