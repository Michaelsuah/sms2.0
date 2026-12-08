<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

/** A correction of a locked structure (§9.11.5): requested, then applied after a second person approves, or not. */
enum CorrectionStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Applied => 'Approved and applied',
            self::Rejected => 'Not approved',
            self::Cancelled => 'Withdrawn',
            self::Expired => 'Expired',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Applied => 'success',
            self::Rejected => 'danger',
            default => 'neutral',
        };
    }
}
