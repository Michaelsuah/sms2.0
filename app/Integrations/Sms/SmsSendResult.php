<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

/** The provider's answer to one send: accepted (with its message id) or rejected before acceptance (D-30). */
final readonly class SmsSendResult
{
    private function __construct(public bool $accepted, public ?string $providerMessageId, public ?string $errorCode) {}

    public static function accepted(string $providerMessageId): self
    {
        return new self(true, $providerMessageId, null);
    }

    public static function rejected(string $errorCode): self
    {
        return new self(false, null, $errorCode);
    }
}
