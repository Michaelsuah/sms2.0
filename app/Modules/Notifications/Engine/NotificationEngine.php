<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Integrations\Push\PushProvider;
use App\Integrations\Sms\SmsProviders;
use App\Integrations\Sms\SmsProviderUnavailable;
use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Jobs\ProcessPlatformNotification;
use App\Modules\Notifications\Jobs\ProcessSchoolNotification;
use App\Modules\Notifications\Jobs\RaiseSchoolNotification;
use App\Modules\Notifications\Jobs\SendPlatformDelivery;
use App\Modules\Notifications\Jobs\SendSchoolDelivery;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Models\ScheduledNotification;
use App\Modules\Notifications\Recipients\PlatformDirectory;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Notifications\Recipients\ResolvedRecipient;
use App\Modules\Notifications\Recipients\SchoolDirectory;
use App\Modules\Notifications\Sms\SegmentCalculator;
use App\Modules\Notifications\Stores\NotificationStore;
use App\Modules\Notifications\Stores\PlatformStore;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Ledger\ReservationRequest;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Terms\EmergencyTerms;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The single, central, SMS-first Notification Engine (NOT-01, NOT-02, §12, §12.2; ADR 0023). Every module raises
 * notification requests here and never sends directly (AC1, enforced by tests/Arch/NotificationsThroughEngineTest).
 *
 *   module ──raise()──► request row (same transaction as the business action) ──after commit──► processing job
 *     ──► recipients resolved ──► channels chosen ──► templates rendered ──► SMS credits reserved (central ledger)
 *     ──► deliveries recorded ──► one queued job per SMS/email/push delivery (in-app is written at once)
 *
 * raise() never throws and never rolls back the caller's action: if recording fails, it is logged and the action
 * stands (§12.4, NOT-01). send() is the interactive path for a person composing an SMS: it materialises at once so the
 * sender sees a shortfall before anything is queued (SMS-02, §12.5).
 */
final class NotificationEngine
{
    public function __construct(
        private readonly SchoolStore $schoolStore,
        private readonly PlatformStore $platformStore,
        private readonly SchoolDirectory $schoolDirectory,
        private readonly PlatformDirectory $platformDirectory,
        private readonly Templates $templates,
        private readonly SegmentCalculator $segments,
        private readonly CreditLedger $ledger,
        private readonly SmsProviders $providers,
        private readonly PushProvider $push,
        private readonly FeatureGate $features,
        private readonly Permissions $permissions,
        private readonly EmergencyTerms $terms,
    ) {}

    /**
     * For modules: records the request and processes it on the queue after the caller's transaction commits. Returns
     * the request id, or null when it could not be recorded (logged; the caller's action is never affected).
     */
    public function raise(NotificationRequest $request): ?string
    {
        try {
            $store = $this->storeFor($request);
            $record = $this->record($store, $request);
            if ($record->getAttribute('status') === 'pending') {
                $job = $store->key() === 'school'
                    ? (new ProcessSchoolNotification((string) $record->getKey(), $request->type === NotificationTypes::LIFECYCLE_NOTICE))->forTenant($this->schoolTenant())
                    : new ProcessPlatformNotification((string) $record->getKey());
                dispatch($job->onQueue('notifications'))->afterCommit();
            }

            return (string) $record->getKey();
        } catch (Throwable $e) {
            Log::warning('notifications.raise_failed', ['type' => $request->type, 'module' => $request->sourceModule, 'error' => class_basename($e)]);

            return null;
        }
    }

    /**
     * For central code raising a school notification (lifecycle notices, SMS credit alerts): the request is recorded in
     * that school's database by a TenantAware job after the caller commits. Never throws (NOT-01).
     */
    public function raiseFor(Tenant $tenant, NotificationRequest $request, bool $offboarding = false): void
    {
        try {
            if ($request->isPlatform()) {
                throw new \InvalidArgumentException('raiseFor() is for school notifications.');
            }
            dispatch((new RaiseSchoolNotification($request, $offboarding))->forTenant($tenant)->onQueue('notifications'))->afterCommit();
        } catch (Throwable $e) {
            Log::warning('notifications.raise_failed', ['type' => $request->type, 'module' => $request->sourceModule, 'error' => class_basename($e)]);
        }
    }

