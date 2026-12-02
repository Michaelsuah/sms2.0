<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One governance assignment (§8.6.4): level, the registry reference it covers (8-digit school code, 5-digit district
 * code or 2-digit county code, Prompt 10; none for national), effective dates, and whether it is temporary ACTING scope. Acting scope has a
 * mandatory end date (§8.6.4, §16.4): constructing one without it fails.
 */
final readonly class GeoAssignment
{
    public function __construct(
        public GeoLevel $level,
        public ?string $ref,
        public CarbonImmutable $effectiveFrom,
        public ?CarbonImmutable $effectiveTo = null,
        public bool $acting = false,
    ) {
        if ($acting && $effectiveTo === null) {
            throw new InvalidArgumentException('Acting scope needs an end date (§8.6.4, §16.4).');
        }
        if (($level === GeoLevel::National) !== ($ref === null) || ($ref !== null && trim($ref) === '')) {
            throw new InvalidArgumentException('A school, district or county assignment names its registry reference; a national one does not.');
        }
        if ($effectiveTo !== null && $effectiveTo->lt($effectiveFrom)) {
            throw new InvalidArgumentException('An assignment cannot end before it starts.');
        }
    }

    public function activeOn(CarbonImmutable $day): bool
    {
        return $this->effectiveFrom->startOfDay()->lte($day) && ($this->effectiveTo === null || $this->effectiveTo->endOfDay()->gte($day));
    }

    public function label(): string
    {
        $label = $this->level === GeoLevel::National ? 'National' : ucfirst($this->level->value).' '.$this->ref;

        return $this->acting ? $label.' (acting until '.$this->effectiveTo?->toDateString().')' : $label;
    }
}
