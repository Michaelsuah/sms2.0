<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use Illuminate\Http\Request;

/**
 * The SMS provider adapter boundary (§12.4 "provider adapter architecture"; NOT-02, ADR 0023 §6). Only the Notification
 * Engine calls it. Orange is the first real provider at launch (OrangeSmsProvider, gated by EV-10); FakeSmsProvider is
 * used until the Orange agreement and credentials exist. Replacing or adding a provider never touches the modules that
 * raise notifications. Implementations never log a phone number or message text.
 */
interface SmsProvider
{
    /** Permanent key stored with each provider message id ("fake", "orange"). */
    public function key(): string;

    /** Whether a message sent here really reaches a phone. SMS is offered to senders only when true. */
    public function canDeliver(): bool;

    /** Sends one message to one number. Throws TransientSmsFailure for a retryable outage (the queue retries). */
    public function send(OutboundSms $message): SmsSendResult;

    /** Delivery-report webhook: true only for a request whose signature verifies (§10 security: signature verification). */
    public function verifyWebhook(Request $request): bool;

    /** @return list<DeliveryReport> the reports in a verified webhook request */
    public function parseReports(Request $request): array;
}
