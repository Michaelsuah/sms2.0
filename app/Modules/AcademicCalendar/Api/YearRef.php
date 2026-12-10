<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** An academic year as other modules see it (§9.11.6). Read-only. */
final readonly class YearRef
{
    public function __construct(
        public string $id,
        public string $label,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public string $status,
    ) {}

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** A Closed year is history: other modules add nothing to it (§9.11, §10.2.3). */
    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function covers(CarbonInterface $day): bool
    {
        $d = $day->toDateString();

        return $this->startsOn->toDateString() <= $d && $this->endsOn->toDateString() >= $d;
    }
}
