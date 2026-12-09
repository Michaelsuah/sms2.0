<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

/** An academic level as other modules see it (§10.3.2, §9.11.6). Read-only. */
final readonly class LevelRef
{
    public function __construct(
        public string $id,
        public string $name,
        public int $position,
        public bool $retired,
    ) {}
}
