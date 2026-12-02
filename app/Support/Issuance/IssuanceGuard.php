<?php

declare(strict_types=1);

namespace App\Support\Issuance;

/**
 * Refuses to issue a permanent identifier while a restore hold is active (Q-023 safe default). Called by every
 * allocator of a permanent, never-reused number: registry codes now (Prompt 10 CodeAllocator); Student IDs and
 * document numbers when Prompts 16 and 27 add them.
 */
final class IssuanceGuard
{
    public function assertOpen(): void
    {
        $hold = IssuanceHold::query()->whereNull('released_at')->orderBy('placed_at')->first();

        if ($hold !== null) {
            throw new IssuanceOnHold('Issuing new codes is paused after a restore: identifiers issued after the backup may be lost. '
                .'A platform operator must check the counters against external evidence and release the hold (php artisan registries:release-issuance-hold).');
        }
    }
}
