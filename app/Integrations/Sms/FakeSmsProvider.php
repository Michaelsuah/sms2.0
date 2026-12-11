<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The development and test SMS provider (§12.4 adapter; EV-10 safe interim: "fake/sandbox adapter"). It never reaches a
 * phone. Each message is recorded in fake_sms_outbox (number and text encrypted; local development and tests only) and
 * kept in memory for tests. Outside local and testing it reports canDeliver() = false, so no sender is offered SMS that
 * would never arrive (Prompt 06 review C-7) and no credit is consumed.
 *
 * Tests may make a number fail: reject() = refused before acceptance (D-30 automatic refund), transient() = outage
 * (retried by the queue). Delivery reports are signed with alt.sms.webhook_secret like a real provider's would be.
 */
final class FakeSmsProvider implements SmsProvider
{
    public const SIGNATURE_HEADER = 'X-Alt-Sms-Signature';

    /** @var list<array{to: string, text: string, reference: string, id: string}> */
    private array $sent = [];

    /** @var array<string, string> number => reject|transient */
    private array $failures = [];

    public function key(): string
    {
        return 'fake';
    }

    public function canDeliver(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function send(OutboundSms $message): SmsSendResult
    {
        if (! $this->canDeliver()) {
            throw new SmsProviderUnavailable('The fake SMS provider delivers nothing outside development and tests.');
        }
        $failure = $this->failures[$message->to] ?? null;
        if ($failure === 'transient') {
            throw new TransientSmsFailure('Fake provider outage.');
        }
        if ($failure === 'reject') {
            return SmsSendResult::rejected('invalid_number');
        }

        $id = 'fake-'.Str::ulid();
        $this->sent[] = ['to' => $message->to, 'text' => $message->text, 'reference' => $message->reference, 'id' => $id];
        $this->sent = array_slice($this->sent, -200); // a long-running worker never grows this without bound
        DB::connection('central')->table('fake_sms_outbox')->insert([
            'id' => (string) Str::ulid(), 'provider_message_id' => $id, 'reference' => $message->reference,
            'to_encrypted' => encrypt($message->to), 'text_encrypted' => encrypt($message->text), 'priority' => $message->priority,
            'created_at' => CarbonImmutable::now(),
        ]);
        Log::info('sms.fake_provider.accepted', ['reference' => $message->reference]);

        return SmsSendResult::accepted($id);
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = (string) config('alt.sms.webhook_secret');
        $given = (string) $request->header(self::SIGNATURE_HEADER);

        return $secret !== '' && $given !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $given);
    }

    public function parseReports(Request $request): array
    {
        $reports = [];
        foreach ((array) $request->json('reports', []) as $row) {
            if (is_array($row) && is_string($row['id'] ?? null) && in_array($row['status'] ?? null, ['delivered', 'undelivered'], true)) {
                $reports[] = new DeliveryReport($row['id'], $row['status'] === 'delivered', is_string($row['error'] ?? null) ? mb_substr($row['error'], 0, 40) : null);
            }
        }

        return $reports;
    }

    /** Test helper: the next sends to this number are refused before acceptance. */
    public function reject(string $number): void
    {
        $this->failures[$number] = 'reject';
    }

    /** Test helper: sends to this number fail with a retryable outage. */
    public function transient(string $number): void
    {
        $this->failures[$number] = 'transient';
    }

    public function heal(string $number): void
    {
        unset($this->failures[$number]);
    }

    /** @return list<array{to: string, text: string, reference: string, id: string}> */
    public function sent(): array
    {
        return $this->sent;
    }

    /** @return array{to: string, text: string, reference: string, id: string}|null */
    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }
}
