<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

/**
 * One assignment of a school user that is ACTIVE on the day asked (§10.3.1, §16.2, AUZ-03). References are the ids of
 * the resolved school's academic year, class section and subject: an id from another school matches nothing.
 * $grants lists an Assistant Sponsor's active individual grants as "<report type>.<action>", e.g. "periodic.print".
 */
final readonly class ActiveAssignment
{
    /** @param list<string> $grants */
    public function __construct(
        public AssignmentType $type,
        public string $academicYearRef,
        public string $classRef,
        public ?string $subjectRef = null,
        public array $grants = [],
    ) {}

    public function holds(ReportType $report, string $action): bool
    {
        return in_array($report->value.'.'.$action, $this->grants, true);
    }
}
