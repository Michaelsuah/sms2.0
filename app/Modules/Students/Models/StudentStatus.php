<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

/**
 * The student lifecycle (§10.2.3, Figure 7; STU-02). Applicant is the admissions record (Applicant model); a student
 * record starts at Registered. Withdrawn keeps the record read-only (never a deletion). Over-age is never a status
 * and never a refusal.
 */
enum StudentStatus: string
{
    case Registered = 'registered';
    case Enrolled = 'enrolled';
    case Promoted = 'promoted';
    case Repeating = 'repeating';
    case VacationSchool = 'vacation_school';
    case Graduated = 'graduated';
    case TransferredOut = 'transferred_out';
    case TransferredIn = 'transferred_in';
    case Withdrawn = 'withdrawn';
    case ReEnrolled = 're_enrolled';
    case Alumni = 'alumni';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Registered',
            self::Enrolled => 'Enrolled',
            self::Promoted => 'Promoted',
            self::Repeating => 'Repeating',
            self::VacationSchool => 'Vacation school',
            self::Graduated => 'Graduated',
            self::TransferredOut => 'Transferred out',
            self::TransferredIn => 'Transferred in',
            self::Withdrawn => 'Withdrawn',
            self::ReEnrolled => 'Re-enrolled',
            self::Alumni => 'Alumni',
        };
    }

    /**
     * The changes a registrar makes by hand on the student page (review C16-6). Promoted, Repeating, Vacation school
     * and Graduated come from the promotion and graduation workflows (Prompt 22), Transferred out/in from the transfer
     * workflow (Prompt 28): those workflows call StudentLifecycle::transition() themselves.
     */
    public function isManual(): bool
    {
        // Enrolled is not set by hand: it comes with a class placement on the Enrolment page (§10.2.3 "Enrolled (per
        // academic year): class and subjects assigned"; P16-F1, code review C17-3).
        return in_array($this, [self::Withdrawn, self::ReEnrolled, self::Alumni], true);
    }

    /** The learner has left this school: the record is read-only until re-enrolled (§10.2.3). */
    public function hasLeft(): bool
    {
        return in_array($this, [self::Withdrawn, self::TransferredOut, self::Graduated, self::Alumni], true);
    }

    /**
     * The one transition table (ADR 0021 §9). Promotion outcomes (Prompt 22), transfers (Prompt 28) and class placement
     * (Prompt 17) use it through StudentLifecycle.
     *
     * @return list<self>
     */
    public function next(): array
    {
        $studying = [self::Enrolled, self::Promoted, self::Repeating, self::VacationSchool, self::Graduated, self::TransferredOut, self::Withdrawn];

        return match ($this) {
            self::Registered, self::TransferredIn, self::ReEnrolled => [self::Enrolled, self::TransferredOut, self::Withdrawn],
            self::Enrolled => array_values(array_filter($studying, fn (self $s) => $s !== self::Enrolled)),
            self::Promoted, self::Repeating => $studying,
            self::VacationSchool => [self::Promoted, self::Repeating, self::Enrolled, self::Graduated, self::TransferredOut, self::Withdrawn],
            self::Graduated => [self::Alumni],
            self::TransferredOut, self::Withdrawn => [self::ReEnrolled, self::Alumni],
            self::Alumni => [self::ReEnrolled],
        };
    }

    public function canBecome(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }
}
