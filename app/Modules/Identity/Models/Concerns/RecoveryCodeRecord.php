<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * One single-use recovery code (§18.5), stored only as a keyed hash.
 *
 * @property string $code_hash
 * @property CarbonImmutable|null $used_at
 */
trait RecoveryCodeRecord
{
    public function initializeRecoveryCodeRecord(): void
    {
        $this->timestamps = false;
        $this->mergeCasts(['used_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime']);
        $this->makeHidden(['code_hash']);
    }
}
