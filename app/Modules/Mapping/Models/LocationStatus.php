<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

/**
 * Status of one capture or correction (§8.8.2 Table 13). Pending, Verified and Rejected are the document's statuses;
 * Superseded (a later verified capture replaced this verified one), Expired (the D-60 request ran out) and Withdrawn
 * (the maker withdrew it) are bookkeeping states of a capture, never of the location in force.
 */
enum LocationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for verification',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
            self::Superseded => 'Replaced by a later verified location',
            self::Expired => 'Expired before verification',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
