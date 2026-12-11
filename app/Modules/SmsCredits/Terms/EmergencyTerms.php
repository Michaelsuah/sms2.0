<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Terms;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\SmsCredits\Models\PlatformTerm;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Finds the "academic term" of the D-31 emergency allowance (D18-1, Q-031), in this order:
 *  1. the school's dated top-level calendar part below the year (e.g. "Semester 1") containing today;
 *  2. otherwise the school's Active academic year containing today;
 *  3. otherwise the platform term table (sms_platform_terms) entered by AfroLandTech;
 *  4. otherwise none: an Emergency SMS can use only the ordinary balance, and the sender is told why.
 * Reads the resolved school's calendar through its API (§9.11.6), so it runs inside the school.
 */
final class EmergencyTerms
{
    public const SOURCE_SCHOOL_PART = 'school_part';

    public const SOURCE_SCHOOL_YEAR = 'school_year';

    public const SOURCE_PLATFORM = 'platform';

    public function __construct(private readonly AcademicCalendar $calendar, private readonly TenantContext $context) {}

    public function current(?CarbonImmutable $on = null): ?Term
    {
        if ($this->context->tenantId() === null) {
            throw new LogicException('The emergency term is resolved inside a school.');
        }
        $today = ($on ?? CarbonImmutable::now())->startOfDay();

        $part = $this->calendar->topLevelPartsOn($today)[0] ?? null;
        if ($part !== null && $part->startsOn !== null && $part->endsOn !== null) {
            return new Term('school_node:'.$part->id, $part->label, $part->startsOn, $part->endsOn, self::SOURCE_SCHOOL_PART);
        }

        foreach ($this->calendar->activeYears() as $year) {
            if ($year->startsOn->lte($today) && $year->endsOn->gte($today)) {
                return new Term('school_year:'.$year->id, $year->label, $year->startsOn, $year->endsOn, self::SOURCE_SCHOOL_YEAR);
            }
        }

        $platform = PlatformTerm::query()->where('starts_on', '<=', $today->toDateString())->where('ends_on', '>=', $today->toDateString())
            ->orderBy('starts_on')->orderBy('id')->first();

        return $platform === null ? null
            : new Term('platform_term:'.$platform->id, $platform->label, $platform->starts_on, $platform->ends_on, self::SOURCE_PLATFORM);
    }
}
