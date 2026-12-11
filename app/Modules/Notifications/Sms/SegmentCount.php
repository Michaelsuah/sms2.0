<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Sms;

/** The result of counting one message: encoding, characters (septets for GSM-7, UTF-16 units for UCS-2), segments. */
final readonly class SegmentCount
{
    public function __construct(public string $encoding, public int $units, public int $segments, public int $perSegment, public int $remainingInSegment) {}

    public function isUnicode(): bool
    {
        return $this->encoding === SegmentCalculator::UCS2;
    }
}
