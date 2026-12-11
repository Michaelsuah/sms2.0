<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Integrations\Push\PushOutcome;
use App\Integrations\Push\PushProvider;
use App\Integrations\Push\PushTarget;
use App\Integrations\Sms\OutboundSms;
use App\Integrations\Sms\SmsProviders;
use App\Integrations\Sms\SmsProviderUnavailable;
use App\Integrations\Sms\TransientSmsFailure;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Stores\NotificationStore;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Models\ProviderMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one queued delivery (§12.2 "Queue (per channel) ──► adapter"; §12.3 delivery tracking, failed SMS handling).
 * Claims the delivery first (queued → sending, one worker only), records each attempt, and settles the SMS credits:
 * accepted → consumption; refused before acceptance → released (D-30). A retryable outage puts it back to queued for
 * the queue's backoff; after the last try it is a pre-acceptance failure, visible to the sender. Never logs a phone
 * number, an email address or message text.
 */
final class DeliveryRunner
{
    public function __construct(
        private readonly SmsProviders $providers,
        private readonly PushProvider $push,
        private readonly CreditLedger $ledger,
        private readonly FeatureGate $features,
    ) {}

    /** @param bool $lastTry the queue will not try again: a retryable failure becomes final */
    public function run(NotificationStore $store, string $deliveryId, bool $lastTry): void
    {
        $deliveries = $store->deliveries();
        $now = CarbonImmutable::now();
        $claimed = $deliveries::query()->whereKey($deliveryId)->where('status', 'queued')
            ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => $now]);
        if ($claimed !== 1) {
            return; // already sent, cancelled or claimed by another worker: never send twice
        }
        /** @var Model $delivery */
        $delivery = $deliveries::query()->findOrFail($deliveryId);
        $request = ($store->requests())::query()->findOrFail($delivery->getAttribute('request_id'));

        try {
            match ((string) $delivery->getAttribute('channel')) {
                'sms' => $this->sms($store, $delivery, $request),
                'email' => $this->email($store, $delivery),
                'push' => $this->pushTo($store, $delivery),
                'in_app' => $this->inApp($store, $delivery, $request),
                default => $this->fail($store, $delivery, 'unknown_channel'),
            };
        } catch (TransientSmsFailure $e) {
            $this->attempt($store, $delivery, 'transient', 'provider_unavailable');
            if ($lastTry) {
                $this->fail($store, $delivery, 'provider_unavailable');
            } else {
                $delivery->forceFill(['status' => 'queued'])->save();
                throw $e;
            }
        }
    }

    /**
     * Final failure from outside run(): the job's failed() hook, or sms:reconcile for a delivery stuck in queued or
     * sending. If the provider had already accepted the SMS (its provider message is recorded), it is completed as
     * sent and charged (D-30); otherwise it failed before acceptance and its credits are released.
     */
    public function giveUp(NotificationStore $store, string $deliveryId, string $reason): void
    {
        $delivery = ($store->deliveries())::query()->whereKey($deliveryId)->whereIn('status', ['queued', 'sending'])->first();
        if ($delivery === null) {
            return;
        }
        if ($delivery->getAttribute('channel') === 'sms' && $this->providerMessage($store, $delivery) !== null) {
            $this->confirmAccepted($store, $delivery);

            return;
        }
        $this->fail($store, $delivery, $reason);
    }

    /**
     * A provider delivery report (§12.3 "delivery tracking"). Delivered → delivered. Undelivered after the provider
     * accepted it → failed, post-acceptance: it stays charged (D-30), unless confirmed provider terms allow a refund
     * (EV-10, alt.sms.refund_undelivered_after_acceptance). Repeated reports change nothing.
     */
    public function applyReport(NotificationStore $store, string $deliveryId, bool $delivered, ?string $code): void
    {
        $delivery = ($store->deliveries())::query()->whereKey($deliveryId)->where('channel', 'sms')->whereIn('status', ['sending', 'sent'])->first();
        if ($delivery === null) {
            return;
        }
        // A report can arrive before the worker that sent the SMS has marked it sent: complete the acceptance first.
        if ($delivery->getAttribute('status') === 'sending') {
            $this->confirmAccepted($store, $delivery);
            $delivery->refresh();
            if ($delivery->getAttribute('status') !== 'sent') {
                return;
            }
        }
        $now = CarbonImmutable::now();
        $this->attempt($store, $delivery, $delivered ? 'delivered' : 'undelivered', $code);
        if ($delivered) {
            $delivery->forceFill(['status' => 'delivered', 'delivered_at' => $now])->save();

            return;
        }
        $delivery->forceFill(['status' => 'failed', 'failure_class' => 'post_acceptance', 'failure_reason' => mb_substr((string) ($code ?? 'undelivered'), 0, 64), 'failed_at' => $now])->save();
        $request = ($store->requests())::query()->find($delivery->getAttribute('request_id'));
        if ($request !== null) {
            $billing = Billing::from((string) $request->getAttribute('billing'));
            $this->ledger->refundUndelivered($this->ledger->accountFor($billing, $store->key() === 'school' ? $store->tenantId() : null),
                (int) $delivery->getAttribute('segments'), (string) $delivery->getKey(), (string) $request->getAttribute('source_module'));
        }
    }

    private function sms(NotificationStore $store, Model $delivery, Model $request): void
    {
        $billing = Billing::from((string) $request->getAttribute('billing'));
        if ($billing === Billing::School && ! $this->features->allows('sms', 'write')) {
            $this->fail($store, $delivery, 'sms_not_active');

            return;
        }
        try {
            $provider = $this->providers->configured();
            $result = $provider->send(new OutboundSms((string) $delivery->getAttribute('address_encrypted'), (string) $delivery->getAttribute('body_encrypted'),
                (string) $delivery->getKey(), $request->getAttribute('priority') === Priority::Emergency->value));
        } catch (SmsProviderUnavailable) {
            $this->attempt($store, $delivery, 'rejected', 'sms_unavailable');
            $this->fail($store, $delivery, 'sms_unavailable');

            return;
        }

        if (! $result->accepted) {
            $this->attempt($store, $delivery, 'rejected', $result->errorCode);
            $this->fail($store, $delivery, (string) $result->errorCode);

            return;
        }

        $this->attempt($store, $delivery, 'accepted', null);
        // The provider message is recorded first (it routes delivery reports and proves acceptance to giveUp()), then
        // the acceptance is confirmed exactly once (confirmAccepted).
        (new ProviderMessage)->forceFill([
            'provider' => $provider->key(), 'provider_message_id' => (string) $result->providerMessageId, 'tenant_id' => $store->tenantId(),
            'delivery_id' => (string) $delivery->getKey(), 'reservation_id' => $this->reservationId($store, $delivery),
            'segments' => (int) $delivery->getAttribute('segments'), 'status' => ProviderMessage::ACCEPTED,
        ])->save();
        ($store->smsRecipients())::query()->where('delivery_id', $delivery->getKey())
            ->update(['provider' => $provider->key(), 'provider_message_id' => $result->providerMessageId, 'updated_at' => CarbonImmutable::now()]);
        $this->confirmAccepted($store, $delivery);
    }

    /**
     * sending → sent, then the credits are charged (consumption). The conditional update makes this happen once, however
     * many callers (the worker, a fast delivery report, the failed() hook, sms:reconcile) reach it. A worker that dies
     * between the update and the settlement leaves the credits held until sms:reconcile releases them: the school is
     * then under-charged by that message, never charged twice (ADR 0023 §4).
     */
    private function confirmAccepted(NotificationStore $store, Model $delivery): void
    {
        $now = CarbonImmutable::now();
        $moved = ($store->deliveries())::query()->whereKey($delivery->getKey())->where('status', 'sending')
            ->update(['status' => 'sent', 'sent_at' => $now, 'updated_at' => $now]);
        if ($moved !== 1) {
            return;
        }
        $reservationId = $this->reservationId($store, $delivery);
        if ($reservationId !== null) {
            $this->ledger->settle($reservationId, (int) $delivery->getAttribute('segments'), 0);
        }
        $this->completeMessage($store, $delivery);
    }

    private function providerMessage(NotificationStore $store, Model $delivery): ?ProviderMessage
    {
        return ProviderMessage::query()->where('delivery_id', (string) $delivery->getKey())
            ->where('tenant_id', $store->key() === 'school' ? $store->tenantId() : null)->first();
    }

    private function email(NotificationStore $store, Model $delivery): void
    {
        $address = (string) $delivery->getAttribute('address_encrypted');
        $subject = (string) ($delivery->getAttribute('subject_encrypted') ?: 'AfroLandTech SMS 2.0');
        try {
            Mail::raw((string) $delivery->getAttribute('body_encrypted'), function (Message $mail) use ($address, $subject) {
                $mail->to($address)->subject($subject);
            });
        } catch (Throwable $e) {
            throw new TransientSmsFailure('Email could not be handed to the mail server.', previous: $e);
        }
        $this->attempt($store, $delivery, 'accepted', null);
        $delivery->forceFill(['status' => 'sent', 'sent_at' => CarbonImmutable::now()])->save();
    }

    private function pushTo(NotificationStore $store, Model $delivery): void
    {
        if ($store->key() !== 'school' || ! $this->push->configured()) {
            $this->skip($store, $delivery, 'push_not_configured');

            return;
        }
        $sent = false;
        foreach (PushSubscription::query()->where('user_id', $delivery->getAttribute('recipient_id') === null ? '' : $this->userIdOf($delivery))->whereNull('revoked_at')->get() as $subscription) {
            // A generic title and a link only: the notice itself is read in the app (security review M2).
            $outcome = $this->push->send(new PushTarget($subscription->endpoint_encrypted, $subscription->public_key_encrypted, $subscription->auth_token_encrypted),
                'You have a new notice', '/notifications');
            if ($outcome === PushOutcome::Sent) {
                $subscription->forceFill(['last_used_at' => CarbonImmutable::now()])->save();
            } elseif ($outcome === PushOutcome::Expired) {
                $subscription->forceFill(['revoked_at' => CarbonImmutable::now()])->save(); // only a gone subscription is revoked (M3)
            }
            $sent = $sent || $outcome === PushOutcome::Sent;
        }
        $this->attempt($store, $delivery, $sent ? 'accepted' : 'rejected', $sent ? null : 'no_active_subscription');
        $sent ? $delivery->forceFill(['status' => 'sent', 'sent_at' => CarbonImmutable::now()])->save() : $this->fail($store, $delivery, 'no_active_subscription');
    }

    /** A scheduled in-app notice is written when its time comes. */
    private function inApp(NotificationStore $store, Model $delivery, Model $request): void
    {
        $inbox = $store->inbox();
        $notice = new $inbox;
        $notice->forceFill(['user_id' => $this->userIdOf($delivery), 'request_id' => $request->getKey(), 'type_key' => $request->getAttribute('type_key'),
            'title' => mb_substr((string) ($delivery->getAttribute('subject_encrypted') ?: NotificationTypes::name((string) $request->getAttribute('type_key'))), 0, 191),
            'body' => (string) $delivery->getAttribute('body_encrypted')])->save();
        $delivery->forceFill(['status' => 'delivered', 'delivered_at' => CarbonImmutable::now()])->save();
    }

    private function fail(NotificationStore $store, Model $delivery, string $reason): void
    {
        $delivery->forceFill(['status' => 'failed', 'failure_class' => 'pre_acceptance', 'failure_reason' => mb_substr($reason, 0, 64), 'failed_at' => CarbonImmutable::now()])->save();
        if ($delivery->getAttribute('channel') === 'sms') {
            $reservationId = $this->reservationId($store, $delivery);
            if ($reservationId !== null) {
                $this->ledger->settle($reservationId, 0, (int) $delivery->getAttribute('segments')); // D-30: never charged
            }
            $this->completeMessage($store, $delivery);
        }
    }

    private function skip(NotificationStore $store, Model $delivery, string $reason): void
    {
        $this->attempt($store, $delivery, 'skipped', $reason);
        $delivery->forceFill(['status' => 'skipped', 'failure_reason' => $reason])->save();
    }

    private function attempt(NotificationStore $store, Model $delivery, string $outcome, ?string $code): void
    {
        $attempts = $store->attempts();
        $row = new $attempts;
        $row->forceFill(['delivery_id' => $delivery->getKey(), 'attempt' => (int) $delivery->getAttribute('attempts'), 'outcome' => $outcome,
            'code' => $code === null ? null : mb_substr($code, 0, 64), 'occurred_at' => CarbonImmutable::now()])->save();
    }

    private function reservationId(NotificationStore $store, Model $delivery): ?string
    {
        $messageId = $delivery->getAttribute('sms_message_id');

        return $messageId === null ? null : (($store->smsMessages())::query()->whereKey($messageId)->value('reservation_id') ?: null);
    }

    /** The SMS message is complete when none of its deliveries is still waiting or being sent. */
    private function completeMessage(NotificationStore $store, Model $delivery): void
    {
        $messageId = $delivery->getAttribute('sms_message_id');
        if ($messageId === null) {
            return;
        }
        $open = ($store->deliveries())::query()->where('sms_message_id', $messageId)->whereIn('status', ['queued', 'sending', 'scheduled'])->exists();
        if (! $open) {
            ($store->smsMessages())::query()->whereKey($messageId)->where('status', 'queued')->update(['status' => 'completed', 'updated_at' => CarbonImmutable::now()]);
        }
    }

    /** In-app and push deliveries are keyed to the user account (a staff record's linked account for staff). */
    private function userIdOf(Model $delivery): string
    {
        $kind = (string) $delivery->getAttribute('recipient_kind');
        $id = (string) $delivery->getAttribute('recipient_id');

        return $kind === 'staff' ? (string) DB::connection('tenant')->table('staff')->where('id', $id)->value('user_id') : $id;
    }
}
