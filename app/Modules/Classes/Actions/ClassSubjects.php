<?php

declare(strict_types=1);

namespace App\Modules\Classes\Actions;

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Models\ClassSubjectAssignment;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\Reason;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Staff\Api\TeachingStaff;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Subjects\Actions\Subjects;
use App\Modules\Subjects\Models\Subject;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Class-Subject Management (§10.3; CLS-01): class × subject × teacher × academic year with effective dates, the source
 * of the subject teacher's assignment scope (§10.3.1, §16.2; AUZ-03). class_subjects.assign ("only school admins
 * assign sponsors and teachers", Prompt 17 §10), with a reason, audited.
 *
 *  - The teacher holds a teaching role (TeachingStaff, ADR 0022 §3).
 *  - The subject is offered in the class (level applicability and the curriculum in effect, P15-F4).
 *  - One open teacher per class and subject (database constraint; the section row is locked while checking).
 *  - A change of teacher ends the current assignment the day before and starts a new one: history is kept and access
 *    follows the active assignment. Lessons in the timetable are moved separately (the timetable shows them).
 */
final class ClassSubjects
{
    public function __construct(
        private readonly Authority $authority,
        private readonly AuditLogger $audit,
        private readonly TeachingStaff $teaching,
        private readonly Subjects $subjects,
    ) {}

    public function assign(?Identity $actor, ClassSection $section, Subject $subject, StaffMember $staff, string|CarbonImmutable $from, string $reason): ClassSubjectAssignment
    {
        $this->authority->require($actor, Authority::CLASS_SUBJECTS);
        $reason = Reason::require($reason);
        $from = Reason::date($from, 'effective_from');
        OpenYear::requireWithin($section->academic_year_id, $from, 'effective_from');
        $this->requireTeacher($staff);
        if (! $this->subjects->offeredIn($section)->contains('id', $subject->id)) {
            throw RecordRefused::fields(['subject_id' => "{$subject->name} is not taught in {$section->name} (check the subject's levels and the curriculum for this year)."]);
        }

        return DB::connection('tenant')->transaction(function () use ($actor, $section, $subject, $staff, $from, $reason) {
            ClassSection::query()->whereKey($section->id)->lockForUpdate()->first();
            $current = ClassSubjectAssignment::query()->where('class_section_id', $section->id)->where('subject_id', $subject->id)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))->first();
            if ($current !== null) {
                throw new RecordRefused("{$subject->name} in {$section->name} already has a teacher. Use \"Change teacher\" instead.");
            }

            return $this->start($actor, $section, $subject, $staff, $from, $reason);
        });
    }

    public function changeTeacher(?Identity $actor, ClassSubjectAssignment $assignment, StaffMember $staff, string|CarbonImmutable $from, string $reason): ClassSubjectAssignment
    {
        $this->authority->require($actor, Authority::CLASS_SUBJECTS);
        $reason = Reason::require($reason);
        $from = Reason::date($from, 'effective_from');
        $section = $assignment->section;
        OpenYear::requireWithin($section->academic_year_id, $from, 'effective_from');
        $this->requireTeacher($staff);
        if ($staff->id === $assignment->staff_id) {
            throw RecordRefused::fields(['staff_id' => 'This person already teaches the subject in this class.']);
        }

        return DB::connection('tenant')->transaction(function () use ($actor, $assignment, $section, $staff, $from, $reason) {
            ClassSection::query()->whereKey($section->id)->lockForUpdate()->first();
            $locked = ClassSubjectAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($locked->effective_to !== null) {
                throw new RecordRefused('This assignment has already ended.');
            }
            if ($from->lte($locked->effective_from)) {
                throw RecordRefused::fields(['effective_from' => 'The new teacher must start after '.$locked->effective_from->toDateString().'.']);
            }
            $this->close($actor, $locked, $from->subDay(), $reason);

            return $this->start($actor, $section, $locked->subject, $staff, $from, $reason);
        });
    }

    public function end(?Identity $actor, ClassSubjectAssignment $assignment, string|CarbonImmutable $to, string $reason): void
    {
        $this->authority->require($actor, Authority::CLASS_SUBJECTS);
        $reason = Reason::require($reason);
        $to = Reason::date($to, 'effective_to');
        OpenYear::requireWithin($assignment->section->academic_year_id, $to, 'effective_to');
        DB::connection('tenant')->transaction(function () use ($actor, $assignment, $to, $reason) {
            $locked = ClassSubjectAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($locked->effective_to !== null) {
                throw new RecordRefused('This assignment has already ended.');
            }
            if ($to->lt($locked->effective_from)) {
                throw RecordRefused::fields(['effective_to' => 'An assignment cannot end before it starts.']);
            }
            $this->close($actor, $locked, $to, $reason);
        });
    }

    private function start(Identity $actor, ClassSection $section, Subject $subject, StaffMember $staff, CarbonImmutable $from, string $reason): ClassSubjectAssignment
    {
        $assignment = new ClassSubjectAssignment;
        $assignment->forceFill(['academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id, 'subject_id' => $subject->id,
            'staff_id' => $staff->id, 'effective_from' => $from->toDateString(), 'assigned_by' => $actor->identityId(), 'reason' => $reason])->save();
        $this->audit->record('classes.subject_teacher_assigned', $assignment, after: ['class' => $section->name, 'subject' => $subject->code,
            'staff' => $staff->employee_number, 'user' => $staff->user_id, 'year' => $section->academic_year_id, 'from' => $from->toDateString()],
            reason: $reason, domain: AuditDomain::School);
        // Setup step "Classes and subjects" (§30.3): done once a class has a subject with a teacher.
        app(SetupChecklist::class)->complete('classes_subjects', $actor);

        return $assignment;
    }

    private function close(Identity $actor, ClassSubjectAssignment $assignment, CarbonImmutable $to, string $reason): void
    {
        $assignment->forceFill(['effective_to' => $to->toDateString(), 'ended_by' => $actor->identityId(), 'end_reason' => $reason])->save();
        $this->audit->record('classes.subject_teacher_ended', $assignment, after: ['to' => $to->toDateString()], reason: $reason, domain: AuditDomain::School);
    }

    private function requireTeacher(StaffMember $staff): void
    {
        if (! $this->teaching->isTeaching($staff)) {
            throw RecordRefused::fields(['staff_id' => 'Choose an active teacher: the staff record must be linked to a sign-in account with a teaching role.']);
        }
    }
}
