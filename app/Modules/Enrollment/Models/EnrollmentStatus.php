<?php

declare(strict_types=1);

namespace App\Modules\Enrollment\Models;

/**
 * Status of one enrolment row (§10.2 Enrollment Management, STU-05). Enrolled while it runs; Moved when the learner
 * changed class during the year (a new row starts); Withdrawn or Transferred when the learner left; Completed at the
 * end of the year (Prompt 22 sets it with promotion outcomes).
 */
enum EnrollmentStatus: string
{
    case Enrolled = 'enrolled';
    case Moved = 'moved';
    case Withdrawn = 'withdrawn';
    case Transferred = 'transferred';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Enrolled => 'Enrolled',
            self::Moved => 'Moved to another class',
            self::Withdrawn => 'Withdrawn',
            self::Transferred => 'Transferred',
            self::Completed => 'Completed the year',
        };
    }
}
