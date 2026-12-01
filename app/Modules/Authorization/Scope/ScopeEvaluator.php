<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Models\Assignment;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Assignment scope (§10.3.1, §16.2, §18.2, AUZ-03): does an ACTIVE assignment, link or ownership cover the record?
 * This answers only the scope half. Policies ask BOTH Permissions::has() and covers() (ModulePolicy::allows):
 * "a role permission alone never grants access to another teacher's subject or to class-wide reporting, and an
 * assignment alone never grants access without the permission" (§10.3.1).
 *
 * - class_subject: an active class-subject assignment for that year, class and subject.
 * - grade_sheet:   school-wide scope (academic.school_wide_scope, the Principal/academic administrator row) or an
 *                  active Class Sponsor assignment for the class and year, or an active Assistant Sponsor assignment
 *                  WITH an active individual grant for that report type and action, or — Master sheet of one subject,
 *                  view/print/download only — an active class-subject assignment for that subject.
 * - linked_student: a parent formally linked to the student (GuardianLinks; fails closed until Prompt 16).
 * - own_record:    the record belongs to the user.
 * Anything else, any non-school identity, or a suspended account → false.
 */
final class ScopeEvaluator
{
    public function __construct(private readonly Permissions $permissions, private readonly GuardianLinks $links) {}

    public function covers(Identity $user, ScopeTarget $target, ?CarbonImmutable $on = null): bool
    {
        if (! $user instanceof SchoolUser || $user->isSuspended()) {
            return false;
        }

        $on ??= CarbonImmutable::now('UTC');

        return match ($target->kind) {
            'class_subject' => $user->user_type === 'staff' && $this->active($user, AssignmentType::ClassSubject, $target, $on)
                ->where('subject_ref', $target->subjectRef)->exists(),
            'grade_sheet' => $user->user_type === 'staff' && $this->coversGradeSheet($user, $target, $on),
            'linked_student' => $user->user_type === 'parent' && $target->studentRef !== null && $this->links->isLinked($user, $target->studentRef),
            'own_record' => $target->ownerUserId !== null && hash_equals($user->id, $target->ownerUserId),
            default => false,
        };
    }

    private function coversGradeSheet(SchoolUser $user, ScopeTarget $target, CarbonImmutable $on): bool
    {
        if ($this->permissions->has($user, 'academic.school_wide_scope')) {
            return true;
        }

        if ($this->active($user, AssignmentType::ClassSponsor, $target, $on)->exists()) {
            return true;
        }

        $granted = $this->active($user, AssignmentType::AssistantSponsor, $target, $on)
            ->whereHas('grants', fn ($q) => $q->whereNull('revoked_at')
                ->where('report_type', $target->reportType?->value)->where('action', $target->action))
            ->exists();

        if ($granted) {
            return true;
        }

        return $target->reportType === ReportType::Master && $target->subjectRef !== null && $target->action !== 'compile'
            && $this->active($user, AssignmentType::ClassSubject, $target, $on)->where('subject_ref', $target->subjectRef)->exists();
    }

    /** @return Builder<Assignment> */
    private function active(SchoolUser $user, AssignmentType $type, ScopeTarget $target, CarbonImmutable $on)
    {
        return Assignment::query()->where('user_id', $user->id)->where('type', $type->value)
            ->where('academic_year_ref', (string) $target->academicYearRef)->where('class_ref', (string) $target->classRef)
            ->activeOn($on);
    }
}
