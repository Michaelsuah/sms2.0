<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Carbon\CarbonImmutable;

/** An open, time-limited AfroLandTech support access session for one school (AUZ-05). */
final readonly class SupportSession
{
    public function __construct(
        public string $tenantKey,
        public string $staffId,
        public string $reason,
        public CarbonImmutable $startedAt,
        public CarbonImmutable $expiresAt,
    ) {}
}
