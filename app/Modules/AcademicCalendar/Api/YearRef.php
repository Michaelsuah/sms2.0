<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use Carbon\CarbonImmutable;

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
}
