<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * Columns of a notification request (school: notification_requests; platform: platform_notification_requests).
 *
 * @property string $id
 * @property string $type_key
 * @property string $source_module
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string|null $idempotency_key
 * @property string $priority
 * @property string $billing
 * @property array<int, array<string, mixed>> $recipients_encrypted
 * @property array<string, mixed>|null $data_encrypted
 * @property list<string>|null $channels
 * @property string|null $sender_id
 * @property string|null $sender_display
 * @property string $status
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $processed_at
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
trait RequestShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recipients_encrypted' => 'encrypted:array', 'data_encrypted' => 'encrypted:array', 'channels' => 'array', 'scheduled_for' => 'immutable_datetime', 'processed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
