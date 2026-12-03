<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Timeline;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Models\RetentionAgreement;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The D-20 timeline (§9.10.2, OFF-02). Grace and retention run one after the other; the final warning lies INSIDE the
 * retention period and never moves the deletion date:
 *
 *   scheduled deletion = Cancelled + grace + retention        (default 30 + 90 = day 120)
 *   final warning      = scheduled deletion − warning days    (default day 106)
 *
 * The superseded additive reading (30 + 90 + 14 = 134 days) is not implemented anywhere. Values come from the platform
 * configuration (alt.lifecycle) or, for one school, from an approved written agreement (D-25).
 */
final readonly class LifecycleTimings
{
    public function __construct(
        public int $graceDays,
        public int $retentionDays,
        public int $finalWarningDays,
        public ?string $agreementId = null,
    ) {
        if ($graceDays < 0 || $retentionDays < 1 || $finalWarningDays < 1) {
            throw new InvalidArgumentException('Grace must be zero or more days; retention and the warning at least one day.');
        }
        if ($finalWarningDays > $retentionDays) {
            // §9.10.2: the warning is inside the retention period; it can never extend it.
            throw new InvalidArgumentException('The final warning must fall inside the retention period.');
        }
    }

    public static function platformDefault(): self
    {
        return new self((int) config('alt.lifecycle.grace_days'), (int) config('alt.lifecycle.retention_days'), (int) config('alt.lifecycle.final_warning_days'));
    }

    /** The approved agreement of this school (D-25), otherwise the platform default. */
    public static function for(Tenant $tenant): self
    {
        $agreement = RetentionAgreement::approvedFor($tenant->id);

        return $agreement === null
            ? self::platformDefault()
            : new self($agreement->grace_days, $agreement->retention_days, (int) config('alt.lifecycle.final_warning_days'), $agreement->id);
    }

    public function totalDays(): int
    {
        return $this->graceDays + $this->retentionDays;
    }

    public function graceEndsAt(CarbonImmutable $cancelledAt): CarbonImmutable
    {
        return $cancelledAt->addDays($this->graceDays);
    }

    public function scheduledDeletionAt(CarbonImmutable $cancelledAt): CarbonImmutable
    {
        return $cancelledAt->addDays($this->totalDays());
    }

    public function finalWarningAt(CarbonImmutable $cancelledAt): CarbonImmutable
    {
        return $this->scheduledDeletionAt($cancelledAt)->subDays($this->finalWarningDays);
    }
}
