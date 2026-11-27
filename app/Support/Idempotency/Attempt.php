<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

final readonly class Attempt
{
    public function __construct(
        public Outcome $outcome,
        public IdempotencyKey|TenantIdempotencyKey $record,
    ) {}
}
