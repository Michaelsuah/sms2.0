<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use RuntimeException;

/** A module tried to record against a period or examination that cannot take records (not found, or year not in use). */
final class StructureNotUsable extends RuntimeException
{
    public static function notFound(): self
    {
        return new self('This period or examination does not exist in this school.');
    }

    public static function yearNotActive(): self
    {
        return new self('Records can only be made in an academic year that is in use. Ask the school administrator to start the year.');
    }
}
