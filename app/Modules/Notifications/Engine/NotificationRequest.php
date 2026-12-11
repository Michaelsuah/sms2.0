<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\SmsCredits\Models\Billing;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * What a module asks the Notification Engine to send (NOT-01, §12.2): a type, recipients (ids and groups, never
 * addresses looked up by the module), template values, optional channels, priority, schedule, an idempotency key and
 * the originating module and record. Modules raise requests; they never send directly (AC1).
 */
final readonly class NotificationRequest
{
    /**
     * @param  list<RecipientSpec>  $recipients
     * @param  array<string, scalar|null>  $data  template values
     * @param  list<Channel>|null  $channels  null: the type's defaults and the school's preference decide
     * @param  string  $audience  for SMS history: individual | bulk | class | level | parents | teachers | staff | school | system
     */
    public function __construct(
        public string $type,
        public array $recipients,
        public string $sourceModule,
        public array $data = [],
        public ?array $channels = null,
        public Priority $priority = Priority::Normal,
        public ?CarbonImmutable $scheduledFor = null,
        public ?string $idempotencyKey = null,
        public ?string $sourceType = null,
        public ?string $sourceId = null,
        public ?Billing $billing = null,
        public ?Identity $sender = null,
        public string $audience = 'system',
    ) {
        if (! NotificationTypes::exists($type)) {
            throw new InvalidArgumentException('Unknown notification type.');
        }
        if ($recipients === []) {
            throw new InvalidArgumentException('A notification needs at least one recipient.');
        }
        if (preg_match('/^[a-z_]{2,48}$/', $sourceModule) !== 1) {
            throw new InvalidArgumentException('The source module is a lower-case key.');
        }
        if ($idempotencyKey !== null && (strlen($idempotencyKey) > 128 || $idempotencyKey === '')) {
            throw new InvalidArgumentException('Idempotency keys are 1 to 128 characters.');
        }
        if ($priority === Priority::Emergency && $type !== NotificationTypes::SMS_MESSAGE) {
            throw new InvalidArgumentException('Only SMS written by a sender can be an Emergency SMS (D-31).');
        }
        if (NotificationTypes::isPlatform($type) && $billing === Billing::School) {
            throw new InvalidArgumentException('Platform messages are never charged to a school (§12.6).');
        }
    }

    public function isPlatform(): bool
    {
        return NotificationTypes::isPlatform($this->type);
    }

    /** Who pays for SMS: the caller's choice, otherwise the school (school store) or AfroLandTech (platform store). */
    public function billing(): Billing
    {
        return $this->billing ?? ($this->isPlatform() ? Billing::Platform : Billing::School);
    }
}
