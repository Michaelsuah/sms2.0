<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/** Delivers one security SMS. Bound to the Notification Engine (Prompt 18, EngineSmsGateway); the provider is the Fake until EV-10. */
interface SmsGateway
{
    /** Whether a message sent here really reaches a phone. SMS options are offered to users only when true. */
    public function canDeliver(): bool;

    public function send(#[\SensitiveParameter] string $to, #[\SensitiveParameter] string $text, string $purpose, string $billing): void;
}
