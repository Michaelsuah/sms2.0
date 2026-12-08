<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use Carbon\CarbonImmutable;

/**
 * One part of a school's structure as other modules see it (§9.11.6): a period ($isPeriod: the deepest depth) or a
 * grouping above periods (Semester, for example). Modules keep $id; they never assume a label, depth or count.
 */
final readonly class NodeRef
{
    public function __construct(
        public string $id,
        public string $structureId,
        public ?string $parentId,
        public string $label,
        public string $depthLabel,
        public int $depth,
        public int $sequence,
        public bool $isPeriod,
        public ?CarbonImmutable $startsOn,
        public ?CarbonImmutable $endsOn,
    ) {}
}
