<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** D-31: an Emergency SMS went beyond the school's ordinary balance. AfroLandTech and the school's administrators are told. */
final readonly class EmergencyCreditsUsed implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $tenantId,
        public int $quantity,
        public string $termKey,
        public string $termLabel,
        public int $usedInTerm,
        public int $allowance,
        public int $balanceAfter,
        public ?string $senderId,
        public string $messageRef,
    ) {}
}
