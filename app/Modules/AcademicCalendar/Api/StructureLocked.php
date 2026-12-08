<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use RuntimeException;

/**
 * A locked (or closed-year) structure was about to be edited (§9.11.4). Only a controlled correction may change it
 * (§9.11.5).
 */
final class StructureLocked extends RuntimeException
{
    public static function locked(): self
    {
        return new self('This structure is locked because school records already use it. To fix a genuine mistake, request a correction; another authorized person must approve it.');
    }

    public static function closedYear(): self
    {
        return new self('This academic year is closed. Its structure can only change through an approved correction.');
    }
}
