<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

/** A queued job that must run at most once for its key. Use with the RunOnce job middleware. */
interface IdempotentJob
{
    public function idempotencyScope(): string;

    public function idempotencyKey(): string;
}
