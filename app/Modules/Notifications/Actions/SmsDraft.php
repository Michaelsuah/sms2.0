<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * What a sender composed (§12.3): who it is for, the text, Emergency or not, now or at a set time. The idempotency key
 * is made once per compose screen, so a double click or a retried request sends once.
 */
final readonly class SmsDraft
{
    /** Individual: a number typed by the sender; guardian: one guardian on record; the rest are groups. */
    public const AUDIENCES = ['individual', 'guardian', 'class', 'level', 'parents', 'teachers', 'staff', 'school'];

    /** Bulk and school-wide audiences need sms.send_bulk (§12.5). Individual and class SMS need sms.send (§12.3). */
    public const BULK = ['level', 'parents', 'teachers', 'staff', 'school'];

    public const MAX_CHARACTERS = 1000;

    public function __construct(
        public string $audience,
        public string $message,
        public string $idempotencyKey,
        #[\SensitiveParameter] public ?string $phone = null,
        public ?string $label = null,
        public ?string $targetId = null,
        public bool $emergency = false,
        public ?CarbonImmutable $scheduledFor = null,
    ) {
        if (! in_array($audience, self::AUDIENCES, true)) {
            throw new InvalidArgumentException('Choose who the message is for.');
        }
        if (preg_match('/^[A-Za-z0-9-]{16,64}$/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('This form has expired. Open it again.');
        }
    }

    public function isBulk(): bool
    {
        return in_array($this->audience, self::BULK, true);
    }
}
