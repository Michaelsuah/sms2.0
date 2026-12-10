<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * An SMS alert for AfroLandTech (§12.5 "low-balance and unusual-consumption alerts", D-31 "notifies AfroLandTech").
 * Details hold quantities only.
 *
 * @property string $id
 * @property string $kind
 * @property string|null $tenant_id
 * @property string $dedupe_key
 * @property array<string, mixed> $details
 * @property CarbonImmutable $raised_at
 * @property CarbonImmutable|null $acknowledged_at
 * @property string|null $acknowledged_by
 */
final class SmsAlert extends CentralModel
{
    public const LOW_BALANCE = 'low_balance';

    public const UNUSUAL = 'unusual_consumption';

    public const EMERGENCY = 'emergency_use';

    public const PLATFORM_NEGATIVE = 'platform_negative';

    protected $table = 'sms_alerts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['details' => 'array', 'raised_at' => 'immutable_datetime', 'acknowledged_at' => 'immutable_datetime'];
    }
}
