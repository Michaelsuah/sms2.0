<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A school's balance fell to or below the threshold the school set (§12.5 school view, D18-6). */
final readonly class LowBalanceReached implements ShouldDispatchAfterCommit
{
    public function __construct(public string $tenantId, public int $balance, public int $threshold) {}
}
