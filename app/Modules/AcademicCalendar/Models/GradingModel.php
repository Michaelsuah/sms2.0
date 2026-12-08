<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

/** §10.4.12 (D-38): each academic level is graded with numbers or with descriptions. The engines are Prompt 20. */
enum GradingModel: string
{
    case Numeric = 'numeric';
    case Descriptive = 'descriptive';

    public function label(): string
    {
        return match ($this) {
            self::Numeric => 'Numeric (marks)',
            self::Descriptive => 'Descriptive (for example Exceeding, Meeting, Developing)',
        };
    }
}
