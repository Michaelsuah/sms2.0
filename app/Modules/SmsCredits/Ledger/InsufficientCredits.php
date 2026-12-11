<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Ledger;

use RuntimeException;

/**
 * The send is not queued (SMS-02): the sender sees the cost, what is available and the shortfall, and can reduce the
 * recipients or ask the school administrator to request a top-up (§12.5).
 */
final class InsufficientCredits extends RuntimeException
{
    public const BALANCE = 'balance';

    public const NO_TERM = 'no_term';

    public const ALLOWANCE = 'allowance';

    public function __construct(public readonly int $cost, public readonly int $available, public readonly string $reason, public readonly int $emergencyRemaining = 0)
    {
        parent::__construct(match ($reason) {
            self::NO_TERM => "This message needs {$cost} credits and only {$available} are available. Emergency SMS beyond the balance needs a current academic term, and none is set up: ask your administrator to date the terms in the academic calendar.",
            self::ALLOWANCE => "This message needs {$cost} credits. Available: {$available}, plus {$emergencyRemaining} left in this term's emergency allowance. That is ".$this->shortfall().' too few.',
            default => "This message needs {$cost} credits and only {$available} are available (".$this->shortfall().' short). Send to fewer recipients, or ask your school administrator to request a top-up.',
        });
    }

    public function shortfall(): int
    {
        return max(0, $this->cost - max(0, $this->available) - $this->emergencyRemaining);
    }
}
