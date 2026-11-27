<?php

declare(strict_types=1);

namespace Tests\Fixtures\Identity;

use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;

/** Records security messages instead of sending them (email and SMS). */
final class RecordingMessenger implements SecurityMessenger
{
    /** @var list<SecurityMessage> */
    public array $sent = [];

    public function send(SecurityMessage $message): void
    {
        $this->sent[] = $message;
    }

    public static function install(): self
    {
        $messenger = new self;
        app()->instance(SecurityMessenger::class, $messenger);

        return $messenger;
    }

    /** @return list<SecurityMessage> */
    public function for(string $purpose): array
    {
        return array_values(array_filter($this->sent, fn (SecurityMessage $m) => $m->purpose === $purpose));
    }
}
