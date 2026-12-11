<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Credits held for one message from send time (or scheduling time, D18-5) until the provider answers (SMS-02, ADR 0023
 * §3). Open reservations reduce the available balance; settlement turns the accepted part into consumption (and
 * emergency_use for the part beyond the balance) and releases the rest.
 *
 * @property string $id
 * @property string $account_id
 * @property string|null $tenant_id
 * @property string $message_ref
 * @property string $billing
 * @property string $source_module
 * @property string|null $sender_id
 * @property bool $emergency
 * @property string|null $term_key
 * @property int $reserved_quantity
 * @property int $emergency_quantity
 * @property int $consumed_quantity
 * @property int $released_quantity
 * @property int $emergency_consumed
 * @property int $emergency_released
 * @property string $status
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $settled_at
 */
final class Reservation extends CentralModel
{
    public const OPEN = 'open';

    public const SETTLED = 'settled';

    protected $table = 'sms_reservations';

    protected $guarded = ['*'];

    public function outstanding(): int
    {
        return $this->reserved_quantity - $this->consumed_quantity - $this->released_quantity;
    }

    /** Still-held credits of the part beyond the ordinary balance (D-31). */
    public function emergencyOutstanding(): int
    {
        return $this->emergency_quantity - $this->emergency_consumed - $this->emergency_released;
    }

    /** Still-held credits drawn on the ordinary balance. */
    public function ordinaryOutstanding(): int
    {
        return $this->outstanding() - $this->emergencyOutstanding();
    }

    protected function casts(): array
    {
        return [
            'emergency' => 'boolean',
            'reserved_quantity' => 'integer',
            'emergency_quantity' => 'integer',
            'consumed_quantity' => 'integer',
            'released_quantity' => 'integer',
            'emergency_consumed' => 'integer',
            'emergency_released' => 'integer',
            'scheduled_for' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }
}
