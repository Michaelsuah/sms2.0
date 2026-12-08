<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use Carbon\CarbonImmutable;

/** A final examination as other modules see it: separate from periods, linked to its node (§9.11.2). */
final readonly class ExamRef
{
    public function __construct(
        public string $id,
        public string $structureId,
        public string $nodeId,
        public string $label,
        public ?CarbonImmutable $startsOn,
        public ?CarbonImmutable $endsOn,
    ) {}
}