    /**
     * For a person sending an SMS now or at a set time (§12.3). Authorization (sms.send / sms.send_bulk /
     * sms.emergency, feature state) is the caller's (SmsSending); the engine checks the emergency permission again.
     *
     * @throws InsufficientCredits when the balance (and, for Emergency SMS, the term's allowance) does not cover it
     * @throws NotificationRefused for anything else a sender must fix
     */
    public function send(NotificationRequest $request): SendOutcome
    {
        if ($request->priority === Priority::Emergency && ($request->sender === null || ! $this->permissions->has($request->sender, 'sms.emergency'))) {
            throw new NotificationRefused('Only people with the Emergency SMS permission can send an Emergency SMS.');
        }
        $store = $this->storeFor($request);
        $record = $this->record($store, $request);
        if ($record->getAttribute('status') !== 'pending') {
            throw new NotificationRefused($record->getAttribute('status') === 'failed'
                ? 'This message was not sent. Change it, or write it again, and send it.' : 'This message was already sent.');
        }

        return $this->materialize($store, (string) $record->getKey(), true);
    }

    /**
     * The sender's preview (COM-05): recipients, segments and cost, what is available, the emergency allowance left.
     */
    public function preview(NotificationRequest $request): Preview
    {
        $store = $this->storeFor($request);
        $recipients = $this->directory($store)->resolve($request->recipients);
        $template = $this->templates->for($store, $request->type, Channel::Sms);
        $longest = null;
        $cost = 0;
        $withoutPhone = 0;
        $phones = [];
        foreach ($recipients as $recipient) {
            if ($recipient->phone === null) {
                $withoutPhone++;

                continue;
            }
            if (isset($phones[$recipient->phone])) {
                continue; // one SMS per phone number, as send() plans it
            }
            $phones[$recipient->phone] = true;
            $count = $this->segments->count($this->templates->render($template[1] ?? '', $this->values($store, $request->data, $recipient)));
            $cost += $count->segments;
            $longest = $longest === null || $count->segments > $longest->segments ? $count : $longest;
        }
        $account = $this->ledger->accountFor($request->billing(), $store->tenantId());
        $term = $store->key() === 'school' ? $this->terms->current() : null;
        $emergency = $term !== null ? $this->ledger->emergencyStatus($account, $term)['remaining'] : null;
        $longest ??= $this->segments->count($this->templates->render($template[1] ?? '', $this->values($store, $request->data, null)));

        return new Preview(count($recipients), $withoutPhone, $longest->encoding, $longest->segments, $longest->units, $longest->remainingInSegment,
            $cost, $this->ledger->available($account), $emergency, $term?->label);
    }

    /** Processes a raised request (the queued job). Safe to repeat: only a pending request is processed. */
    public function process(NotificationStore $store, string $requestId): void
    {
        $this->materialize($store, $requestId, false);
    }

