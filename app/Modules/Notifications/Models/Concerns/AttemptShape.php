<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * Columns of one provider attempt.
 *
 * @property string $id
 * @property string $delivery_id
 * @property int $attempt
 * @property string $outcome
 * @property string|null $code
 * @property CarbonImmutable $occurred_at
 */
trait AttemptShape
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['attempt' => 'integer', 'occurred_at' => 'immutable_datetime'];
    }
}
