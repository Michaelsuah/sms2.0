<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Stores;

use App\Modules\Notifications\Models\Platform\PlatformDelivery;
use App\Modules\Notifications\Models\Platform\PlatformDeliveryAttempt;
use App\Modules\Notifications\Models\Platform\PlatformInboxNotification;
use App\Modules\Notifications\Models\Platform\PlatformRequestRecord;
use App\Modules\Notifications\Models\Platform\PlatformSmsMessage;
use App\Modules\Notifications\Models\Platform\PlatformSmsRecipient;

/** The central database: platform-originated messages with no school behind them (§12.6, §9.2). */
final class PlatformStore implements NotificationStore
{
    public function key(): string
    {
        return 'platform';
    }

    public function tenantId(): ?string
    {
        return null;
    }

    public function requests(): string
    {
        return PlatformRequestRecord::class;
    }

    public function deliveries(): string
    {
        return PlatformDelivery::class;
    }

    public function attempts(): string
    {
        return PlatformDeliveryAttempt::class;
    }

    public function inbox(): string
    {
        return PlatformInboxNotification::class;
    }

    public function smsMessages(): string
    {
        return PlatformSmsMessage::class;
    }

    public function smsRecipients(): string
    {
        return PlatformSmsRecipient::class;
    }

    public function connection(): string
    {
        return 'central';
    }
}
