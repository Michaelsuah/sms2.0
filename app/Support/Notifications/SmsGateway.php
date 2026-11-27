<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/** Delivers one SMS. Prompt 18 provides the real provider adapter (EV-10); FakeSmsGateway is bound until then. */
interface SmsGateway
{
    /** Whether a message sent here really reaches a phone. SMS options are offered to users only when true. */
    public function canDeliver(): bool;

    public function send(#[\SensitiveParameter] string $to, #[\SensitiveParameter] string $text, string $purpose, string $billing): void;
}
