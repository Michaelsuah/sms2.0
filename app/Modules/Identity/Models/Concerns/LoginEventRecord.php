<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * One sign-in event (AUT-01, §18.3 login history): who, when, outcome, a keyed hash of the IP address, a short
 * user-agent summary and the device installation ID. Append-only.
 *
 * @property string|null $user_id
 * @property string $outcome
 * @property CarbonImmutable $occurred_at
 */
trait LoginEventRecord
{
    public function initializeLoginEventRecord(): void
    {
        $this->timestamps = false;
        $this->mergeCasts(['occurred_at' => 'immutable_datetime']);
    }
}
