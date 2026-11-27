<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

enum IdempotencyStatus: string
{
    case Processing = 'processing';
    case Completed = 'completed';
}