    /**
     * Cancels a scheduled send before its time (D18-5): the reserved credits are released in full, the deliveries are
     * cancelled. Authorization is the caller's.
     */
    public function cancelScheduled(string $requestId, ?string $actorId, string $reason): void
    {
        // The scheduled row is locked and re-checked inside the transaction, so a cancel and the minute's dispatch
        // (which locks the same row) never both take effect: credits are released only when the cancel really did.
        $message = DB::connection('tenant')->transaction(function () use ($requestId, $actorId, $reason) {
            $scheduled = ScheduledNotification::query()->where('request_id', $requestId)->lockForUpdate()->first();
            if ($scheduled === null || $scheduled->status !== ScheduledNotification::PENDING) {
                throw new NotificationRefused('This send is no longer waiting: it was sent or cancelled already.');
            }
            $now = CarbonImmutable::now();
            $scheduled->forceFill(['status' => ScheduledNotification::CANCELLED, 'cancelled_at' => $now,
                'cancelled_by' => $actorId, 'cancel_reason' => mb_substr($reason, 0, 255)])->save();
            ($this->schoolStore->deliveries())::query()->where('request_id', $requestId)->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => $now]);
            ($this->schoolStore->requests())::query()->whereKey($requestId)->update(['status' => 'cancelled', 'updated_at' => $now]);
            $message = ($this->schoolStore->smsMessages())::query()->where('request_id', $requestId)->first();
            $message?->forceFill(['status' => 'cancelled'])->save();

            return $message;
        });
        if ($message?->getAttribute('reservation_id') !== null) {
            $this->ledger->releaseAll((string) $message->getAttribute('reservation_id'));
        }
    }

    /** Queues the deliveries of a scheduled send whose time has come (notifications:dispatch-scheduled). */
    public function dispatchScheduled(ScheduledNotification $scheduled): void
    {
        $queued = DB::connection('tenant')->transaction(function () use ($scheduled) {
            $locked = ScheduledNotification::query()->whereKey($scheduled->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== ScheduledNotification::PENDING) {
                return [];
            }
            $now = CarbonImmutable::now();
            $locked->forceFill(['status' => ScheduledNotification::DISPATCHED, 'dispatched_at' => $now])->save();
            $ids = ($this->schoolStore->deliveries())::query()->where('request_id', $locked->request_id)->where('status', 'scheduled')->pluck('id')->all();
            ($this->schoolStore->deliveries())::query()->whereIn('id', $ids)->update(['status' => 'queued', 'queued_at' => $now, 'updated_at' => $now]);
            ($this->schoolStore->requests())::query()->whereKey($locked->request_id)->update(['status' => 'processed', 'processed_at' => $now, 'updated_at' => $now]);
            ($this->schoolStore->smsMessages())::query()->where('request_id', $locked->request_id)->update(['status' => 'queued', 'updated_at' => $now]);

            return $ids;
        });
        $priority = Priority::tryFrom((string) ($this->schoolStore->requests())::query()->whereKey($scheduled->request_id)->value('priority')) ?? Priority::Normal;
        foreach ($queued as $id) {
            dispatch((new SendSchoolDelivery((string) $id))->forTenant($this->schoolTenant())->onQueue($priority->queue()))->afterCommit();
        }
    }

    private function materialize(NotificationStore $store, string $requestId, bool $interactive): SendOutcome
    {
        $requests = $store->requests();
        /** @var Model $record */
        $record = $requests::query()->findOrFail($requestId);
        if ($record->getAttribute('status') !== 'pending') {
            return new SendOutcome($requestId, null, 0, 0, 0, $record->getAttribute('status') === 'scheduled');
        }

        $type = (string) $record->getAttribute('type_key');
        $priority = Priority::from((string) $record->getAttribute('priority'));
        $billing = Billing::from((string) $record->getAttribute('billing'));
        $data = (array) ($record->getAttribute('data_encrypted') ?? []);
        $scheduledFor = $record->getAttribute('scheduled_for');
        $scheduled = $scheduledFor instanceof CarbonImmutable && $scheduledFor->isFuture();
        $specs = array_map(fn (array $row) => RecipientSpec::fromArray($row), (array) $record->getAttribute('recipients_encrypted'));
        $recipients = $this->directory($store)->resolve($specs);
        $channels = $this->channels($store, $type, $record->getAttribute('channels'));

        if ($interactive && $recipients === []) {
            $this->finish($store, $record, 'failed', 'No recipients');
            throw new NotificationRefused('No one to send to: the chosen recipients have no records in this school.');
        }

        // 1. Plan one delivery per recipient and channel (§12.1 channel order).
        $plans = [];
        // One SMS per phone number and one email per address in a request: two guardians sharing a phone get one
        // message, and only that one is costed and reserved (the delivery's unique key is per address).
        $addresses = [];
        $smsAvailable = $this->smsAvailable();
        $pushReady = $store->key() === 'school' && $this->push->configured();
        foreach ($recipients as $recipient) {
            $values = $this->values($store, $data, $recipient);
            foreach ($channels as $channel) {
                $template = $this->templates->for($store, $type, $channel);
                if ($template === null) {
                    continue;
                }
                $plan = ['recipient' => $recipient, 'channel' => $channel, 'subject' => $template[0] === null ? null : $this->templates->render($template[0], $values),
                    'body' => $this->templates->render($template[1], $values), 'status' => $scheduled ? 'scheduled' : 'queued', 'reason' => null, 'segments' => null];
                if (in_array($channel, [Channel::Sms, Channel::Email], true) && ($channel === Channel::Sms ? $recipient->phone : $recipient->email) !== null) {
                    $address = $recipient->key($channel->value);
                    if (isset($addresses[$address])) {
                        continue;
                    }
                    $addresses[$address] = true;
                }
                switch ($channel) {
                    case Channel::Sms:
                        if ($recipient->phone === null) {
                            [$plan['status'], $plan['reason']] = ['skipped', 'no_phone'];
                        } elseif (! $smsAvailable) {
                            [$plan['status'], $plan['reason']] = ['skipped', 'sms_unavailable'];
                        } else {
                            $plan['segments'] = $this->segments->count($plan['body'])->segments;
                        }
                        break;
                    case Channel::Email:
                        if ($recipient->email === null) {
                            [$plan['status'], $plan['reason']] = ['skipped', 'no_email'];
                        }
                        break;
                    case Channel::InApp:
                        if ($recipient->userId === null) {
                            continue 2;
                        }
                        $plan['status'] = $scheduled ? 'scheduled' : 'delivered';
                        break;
                    case Channel::Push:
                        if ($recipient->userId === null || ! $pushReady
                            || ! PushSubscription::query()->where('user_id', $recipient->userId)->whereNull('revoked_at')->exists()) {
                            continue 2;
                        }
                        break;
                }
                $plans[] = $plan;
            }
        }

        // 2. SMS cost reserved before anything is queued (SMS-02).
        $smsPlans = array_keys(array_filter($plans, fn (array $p) => $p['channel'] === Channel::Sms && in_array($p['status'], ['queued', 'scheduled'], true)));
        $cost = array_sum(array_map(fn (int $i) => (int) $plans[$i]['segments'], $smsPlans));
        $maxSegments = $smsPlans === [] ? 0 : max(array_map(fn (int $i) => (int) $plans[$i]['segments'], $smsPlans));
        $smsMessageId = $smsPlans === [] ? null : (string) Str::ulid();
        $reservation = null;
        $refusal = null;
        if ($smsPlans !== []) {
            if ($interactive && $maxSegments > (int) config('alt.sms.max_segments')) {
                $this->finish($store, $record, 'failed', 'Message too long');
                throw new NotificationRefused('This message is too long: it needs '.$maxSegments.' SMS parts and the most allowed is '.config('alt.sms.max_segments').'. Shorten it.');
            }
            if ($billing === Billing::School && ! $this->features->allows('sms', 'write')) {
                if ($interactive) {
                    $this->finish($store, $record, 'failed', 'SMS not active');
                    throw new NotificationRefused('SMS sending is not active for your school.');
                }
                $refusal = 'sms_not_active';
            } else {
                try {
                    $reservation = $this->ledger->reserve(new ReservationRequest(
                        $store->tenantId(), $smsMessageId, $billing, (string) $record->getAttribute('source_module'), $cost,
                        $record->getAttribute('sender_id'), $priority === Priority::Emergency,
                        $priority === Priority::Emergency ? $this->terms->current() : null, $scheduled ? $scheduledFor : null,
                    ));
                } catch (InsufficientCredits $e) {
                    if ($interactive) {
                        $this->finish($store, $record, 'failed', 'Not enough SMS credits');
                        throw $e;
                    }
                    $refusal = 'insufficient_credits';
                }
            }
            if ($refusal !== null) {
                foreach ($smsPlans as $i) {
                    [$plans[$i]['status'], $plans[$i]['reason']] = ['failed', $refusal];
                }
            }
        }

        // 3. Record everything in the store; release the reservation if that fails.
        try {
            $queued = $this->persist($store, $record, $plans, $smsMessageId, $reservation, $cost, $maxSegments, $scheduled, $refusal);
        } catch (Throwable $e) {
            if ($reservation instanceof Reservation) {
                $this->ledger->releaseAll($reservation->id);
            }
            throw $e;
        }

        // 4. Queue each delivery (in-app is already written). Emergency SMS goes to the priority queue (§12.3).
        foreach ($queued as $deliveryId) {
            $job = $store->key() === 'school'
                ? (new SendSchoolDelivery($deliveryId, $type === NotificationTypes::LIFECYCLE_NOTICE))->forTenant($this->schoolTenant())
                : new SendPlatformDelivery($deliveryId);
            dispatch($job->onQueue($priority->queue()))->afterCommit();
        }

        $skipped = count(array_filter($plans, fn (array $p) => $p['status'] === 'skipped'));

        return new SendOutcome($requestId, $smsMessageId, count($recipients), $reservation instanceof Reservation ? $cost : 0, $skipped, $scheduled);
    }

    /**
     * @param  list<array{recipient: ResolvedRecipient, channel: Channel, subject: string|null, body: string, status: string, reason: string|null, segments: int|null}>  $plans
     * @return list<string> ids of the deliveries to queue now
     */
    private function persist(NotificationStore $store, Model $record, array $plans, ?string $smsMessageId, ?Reservation $reservation, int $cost, int $maxSegments, bool $scheduled, ?string $refusal): array
    {
        $work = function () use ($store, $record, $plans, $smsMessageId, $reservation, $cost, $maxSegments, $scheduled, $refusal) {
            $requests = $store->requests();
            $locked = $requests::query()->whereKey($record->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->getAttribute('status') !== 'pending') {
                throw new NotificationRefused('This notification was processed already.');
            }
            $now = CarbonImmutable::now();
            $requestId = (string) $record->getKey();

            if ($smsMessageId !== null) {
                $smsPlans = array_values(array_filter($plans, fn (array $p) => $p['channel'] === Channel::Sms && $p['segments'] !== null));
                $messages = $store->smsMessages();
                $message = new $messages;
                $message->forceFill([
                    'id' => $smsMessageId, 'request_id' => $requestId, 'body' => $smsPlans[0]['body'] ?? '',
                    'encoding' => $this->segments->count($smsPlans[0]['body'] ?? '')->encoding, 'max_segments' => $maxSegments,
                    'recipient_count' => count($smsPlans), 'cost_credits' => $reservation instanceof Reservation ? $cost : 0,
                    'emergency' => $locked->getAttribute('priority') === Priority::Emergency->value, 'billing' => $locked->getAttribute('billing'),
                    'source_module' => $locked->getAttribute('source_module'), 'audience' => $this->audience($locked),
                    'sender_id' => $locked->getAttribute('sender_id'), 'reservation_id' => $reservation?->id,
                    'status' => $refusal !== null ? 'refused' : ($scheduled ? 'scheduled' : 'queued'),
                    'scheduled_for' => $scheduled ? $locked->getAttribute('scheduled_for') : null,
                ])->save();
            }

            $queue = [];
            $deliveries = $store->deliveries();
            $inbox = $store->inbox();
            $recipientsModel = $store->smsRecipients();
            foreach ($plans as $plan) {
                $channel = $plan['channel'];
                $delivery = new $deliveries;
                $delivery->forceFill([
                    'request_id' => $requestId, 'channel' => $channel->value,
                    'recipient_kind' => $plan['recipient']->kind, 'recipient_id' => $plan['recipient']->id,
                    'recipient_key' => $plan['recipient']->key($channel->value), 'recipient_label' => mb_substr($plan['recipient']->label, 0, 191),
                    'address_encrypted' => match ($channel) {
                        Channel::Sms => $plan['recipient']->phone, Channel::Email => $plan['recipient']->email, default => null
                    },
                    'address_hint' => $plan['recipient']->hint($channel->value),
                    'subject_encrypted' => $plan['subject'], 'body_encrypted' => $plan['body'],
                    'status' => $plan['status'], 'failure_class' => $plan['status'] === 'failed' ? 'pre_acceptance' : null, 'failure_reason' => $plan['reason'],
                    'segments' => $plan['segments'], 'sms_message_id' => $channel === Channel::Sms ? $smsMessageId : null,
                    'queued_at' => $plan['status'] === 'queued' ? $now : null,
                    'delivered_at' => $plan['status'] === 'delivered' ? $now : null,
                    'failed_at' => $plan['status'] === 'failed' ? $now : null,
                ]);
                try {
                    $delivery->save();
                } catch (UniqueConstraintViolationException) {
                    continue; // one delivery per recipient and channel: a second guardian sharing a phone gets one SMS
                }
                if ($channel === Channel::Sms && $plan['segments'] !== null && $smsMessageId !== null) {
                    $line = new $recipientsModel;
                    $line->forceFill(['sms_message_id' => $smsMessageId, 'delivery_id' => $delivery->getKey(), 'segments' => $plan['segments']])->save();
                }
                if ($channel === Channel::InApp && $plan['status'] === 'delivered') {
                    $notice = new $inbox;
                    $notice->forceFill(['user_id' => $plan['recipient']->userId, 'request_id' => $requestId, 'type_key' => $locked->getAttribute('type_key'),
                        'title' => mb_substr((string) ($plan['subject'] ?? NotificationTypes::name((string) $locked->getAttribute('type_key'))), 0, 191),
                        'body' => $plan['body']])->save();
                }
                if ($plan['status'] === 'queued') {
                    $queue[] = (string) $delivery->getKey();
                }
            }

            if ($scheduled && $store->key() === 'school') {
                $row = new ScheduledNotification;
                $row->forceFill(['request_id' => $requestId, 'scheduled_for' => $locked->getAttribute('scheduled_for'), 'status' => ScheduledNotification::PENDING])->save();
            }
            $locked->forceFill(['status' => $scheduled ? 'scheduled' : 'processed', 'processed_at' => $scheduled ? null : $now])->save();

            return $queue;
        };

        // Literal connection names only (ADR 0008): the school's database or the central one.
        return $store->key() === 'school' ? DB::connection('tenant')->transaction($work) : DB::connection('central')->transaction($work);
    }

    private function finish(NotificationStore $store, Model $record, string $status, string $error): void
    {
        $record->forceFill(['status' => $status, 'error' => $error])->save();
    }

    /** @param list<string>|null $requested @return list<Channel> */
    private function channels(NotificationStore $store, string $type, ?array $requested): array
    {
        $allowed = NotificationTypes::allowed($type);
        $chosen = $requested !== null ? Channel::ordered($requested) : null;
        if ($chosen === null && $store->key() === 'school' && NotificationTypes::configurable($type)) {
            $preference = NotificationPreference::query()->find($type);
            $chosen = $preference === null ? null : Channel::ordered((array) $preference->channels);
        }
        $chosen ??= NotificationTypes::defaults($type);
        // §12.1: in-app is always available to signed-in users as the durable record, whatever was chosen.
        if (in_array(Channel::InApp, $allowed, true) && ! in_array(Channel::InApp, $chosen, true)) {
            $chosen[] = Channel::InApp;
        }

        return Channel::ordered(array_map(fn (Channel $c) => $c->value, array_values(array_filter($chosen, fn (Channel $c) => in_array($c, $allowed, true)))));
    }

    /** @param array<string, mixed> $data @return array<string, scalar|null> */
    private function values(NotificationStore $store, array $data, ?ResolvedRecipient $recipient): array
    {
        $values = array_filter($data, fn ($v) => is_scalar($v) || $v === null);
        $values['recipient_name'] = $recipient->label ?? '';
        $values['school_name'] = $store->key() === 'school'
            ? (string) DB::connection('central')->table('onboarding_records')->where('tenant_id', $store->tenantId())->value('school_name')
            : 'AfroLandTech';

        return $values;
    }

    private function audience(Model $record): string
    {
        $data = (array) ($record->getAttribute('data_encrypted') ?? []);

        return is_string($data['_audience'] ?? null) ? $data['_audience'] : 'system';
    }

    private function storeFor(NotificationRequest $request): NotificationStore
    {
        return $request->isPlatform() ? $this->platformStore : $this->schoolStore;
    }

    private function directory(NotificationStore $store): SchoolDirectory|PlatformDirectory
    {
        return $store->key() === 'school' ? $this->schoolDirectory : $this->platformDirectory;
    }

    private function record(NotificationStore $store, NotificationRequest $request): Model
    {
        // Scheduled sends are a school capability (D18-5): the platform store has no scheduler, so a scheduled platform
        // request would wait for ever with its credits held.
        if ($store->key() !== 'school' && $request->scheduledFor !== null) {
            throw new NotificationRefused('Only school messages can be scheduled.');
        }
        $requests = $store->requests();
        if ($request->idempotencyKey !== null) {
            $existing = $requests::query()->where('source_module', $request->sourceModule)->where('idempotency_key', $request->idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }
        $record = new $requests;
        $record->forceFill([
            'type_key' => $request->type, 'source_module' => $request->sourceModule, 'source_type' => $request->sourceType, 'source_id' => $request->sourceId,
            'idempotency_key' => $request->idempotencyKey, 'priority' => $request->priority->value, 'billing' => $request->billing()->value,
            'recipients_encrypted' => array_map(fn (RecipientSpec $s) => $s->toArray(), $request->recipients),
            'data_encrypted' => [...$request->data, '_audience' => $request->audience],
            'channels' => $request->channels === null ? null : array_map(fn (Channel $c) => $c->value, $request->channels),
            'sender_id' => $request->sender?->identityId(), 'sender_display' => $request->sender === null ? null : mb_substr($request->sender->displayName(), 0, 191),
            'status' => 'pending', 'scheduled_for' => $request->scheduledFor,
        ]);
        try {
            $record->save();
        } catch (UniqueConstraintViolationException) {
            return $requests::query()->where('source_module', $request->sourceModule)->where('idempotency_key', $request->idempotencyKey)->firstOrFail();
        }

        return $record;
    }

    private function smsAvailable(): bool
    {
        try {
            return $this->providers->configured()->canDeliver();
        } catch (SmsProviderUnavailable) {
            return false;
        }
    }

    private function schoolTenant(): Tenant
    {
        return Tenant::query()->findOrFail($this->schoolStore->tenantId());
    }
}
