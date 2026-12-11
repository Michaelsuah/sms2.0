<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

/** A provider delivery report: the provider's message id and whether it reached the phone. */
final readonly class DeliveryReport
{
    public function __construct(public string $providerMessageId, public bool $delivered, public ?string $errorCode = null) {}
}
