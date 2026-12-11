<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Security;

use App\Integrations\Sms\SmsProviders;
use App\Integrations\Sms\SmsProviderUnavailable;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;

/**
 * The SmsGateway contract of Prompt 06, now backed by the engine's provider (Prompt 18, ADR 0009 A19). canDeliver() is
 * true only when the configured provider really reaches a phone, so SMS options are never offered for nothing (C-7).
 */
final class EngineSmsGateway implements SmsGateway
{
    public function __construct(private readonly SmsProviders $providers, private readonly SecurityMessenger $messenger) {}

    public function canDeliver(): bool
    {
        try {
            return $this->providers->configured()->canDeliver();
        } catch (SmsProviderUnavailable) {
            return false;
        }
    }

    public function send(#[\SensitiveParameter] string $to, #[\SensitiveParameter] string $text, string $purpose, string $billing): void
    {
        $this->messenger->send(new SecurityMessage('sms', $to, $purpose, $text));
    }
}
