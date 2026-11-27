<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use RuntimeException;

final class IdempotencyConflict extends RuntimeException
{
    public function __construct(public readonly Outcome $outcome, ?string $message = null)
    {
        parent::__construct($message ?? ($outcome === Outcome::Conflict
            ? 'This idempotency key was already used for a different request.'
            : 'A request with this idempotency key is still being processed.'));
    }
}
