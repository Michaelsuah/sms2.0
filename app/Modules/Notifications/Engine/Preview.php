<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

/**
 * The sender's preview before an SMS is sent (COM-05 "segment/credit preview"): recipients with and without a phone,
 * encoding, segments of the longest message, total cost, what is available and the emergency allowance left.
 */
final readonly class Preview
{
    public function __construct(
        public int $recipients,
        public int $withoutPhone,
        public string $encoding,
        public int $segments,
        public int $characters,
        public int $remainingInSegment,
        public int $cost,
        public int $available,
        public ?int $emergencyRemaining,
        public ?string $termLabel,
    ) {}

    public function shortfall(bool $emergency): int
    {
        return max(0, $this->cost - max(0, $this->available) - ($emergency ? (int) $this->emergencyRemaining : 0));
    }
}
