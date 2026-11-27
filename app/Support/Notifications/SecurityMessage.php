<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * A security message to one person: a sign-in code, a password reset link, or a notice that an administrator
 * reset their second factor or blocked a device. Security messages are charged to the platform's security
 * allocation and are never blocked by a school's SMS balance (Q-057).
 */
final readonly class SecurityMessage
{
    public const BILLING = 'platform_security';

    public function __construct(
        public string $channel,
        #[\SensitiveParameter] public string $to,
        public string $purpose,
        #[\SensitiveParameter] public string $text,
        public ?string $subject = null,
    ) {
        if (! in_array($channel, ['email', 'sms'], true)) {
            throw new \InvalidArgumentException('Security messages go by email or SMS.');
        }
    }
}
