<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use Illuminate\Support\Facades\Log;

/**
 * The only SMS gateway until Prompt 18 (EV-10: no Orange agreement yet). Sends nothing. Keeps the messages of the
 * current process in memory so tests can read them, and logs only the purpose (never the number or the text,
 * which may hold a code).
 */
final class FakeSmsGateway implements SmsGateway
{
    /** @var list<array{to: string, text: string, purpose: string, billing: string}> */
    private array $sent = [];

    /**
     * The fake delivers nothing, so outside local development and tests SMS options are not offered at all (code
     * review C-7): no user waits for a code that never comes, and no code or link is kept in memory in production.
     */
    public function canDeliver(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function send(#[\SensitiveParameter] string $to, #[\SensitiveParameter] string $text, string $purpose, string $billing): void
    {
        $this->sent[] = ['to' => $to, 'text' => $text, 'purpose' => $purpose, 'billing' => $billing];
        Log::info('sms.fake_gateway', ['purpose' => $purpose, 'billing' => $billing]);
    }

    /** @return list<array{to: string, text: string, purpose: string, billing: string}> */
    public function sent(): array
    {
        return $this->sent;
    }

    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }
}
