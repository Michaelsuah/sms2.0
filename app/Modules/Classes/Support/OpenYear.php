<?php

declare(strict_types=1);

namespace App\Modules\Classes\Support;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\YearRef;
use Carbon\CarbonImmutable;

/**
 * A closed academic year is history: no new classes, assignments, enrolments or lessons (§9.11, §10.2.3).
 * Years are read through the AcademicCalendar API only (§9.11.6, ACS-06).
 */
final class OpenYear
{
    /** The year, or a plain refusal when it does not exist. */
    public static function find(string $yearId): YearRef
    {
        return app(AcademicCalendar::class)->year($yearId) ?? throw RecordRefused::fields(['academic_year_id' => 'Choose an academic year of your school.']);
    }

    /** Locks the year's row for the caller's transaction (serialises per-year writes) and returns it. */
    public static function lock(string $yearId): YearRef
    {
        return app(AcademicCalendar::class)->lockYear($yearId) ?? throw RecordRefused::fields(['academic_year_id' => 'Choose an academic year of your school.']);
    }

    public static function require(YearRef|string $year): void
    {
        $year = is_string($year) ? self::find($year) : $year;
        if ($year->isClosed()) {
            throw new RecordRefused("The academic year {$year->label} is closed. Its records are kept as they are.");
        }
    }

    /** The date must fall inside the year (a planning date before the year starts is allowed for a Draft year). */
    public static function requireWithin(YearRef|string $year, CarbonImmutable $date, string $field): void
    {
        $year = is_string($year) ? self::find($year) : $year;
        self::require($year);
        if ($date->gt($year->endsOn)) {
            throw RecordRefused::fields([$field => "The date is after the end of {$year->label} (".$year->endsOn->toDateString().').']);
        }
        if ($date->lt($year->startsOn->subMonths(3))) {
            throw RecordRefused::fields([$field => "The date is too long before {$year->label} starts (".$year->startsOn->toDateString().').']);
        }
    }

    /** The year whose dates include today, else the next Active or Draft one, else the latest. */
    public static function current(): ?YearRef
    {
        $today = CarbonImmutable::now('UTC');
        $years = app(AcademicCalendar::class)->years(); // latest first
        $open = array_values(array_filter($years, fn (YearRef $y) => ! $y->isClosed()));

        foreach ($open as $year) {
            if ($year->covers($today)) {
                return $year;
            }
        }

        return array_reverse($open)[0] ?? $years[0] ?? null;
    }
}
