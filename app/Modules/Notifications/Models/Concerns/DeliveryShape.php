<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * Columns of one delivery: one recipient on one channel (school: notification_deliveries; platform:
 * platform_notification_deliveries). address_encrypted holds the phone number or email address; screens use the hint.
 *
 * @property string $id
 * @property string $request_id
 * @property string $channel
 * @property string $recipient_kind
 * @property string|null $recipient_id
 * @property string $recipient_key
 * @property string|null $recipient_label
 * @property string|null $address_encrypted
 * @property string|null $address_hint
 * @property string|null $subject_encrypted
 * @property string|null $body_encrypted
 * @property string $status
 * @property string|null $failure_class
 * @property string|null $failure_reason
 * @property int|null $segments
 * @property int $attempts
 * @property string|null $sms_message_id
 * @property CarbonImmutable|null $queued_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable $created_at
 */
trait DeliveryShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['address_encrypted' => 'encrypted', 'subject_encrypted' => 'encrypted', 'body_encrypted' => 'encrypted', 'segments' => 'integer', 'attempts' => 'integer', 'queued_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
