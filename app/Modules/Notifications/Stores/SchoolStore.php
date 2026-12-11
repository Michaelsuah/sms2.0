<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Stores;

use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\DeliveryAttempt;
use App\Modules\Notifications\Models\InboxNotification;
use App\Modules\Notifications\Models\RequestRecord;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Models\SmsRecipient;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Support\TenantContext;

/** The resolved school's database. Fails closed when no school is resolved (TEN-03). */
final class SchoolStore implements NotificationStore
{
    public function __construct(private readonly TenantContext $context) {}

    public function key(): string
    {
        return 'school';
    }

    public function tenantId(): string
    {
        return $this->context->tenantId() ?? throw new MissingTenantContext('Notifications for a school are recorded inside that school.');
    }

    public function requests(): string
    {
        return RequestRecord::class;
    }

    public function deliveries(): string
    {
        return Delivery::class;
    }

    public function attempts(): string
    {
        return DeliveryAttempt::class;
    }

    public function inbox(): string
    {
        return InboxNotification::class;
    }

    public function smsMessages(): string
    {
        return SmsMessage::class;
    }

    public function smsRecipients(): string
    {
        return SmsRecipient::class;
    }

    public function connection(): string
    {
        return 'tenant';
    }
}
