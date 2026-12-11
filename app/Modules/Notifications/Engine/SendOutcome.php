<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

/** What an interactive send did: the request, how many recipients, the SMS cost reserved and whether it is scheduled. */
final readonly class SendOutcome
{
    public function __construct(
        public string $requestId,
        public ?string $smsMessageId,
        public int $recipients,
        public int $smsCost,
        public int $skipped,
        public bool $scheduled,
    ) {}
}
