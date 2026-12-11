<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

/**
 * Columns of one SMS recipient line (its status is on the delivery).
 *
 * @property string $id
 * @property string $sms_message_id
 * @property string $delivery_id
 * @property int $segments
 * @property string|null $provider
 * @property string|null $provider_message_id
 */
trait SmsRecipientShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['segments' => 'integer'];
    }
}
