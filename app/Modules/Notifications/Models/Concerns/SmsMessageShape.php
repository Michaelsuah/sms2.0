<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * Columns of one SMS send (§12.3 history).
 *
 * @property string $id
 * @property string $request_id
 * @property string $body
 * @property string $encoding
 * @property int $max_segments
 * @property int $recipient_count
 * @property int $cost_credits
 * @property bool $emergency
 * @property string $billing
 * @property string $source_module
 * @property string $audience
 * @property string|null $sender_id
 * @property string|null $reservation_id
 * @property string $status
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable $created_at
 */
trait SmsMessageShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        // The text is encrypted at rest like the delivery copies (security review M1).
        return ['body' => 'encrypted', 'max_segments' => 'integer', 'recipient_count' => 'integer', 'cost_credits' => 'integer', 'emergency' => 'boolean', 'scheduled_for' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
