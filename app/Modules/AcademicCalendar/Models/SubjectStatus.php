<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

/** §10.3.2: a subject of a curriculum version is core or optional. */
enum SubjectStatus: string
{
    case Core = 'core';
    case Optional = 'optional';

    public function label(): string
    {
        return $this === self::Core ? 'Core' : 'Optional';
    }
}
