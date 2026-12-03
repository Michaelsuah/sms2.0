<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Timeline;

use Carbon\CarbonImmutable;

/**
 * "Within one business day" (D-46): Monday to Friday, less the public holidays AfroLandTech enters in
 * alt.lifecycle.public_holidays (Y-m-d). No holiday is invented (Q-128); the list starts empty.
 */
final class BusinessDays
{
    public static function isBusinessDay(CarbonImmutable $day): bool
    {
        return ! $day->isWeekend() && ! in_array($day->toDateString(), (array) config('alt.lifecycle.public_holidays'), true);
    }

    /** The same time on the next business day after $from. */
    public static function nextBusinessDayAfter(CarbonImmutable $from): CarbonImmutable
    {
        $day = $from->addDay();
        while (! self::isBusinessDay($day)) {
            $day = $day->addDay();
        }

        return $day;
    }
}
