<?php

declare(strict_types=1);

namespace App\Integrations\Push;

/** One browser push subscription (endpoint and keys from the PWA, §14). */
final readonly class PushTarget
{
    public function __construct(
        #[\SensitiveParameter] public string $endpoint,
        #[\SensitiveParameter] public string $publicKey,
        #[\SensitiveParameter] public string $authToken,
    ) {}
}
