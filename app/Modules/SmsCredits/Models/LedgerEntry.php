<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One SMS credit ledger entry (SMS-01, §12.5 Table 74). Append-only in the model and in the database (triggers).
 * Quantities only: never message content or a phone number (§9.2.1).
 *
 * @property string $id
 * @property string $account_id
 * @property string|null $tenant_id
 * @property EntryType $entry_type
 * @property int $quantity
 * @property int|null $recovered_quantity
 * @property string|null $reason
 * @property string|null $reference
 * @property string|null $agreed_amount
 * @property string|null $agreed_currency
 * @property string|null $source_module
 * @property string|null $billing
 * @property string|null $message_ref
 * @property string|null $reservation_id
 * @property string|null $related_entry_id
 * @property string|null $term_key
 * @property string|null $sender_id
 * @property string $actor_type
 * @property string|null $actor_display
 * @property CarbonImmutable $occurred_at
 */
final class LedgerEntry extends CentralModel
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $table = 'sms_credit_ledger';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'entry_type' => EntryType::class,
            'quantity' => 'integer',
            'recovered_quantity' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
