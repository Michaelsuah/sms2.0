<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

/** One SMS to one number. The reference is our delivery id (never personal data). */
final readonly class OutboundSms
{
    public function __construct(
        #[\SensitiveParameter] public string $to,
        #[\SensitiveParameter] public string $text,
        public string $reference,
        public bool $priority = false,
    ) {}
}
