<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Support\Facades\RateLimiter;

/**
 * A rate limit whose check and count are one step (Prompt 16 code review C16-13, follow-up P16-F16). The attempt is
 * counted first with the cache's atomic increment, and refused when the new count is over the limit. Checking first and
 * counting afterwards lets parallel requests all pass the check before any of them is counted.
 *
 * A refused attempt is counted too, so the window does not reopen while someone keeps trying.
 */
final class AtomicLimit
{
    /** Counts one attempt under $key; true when it is over $max attempts in $decaySeconds. */
    public static function exceeded(string $key, int $max, int $decaySeconds): bool
    {
        return RateLimiter::hit($key, $decaySeconds) > $max;
    }
}
