<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Adapters;

use App\Modules\FeatureManagement\Preview\PendingItem;
use App\Modules\FeatureManagement\Preview\PendingItemsProvider;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Models\ScheduledNotification;
use App\Modules\Notifications\Models\SmsMessage;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;

/**
 * Scheduled SMS waiting to be sent are pending items of the SMS feature (§8.7.4 impact preview, P08-F2, D18-5): before
 * SMS is made Read-only or switched off, the administrator sees them and can cancel each one with a reason, which
 * releases its reserved credits. Runs inside the school's own context.
 */
final class ScheduledSmsPendingItems implements PendingItemsProvider
{
    public const TYPE = 'scheduled_sms';

    public function __construct(private readonly NotificationEngine $engine, private readonly AuditLogger $audit) {}

    public function featureKey(): string
    {
        return 'sms';
    }

    public function pendingItems(): array
    {
        $items = [];
        $messages = SmsMessage::query()->where('status', 'scheduled')->orderBy('scheduled_for')->limit(500)->get(['id', 'scheduled_for', 'recipient_count', 'cost_credits']);
        foreach ($messages as $message) {
            $when = $message->scheduled_for?->setTimezone('Africa/Monrovia')->format('j M Y H:i') ?? 'a set time';
            $items[] = new PendingItem('sms', self::TYPE, $message->id, "Scheduled SMS for {$when} to {$message->recipient_count} recipient(s), {$message->cost_credits} credits set aside");
        }

        return $items;
    }

    public function cancel(PendingItem $item, string $reason): void
    {
        $message = SmsMessage::query()->whereKey($item->reference)->where('status', 'scheduled')->first();
        if ($message === null || ! ScheduledNotification::query()->where('request_id', $message->request_id)->where('status', ScheduledNotification::PENDING)->exists()) {
            return;
        }
        $this->engine->cancelScheduled((string) $message->request_id, null, $reason);
        $this->audit->record('sms.schedule_cancelled', null, after: ['message' => $message->id, 'credits_released' => $message->cost_credits, 'by' => 'feature_change'],
            reason: $reason, domain: AuditDomain::School, actor: AuditActor::system('Feature change'));
    }
}
