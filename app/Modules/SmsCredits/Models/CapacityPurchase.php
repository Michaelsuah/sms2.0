<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * SMS capacity AfroLandTech bought from the provider, entered by hand (§12.5 reconciliation). The amount is recorded as
 * agreed, never computed (D-32, EV-11). Append-only.
 *
 * @property string $id
 * @property int $quantity
 * @property string $provider
 * @property CarbonImmutable $purchased_on
 * @property string $reference
 * @property string|null $agreed_amount
 * @property string|null $agreed_currency
 * @property string|null $note
 * @property string $recorded_by
 */
final class CapacityPurchase extends CentralModel
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $table = 'sms_capacity_purchases';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'purchased_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
