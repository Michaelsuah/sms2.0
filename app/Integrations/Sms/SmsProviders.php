<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

/**
 * Chooses the SMS provider from configuration (alt.sms.provider). "fake" is the only selectable provider until EV-10
 * is met; "orange" is refused with a plain reason. Credentials are never in code: a real adapter reads them from the
 * environment or secret files when it is built (Prompt 40).
 */
final class SmsProviders
{
    public const AVAILABLE = ['fake' => FakeSmsProvider::class];

    public const GATED = ['orange' => 'EV-10'];

    public function configured(): SmsProvider
    {
        $key = (string) config('alt.sms.provider', 'fake');
        if (isset(self::GATED[$key])) {
            throw new SmsProviderUnavailable("The {$key} SMS provider is not available until ".self::GATED[$key].' is met.');
        }
        $class = self::AVAILABLE[$key] ?? throw new SmsProviderUnavailable('Unknown SMS provider.');

        return app($class);
    }

    public function byKey(string $key): ?SmsProvider
    {
        $class = self::AVAILABLE[$key] ?? null;

        return $class === null ? null : app($class);
    }
}
