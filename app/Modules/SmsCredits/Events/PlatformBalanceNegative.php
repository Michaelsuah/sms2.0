<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** D18-2: security SMS took the AfroLandTech platform account below zero. Platform administrators are alerted. */
final readonly class PlatformBalanceNegative implements ShouldDispatchAfterCommit
{
    public function __construct(public int $balance) {}
}
