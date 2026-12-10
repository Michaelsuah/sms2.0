<?php

declare(strict_types=1);

namespace App\Modules\Enrollment\Actions;

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\Reason;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Enrollment\Models\Enrollment;
use App\Modules\Enrollment\Models\EnrollmentStatus;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentLifecycle;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Enrollment Management (§10.2, §10.2.3 "Enrolled (per academic year): class and subjects assigned; over-age learners are
 * never blocked because of age"; STU-05; P16-F1). enrollment.manage, audited.
 *
 *  - NO age is read or checked anywhere in enrolment.
 *  - One open enrolment per student and academic year (database constraint); a class change mid-year ends the current
 *    row (Moved) and starts a new one.
 *  - Re-entry (a learner who is Re-enrolled) needs a placement reason (§10.2.3 "Re-entry"); any placement may have one.
 *  - A full section still accepts the learner when a reason is given (D17-2); the reason is stored and audited.
 *  - A learner who has left (withdrawn, transferred out, graduated, alumni) is re-enrolled on the student page first.
 *  - The student's status becomes Enrolled in the same transaction (one lifecycle table, ADR 0021 §9).
 */
final class Enrollments
{
    public function __construct(
        private readonly Authority $authority,
        private readonly AuditLogger $audit,
        private readonly StudentLifecycle $lifecycle,
    ) {}

    public function enroll(?Identity $actor, Student $student, ClassSection $section, string|CarbonImmutable $from, ?string $placementReason = null, ?string $overCapacityReason = null): Enrollment
    {
        $this->authority->require($actor, Authority::ENROLLMENT);
        $this->requireSchoolWide($actor);
        $from = Reason::date($from, 'effective_from');
        OpenYear::requireWithin($section->academic_year_id, $from, 'effective_from');
        $placement = Reason::optional($placementReason);
        if ($student->status->hasLeft()) {
            throw new RecordRefused('This learner has left the school ('.$student->status->label().'). Re-enrol them on their student page first.');
        }
        if ($student->status === StudentStatus::ReEnrolled && ($placement === null || mb_strlen($placement) < 5)) {
            throw RecordRefused::fields(['placement_reason' => 'This learner is returning. Say why they are placed in this class (at least 5 characters).']);
        }

        return $this->guarded(fn () => DB::connection('tenant')->transaction(function () use ($actor, $student, $section, $from, $placement, $overCapacityReason) {
            ClassSection::query()->whereKey($section->id)->lockForUpdate()->first();
            $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            // Checked again on the locked row: a withdrawal may have committed since the first check (C17-6).
            if ($locked->status->hasLeft()) {
                throw new RecordRefused('This learner has left the school ('.$locked->status->label().'). Re-enrol them on their student page first.');
            }
            if ($locked->status === StudentStatus::ReEnrolled && ($placement === null || mb_strlen($placement) < 5)) {
                throw RecordRefused::fields(['placement_reason' => 'This learner is returning. Say why they are placed in this class (at least 5 characters).']);
            }
            // No two enrolments of one learner may run on the same day in a year: an enrolment that ends on or after
            // the new start date still counts (C17-4), not only an open one.
            if (Enrollment::query()->where('student_id', $locked->id)->where('academic_year_id', $section->academic_year_id)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))->exists()) {
                throw new RecordRefused('This learner is already enrolled in a class this year on that date. Use "Move to another class", or start after the current enrolment ends.');
            }
            $over = $this->overCapacity($section, $overCapacityReason);
            $enrollment = $this->start($actor, $locked, $section, $from, $placement, $over);

            if (in_array($locked->status, [StudentStatus::Registered, StudentStatus::TransferredIn, StudentStatus::ReEnrolled], true)) {
                $fromStatus = $locked->status;
                $this->lifecycle->record($locked, $fromStatus, StudentStatus::Enrolled, $from->toDateString(), 'Enrolled in '.$section->name,
                    $section->academic_year_id, $actor->identityId());
                $this->audit->record('students.status_changed', $locked, before: ['status' => $fromStatus->value], after: ['status' => StudentStatus::Enrolled->value],
                    reason: 'Enrolled in '.$section->name, domain: AuditDomain::School);
                $student->setRawAttributes($locked->getAttributes(), true);
            }

            return $enrollment;
        }));
    }

    /** A class change during the year: the current row ends the day before (Moved), a new one starts. */
    public function move(?Identity $actor, Enrollment $enrollment, ClassSection $to, string|CarbonImmutable $from, string $reason, ?string $overCapacityReason = null): Enrollment
    {
        $this->authority->require($actor, Authority::ENROLLMENT);
        $this->requireSchoolWide($actor);
        $reason = Reason::require($reason);
        $from = Reason::date($from, 'effective_from');
        if ($to->academic_year_id !== $enrollment->academic_year_id) {
            throw RecordRefused::fields(['class_section_id' => 'Choose a class of the same academic year. Next year\'s class comes with promotion.']);
        }
        if ($to->id === $enrollment->class_section_id) {
            throw RecordRefused::fields(['class_section_id' => 'The learner is already in this class.']);
        }
        OpenYear::requireWithin($to->academic_year_id, $from, 'effective_from');

        return $this->guarded(fn () => DB::connection('tenant')->transaction(function () use ($actor, $enrollment, $to, $from, $reason, $overCapacityReason) {
            ClassSection::query()->whereKey($to->id)->lockForUpdate()->first();
            $locked = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            if ($locked->effective_to !== null) {
                throw new RecordRefused('This enrolment has already ended.');
            }
            if ($from->lte($locked->effective_from)) {
                throw RecordRefused::fields(['effective_from' => 'The move must be after '.$locked->effective_from->toDateString().'.']);
            }
            $over = $this->overCapacity($to, $overCapacityReason);
            $this->close($actor, $locked, EnrollmentStatus::Moved, $from->subDay(), $reason);

            return $this->start($actor, $locked->student, $to, $from, $reason, $over);
        }));
    }

    /** The enrolment ends: Withdrawn, Transferred or Completed. The student's own status is changed on the student page. */
    public function end(?Identity $actor, Enrollment $enrollment, EnrollmentStatus $status, string|CarbonImmutable $to, string $reason): void
    {
        $this->authority->require($actor, Authority::ENROLLMENT);
        $this->requireSchoolWide($actor);
        if (! in_array($status, [EnrollmentStatus::Withdrawn, EnrollmentStatus::Transferred, EnrollmentStatus::Completed], true)) {
            throw RecordRefused::fields(['status' => 'Choose why the enrolment ends.']);
        }
        $reason = Reason::require($reason);
        $to = Reason::date($to, 'effective_to');
        OpenYear::requireWithin($enrollment->section->academic_year_id, $to, 'effective_to');
        DB::connection('tenant')->transaction(function () use ($actor, $enrollment, $status, $to, $reason) {
            $locked = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            if ($locked->effective_to !== null) {
                throw new RecordRefused('This enrolment has already ended.');
            }
            if ($to->lt($locked->effective_from)) {
                throw RecordRefused::fields(['effective_to' => 'An enrolment cannot end before it starts.']);
            }
            $this->close($actor, $locked, $status, $to, $reason);
        });
    }

    /** Placing learners needs school-wide student scope as well (S17-6, D17-1). */
    private function requireSchoolWide(?Identity $actor): void
    {
        if (! app(StudentAuthority::class)->seesAll($actor)) {
            throw new AuthorizationException('Enrolling learners needs access to every student of the school.');
        }
    }

    /** Enrolments of the section that have not ended (capacity counts these). */
    public static function openCount(ClassSection $section): int
    {
        // Every enrolment not ended before today takes a place, including one planned to start later (C17-10).
        $today = CarbonImmutable::now('UTC')->toDateString();

        return Enrollment::query()->where('class_section_id', $section->id)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))->count();
    }

    private function overCapacity(ClassSection $section, ?string $reason): ?string
    {
        if ($section->capacity === null || self::openCount($section) < $section->capacity) {
            return null;
        }
        $reason = Reason::optional($reason);
        if ($reason === null || mb_strlen($reason) < 5) {
            throw new RecordRefused("{$section->name} is full ({$section->capacity} learners). To enrol this learner anyway, give a reason.",
                ['over_capacity_reason' => 'The class is full. Say why this learner is placed here anyway (at least 5 characters).']);
        }

        return $reason;
    }

    private function start(Identity $actor, Student $student, ClassSection $section, CarbonImmutable $from, ?string $placement, ?string $over): Enrollment
    {
        $enrollment = new Enrollment;
        $enrollment->forceFill(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id,
            'status' => EnrollmentStatus::Enrolled, 'effective_from' => $from->toDateString(), 'placement_reason' => $placement,
            'over_capacity_reason' => $over, 'enrolled_by' => $actor->identityId()])->save();
        $this->audit->record('enrollment.enrolled', $enrollment, after: ['student' => $student->student_id, 'class' => $section->name,
            'year' => $section->academic_year_id, 'from' => $from->toDateString(), 'over_capacity' => $over !== null],
            reason: $over ?? $placement, domain: AuditDomain::School);

        return $enrollment;
    }

    private function close(Identity $actor, Enrollment $enrollment, EnrollmentStatus $status, CarbonImmutable $to, string $reason): void
    {
        $enrollment->forceFill(['status' => $status, 'effective_to' => $to->toDateString(), 'ended_by' => $actor->identityId(), 'end_reason' => $reason])->save();
        $this->audit->record('enrollment.ended', $enrollment, after: ['status' => $status->value, 'to' => $to->toDateString()], reason: $reason, domain: AuditDomain::School);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function guarded(callable $work): mixed
    {
        try {
            return $work();
        } catch (UniqueConstraintViolationException) {
            throw new RecordRefused('This learner was enrolled for this year at the same moment by someone else. Reload the page.');
        }
    }
}
