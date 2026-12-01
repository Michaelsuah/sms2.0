<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Models\Assignment;
use App\Modules\Authorization\Models\AssistantSponsorGrant;
use App\Modules\Identity\Models\SchoolUser;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Creates and ends assignments and Assistant Sponsor grants (§10.3.1, AUZ-03). Prompt 17 adds the screens and the
 * class, subject and academic-year tables; the rules live here so every caller gets them.
 *
 * - Only an authorized school staff member acts: sponsors.assign for sponsor and assistant assignments and grants
 *   (§10.3.1 "made by an authorized school administrator"); academic.structure_manage for class-subject assignments.
 * - Only staff are assigned. A class has at most ONE active Class Sponsor per academic year (§10.3.1 "exactly one");
 *   a change ends the current sponsor first (mid-year change, effective date).
 * - An Assistant Sponsor starts with no grant; each report type × action is granted individually.
 * - Everything is audited in the school log with the user, class, year and reason; history is kept (§10.3.1).
 */
final class AssignmentService
{
    public function __construct(private readonly Permissions $permissions, private readonly AuditLogger $audit) {}

    public function assign(SchoolUser $actor, SchoolUser $user, AssignmentType $type, string $academicYearRef, string $classRef, ?string $subjectRef, CarbonImmutable $from, string $reason): Assignment
    {
        $this->authorize($actor, $type === AssignmentType::ClassSubject ? 'academic.structure_manage' : 'sponsors.assign');
        $this->requireReason($reason);

        if ($user->user_type !== 'staff') {
            throw new InvalidArgumentException('Only staff members can be assigned to a class.');
        }
        if (($type === AssignmentType::ClassSubject) !== ($subjectRef !== null)) {
            throw new InvalidArgumentException('A class-subject assignment names a subject; a sponsor assignment does not.');
        }

        return DB::connection('tenant')->transaction(function () use ($actor, $user, $type, $academicYearRef, $classRef, $subjectRef, $from, $reason) {
            if ($type === AssignmentType::ClassSponsor) {
                // Lock the class's sponsor rows so two administrators cannot both create the "only" sponsor.
                // Any sponsor assignment still running on or after the new start date overlaps (code review S1).
                $current = Assignment::query()->where('type', $type->value)->where('academic_year_ref', $academicYearRef)
                    ->where('class_ref', $classRef)
                    ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))
                    ->lockForUpdate()->exists();

                if ($current) {
                    throw new LogicException('This class already has an active Class Sponsor. End that assignment first.');
                }
            }

            $assignment = new Assignment;
            $assignment->forceFill([
                'user_id' => $user->id, 'type' => $type, 'academic_year_ref' => $academicYearRef, 'class_ref' => $classRef,
                'subject_ref' => $subjectRef, 'effective_from' => $from->toDateString(), 'assigned_by' => $actor->id, 'reason' => $reason,
            ])->save();

            $this->audit->record('authorization.assignment_started', $assignment, after: [
                'user' => $user->id, 'type' => $type->value, 'academic_year' => $academicYearRef, 'class' => $classRef,
                'subject' => $subjectRef, 'from' => $from->toDateString(),
            ], reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor));

            return $assignment;
        });
    }

    public function end(SchoolUser $actor, Assignment $assignment, CarbonImmutable $effectiveTo, string $reason): void
    {
        $this->authorize($actor, $assignment->type === AssignmentType::ClassSubject ? 'academic.structure_manage' : 'sponsors.assign');
        $this->requireReason($reason);

        if ($assignment->effective_to !== null) {
            throw new LogicException('This assignment has already ended.');
        }
        if ($effectiveTo->lt($assignment->effective_from)) {
            throw new InvalidArgumentException('An assignment cannot end before it starts.');
        }

        $assignment->forceFill(['effective_to' => $effectiveTo->toDateString()])->save();
        $this->audit->record('authorization.assignment_ended', $assignment, after: ['to' => $effectiveTo->toDateString()],
            reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor));
    }

    public function grantAssistant(SchoolUser $actor, Assignment $assignment, ReportType $type, string $action, string $reason): AssistantSponsorGrant
    {
        $this->authorize($actor, 'sponsors.assign');
        $this->requireReason($reason);
        $type->permission($action);

        if ($assignment->type !== AssignmentType::AssistantSponsor) {
            throw new LogicException('Report grants apply only to Assistant Sponsor assignments.');
        }

        $existing = $assignment->grants()->whereNull('revoked_at')->where('report_type', $type->value)->where('action', $action)->first();

        if ($existing !== null) {
            return $existing;
        }

        $grant = new AssistantSponsorGrant;
        $grant->forceFill(['assignment_id' => $assignment->id, 'report_type' => $type->value, 'action' => $action,
            'granted_by' => $actor->id, 'granted_at' => CarbonImmutable::now('UTC')])->save();
        $this->audit->record('authorization.assistant_grant_added', $assignment, after: ['report_type' => $type->value, 'action' => $action],
            reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor));

        return $grant;
    }

    public function revokeAssistant(SchoolUser $actor, Assignment $assignment, ReportType $type, string $action, string $reason): void
    {
        $this->authorize($actor, 'sponsors.assign');
        $this->requireReason($reason);

        $revoked = $assignment->grants()->whereNull('revoked_at')->where('report_type', $type->value)->where('action', $action)
            ->update(['revoked_at' => CarbonImmutable::now('UTC'), 'revoked_by' => $actor->id]);

        if ($revoked > 0) {
            $this->audit->record('authorization.assistant_grant_revoked', $assignment, before: ['report_type' => $type->value, 'action' => $action],
                reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor));
        }
    }

    private function authorize(SchoolUser $actor, string $permission): void
    {
        if ($actor->user_type !== 'staff' || ! $this->permissions->has($actor, $permission)) {
            throw new AuthorizationException('You are not permitted to manage class assignments.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('A reason is required.');
        }
    }
}
