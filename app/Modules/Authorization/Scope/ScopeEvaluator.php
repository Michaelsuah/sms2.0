<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Assignment scope (§10.3.1, §16.2, §18.2, AUZ-03): does an ACTIVE assignment, link or ownership cover the record?
 * This answers only the scope half. Policies ask BOTH Permissions::has() and covers() (ModulePolicy::allows):
 * "a role permission alone never grants access to another teacher's subject or to class-wide reporting, and an
 * assignment alone never grants access without the permission" (§10.3.1).
 *
 * - class_subject: an active class-subject assignment for that year, class and subject. Sponsorship never covers it:
 *                  "Sponsorship, primary or assistant, gives no grade-entry or grade-edit rights for subjects the
 *                  sponsor does not teach".
 * - grade_sheet:   school-wide scope (academic.school_wide_scope, the Principal/academic administrator row) or an
 *                  active Class Sponsor assignment for the class and year, or an active Assistant Sponsor assignment
 *                  WITH an active individual grant for that report type and action, or — Master sheet of one subject,
 *                  view/print/download only — an active class-subject assignment for that subject.
 * - linked_student: a parent formally linked to the student (GuardianLinks).
 * - own_record:    the record belongs to the user.
 * Anything else, any non-school identity, or a suspended account → false.
 *
 * Since Prompt 17 the assignments come from SchoolAssignments (the class, subject and sponsor tables, by id of the
 * resolved school, so an id of another school matches nothing). They are loaded once per user and day and memoised for
 * the request or job (P07-F7: list pages ask once per row). The evaluator is bound scoped, never shared across requests.
 */
final class ScopeEvaluator
{
    /** @var array<string, list<ActiveAssignment>> */
    private array $memo = [];

    public function __construct(
        private readonly Permissions $permissions,
        private readonly GuardianLinks $links,
        private readonly SchoolAssignments $assignments,
        private readonly TenantContext $context,
    ) {}

    public function covers(Identity $user, ScopeTarget $target, ?CarbonImmutable $on = null): bool
    {
        if (! $user instanceof SchoolUser || $user->isSuspended()) {
            return false;
        }

        $on ??= CarbonImmutable::now('UTC');

        return match ($target->kind) {
            'class_subject' => $user->user_type === 'staff' && $this->matching($user, $target, $on, AssignmentType::ClassSubject)
                ->contains(fn (ActiveAssignment $a) => $a->subjectRef === $target->subjectRef),
            'grade_sheet' => $user->user_type === 'staff' && $this->coversGradeSheet($user, $target, $on),
            'linked_student' => $user->user_type === 'parent' && $target->studentRef !== null && $this->links->isLinked($user, $target->studentRef),
            'own_record' => $target->ownerUserId !== null && hash_equals($user->id, $target->ownerUserId),
            default => false,
        };
    }

    /**
     * Every assignment of the user active on the day (memoised). Used by list pages and dashboards to narrow a query to
     * the user's classes in one step instead of one covers() per row.
     *
     * @return list<ActiveAssignment>
     */
    public function activeAssignments(SchoolUser $user, ?CarbonImmutable $on = null): array
    {
        if ($user->isSuspended() || $user->user_type !== 'staff') {
            return [];
        }
        // A school account is answered only inside its own resolved school (TEN-03), and the memo is kept per school:
        // a job or console process that resolves several schools in turn never reuses another school's answer.
        $tenantId = $this->context->tenantId();
        if ($tenantId === null || $user->schoolTenantId() !== $tenantId) {
            return [];
        }
        $on ??= CarbonImmutable::now('UTC');

        return $this->memo[$tenantId.'|'.$user->id.'|'.$on->toDateString()] ??= $this->assignments->activeFor($user, $on);
    }

    /** Forget the memo (after an assignment change in the same request). */
    public function forget(): void
    {
        $this->memo = [];
    }

    /** Called by the assignment models when they are saved: the memo of the current request never goes stale. */
    public static function forgetResolved(): void
    {
        if (app()->resolved(self::class)) {
            app(self::class)->forget();
        }
    }

    private function coversGradeSheet(SchoolUser $user, ScopeTarget $target, CarbonImmutable $on): bool
    {
        if ($this->permissions->has($user, 'academic.school_wide_scope')) {
            return true;
        }

        if ($this->matching($user, $target, $on, AssignmentType::ClassSponsor)->isNotEmpty()) {
            return true;
        }

        if ($target->reportType !== null && $target->action !== null && $this->matching($user, $target, $on, AssignmentType::AssistantSponsor)
            ->contains(fn (ActiveAssignment $a) => $a->holds($target->reportType, $target->action))) {
            return true;
        }

        return $target->reportType === ReportType::Master && $target->subjectRef !== null && $target->action !== 'compile'
            && $this->matching($user, $target, $on, AssignmentType::ClassSubject)->contains(fn (ActiveAssignment $a) => $a->subjectRef === $target->subjectRef);
    }

    /** @return Collection<int, ActiveAssignment> */
    private function matching(SchoolUser $user, ScopeTarget $target, CarbonImmutable $on, AssignmentType $type): Collection
    {
        return collect($this->activeAssignments($user, $on))->filter(fn (ActiveAssignment $a) => $a->type === $type
            && $a->academicYearRef === (string) $target->academicYearRef && $a->classRef === (string) $target->classRef)->values();
    }
}
