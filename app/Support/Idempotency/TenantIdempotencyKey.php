<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use App\Support\Database\TenantModel;

/** Idempotency key for school requests and jobs (for example offline sync, §14.3), in the school's database. */
final class TenantIdempotencyKey extends TenantModel
{
    use IdempotencyRecord;
}
