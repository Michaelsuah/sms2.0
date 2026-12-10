<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Terms;

use Carbon\CarbonImmutable;

/** The academic term an emergency allowance belongs to (D-31, D18-1). */
final readonly class Term
{
    public function __construct(
        public string $key,
        public string $label,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public string $source,
    ) {}
}
