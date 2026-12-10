<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Students\Models\StudentStatusChange;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The student lifecycle (§10.2.3; STU-02; ADR 0021 §9). One transition table (StudentStatus::next()), one append-only
 * history. Withdrawn needs a reason and a date and leaves the record read-only (never deleted). Re-entry at the same
 * school keeps the original Student ID and re-activates the same central registration. Leaving the school closes the
 * central registration with its departure date (§10.2.2 A). Age is never checked: over-age is a reporting attribute.
 *
 * Prompt 16 screens use Enrolled, Withdrawn, Re-enrolled and Alumni. Promotion outcomes (Prompt 22), transfers
 * (Prompt 28) and class placement (Prompt 17) call transition() with their own statuses.
 */
final class StudentLifecycle
{
    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly CentralRegistrationSync $central,
    ) {}

    /** A change made by hand on the student page: only the manual statuses (review C16-6). */
    public function manual(?Identity $actor, Student $student, StudentStatus $to, string $reason, ?string $effectiveOn = null, ?string $academicYearId = null): void
    {
        if (! $to->isManual()) {
            throw new StudentRefused($to->label().' is set by its own workflow, not by hand on this page.');
        }
        $this->transition($actor, $student, $to, $reason, $effectiveOn, $academicYearId);
    }

    public function transition(?Identity $actor, Student $student, StudentStatus $to, string $reason, ?string $effectiveOn = null, ?string $academicYearId = null): void
    {
        $this->authority->require($actor, $to === StudentStatus::ReEnrolled ? StudentAuthority::REGISTER : StudentAuthority::EDIT);
        $reason = trim($reason);
        $date = $this->date($effectiveOn);

        $errors = [];
        if (($to === StudentStatus::Withdrawn || $to === StudentStatus::ReEnrolled) && mb_strlen($reason) < 5) {
            $errors['reason'] = $to === StudentStatus::Withdrawn ? 'Say why the learner is leaving (at least 5 characters).' : 'Say why the learner is returning (at least 5 characters).';
        }
        if ($to === StudentStatus::Enrolled && ($academicYearId === null || app(AcademicCalendar::class)->year($academicYearId) === null)) {
            $errors['academic_year'] = 'Choose the academic year the learner is enrolled for.';
        } elseif ($academicYearId !== null && app(AcademicCalendar::class)->year($academicYearId) === null) {
            $errors['academic_year'] = 'Choose an academic year of your school.';
        }
        if ($date === null) {
            $errors['effective_on'] = 'Enter the date of the change (not in the future).';
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        $from = DB::connection('tenant')->transaction(function () use ($actor, $student, $to, $reason, $date, $academicYearId) {
            $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! $from->canBecome($to)) {
                throw new StudentRefused("A learner who is {$from->label()} cannot become {$to->label()}.");
            }
            $this->record($locked, $from, $to, (string) $date?->toDateString(), $reason === '' ? null : $reason, $academicYearId, $actor->identityId());
            if ($to->hasLeft() && ! $from->hasLeft()) {
                $this->endEnrolments($locked, $to, $date ?? CarbonImmutable::now('UTC'), $actor->identityId());
            }
            $this->audit->record('students.status_changed', $locked, before: ['status' => $from->value], after: ['status' => $to->value],
                reason: $reason === '' ? null : $reason, domain: AuditDomain::School);
            $student->setRawAttributes($locked->getAttributes(), true);

            return $from;
        });

        // The central registration follows the school's change, after the school's own commit (ADR 0021 §7), with a
        // queued retry if the central database cannot be reached (review C16-9).
        if ($from->hasLeft() !== $to->hasLeft()) {
            $this->central->afterCommit($student);
        }
    }

    /**
     * A learner who leaves the school leaves their class too (code review C17-2): every enrolment still running on the
     * day ends on that day (never before it started), as Withdrawn, Transferred or Completed. Inside the caller's
     * transaction, after the student row is locked; audited per row with ids only.
     */
    private function endEnrolments(Student $student, StudentStatus $to, CarbonImmutable $on, ?string $by): void
    {
        $status = match ($to) {
            StudentStatus::TransferredOut => 'transferred',
            StudentStatus::Graduated, StudentStatus::Alumni => 'completed',
            default => 'withdrawn',
        };
        $db = DB::connection('tenant');
        // Enrolments of a Closed year are history and stay as they are (Prompt 22 completes them with promotion). Open
        // years come from the AcademicCalendar API (§9.11.6).
        $openYears = app(AcademicCalendar::class)->openYearIds();
        if ($openYears === []) {
            return;
        }
        $rows = $db->table('enrollments')->where('student_id', $student->id)
            ->whereIn('academic_year_id', $openYears)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $on->toDateString()))->lockForUpdate()->get(['id', 'effective_from']);
        foreach ($rows as $row) {
            $end = max((string) $row->effective_from, $on->toDateString());
            $db->table('enrollments')->where('id', $row->id)->update(['effective_to' => $end, 'status' => $status, 'end_reason' => 'Learner '.mb_strtolower($to->label()),
                'ended_by' => $by, 'updated_at' => CarbonImmutable::now('UTC')]);
            $this->audit->record('enrollment.ended_with_student', $student, after: ['enrollment' => $row->id, 'student' => $student->id, 'status' => $status, 'to' => $end], domain: AuditDomain::School);
        }
    }

    /** Writes one history row and the current status, inside the caller's school transaction. */
    public function record(Student $student, ?StudentStatus $from, StudentStatus $to, string $effectiveOn, ?string $reason, ?string $academicYearId, ?string $by): void
    {
        $student->forceFill(['status' => $to, 'status_changed_at' => CarbonImmutable::now('UTC')])->save();
        (new StudentStatusChange)->forceFill([
            'student_id' => $student->id, 'from_status' => $from, 'to_status' => $to, 'effective_on' => $effectiveOn,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500), 'academic_year_id' => $academicYearId, 'recorded_by' => $by,
            'created_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    /** Refuses any change to a learner who has left, until re-enrolled (§10.2.3 "record retained read-only"). */
    public static function requireWritable(Student $student): void
    {
        if ($student->status->hasLeft()) {
            throw new StudentRefused('This learner has left the school. The record is read-only until the learner is re-enrolled.');
        }
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return CarbonImmutable::now('UTC')->startOfDay();
        }
        $date = RegistrationInput::date($value);

        return $date === null || $date->isAfter(CarbonImmutable::now('UTC')->endOfDay()) ? null : $date;
    }
}
