<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

/**
 * §10.10 "employment type (full-time, part-time, volunteer, government-paid)". Government payroll is never integrated:
 * a government-paid teacher is recorded with this type so the school still manages assignments and workload.
 */
enum EmploymentType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Volunteer = 'volunteer';
    case GovernmentPaid = 'government_paid';

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Full-time',
            self::PartTime => 'Part-time',
            self::Volunteer => 'Volunteer',
            self::GovernmentPaid => 'Government-paid',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $t) => $t->label(), self::cases()));
    }
}
