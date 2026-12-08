<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

/** §9.11.1, Prompt 15 task 2: Draft (being prepared) → Active (in use) → Closed (finished; read-only). */
enum AcademicYearStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Being prepared',
            self::Active => 'In use',
            self::Closed => 'Closed',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Active => 'success',
            self::Closed => 'info',
        };
    }
}
