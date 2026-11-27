<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use App\Support\Database\CentralModel;

/** Idempotency key for central (platform) requests, jobs and webhooks. */
final class IdempotencyKey extends CentralModel
{
    use IdempotencyRecord;
}
