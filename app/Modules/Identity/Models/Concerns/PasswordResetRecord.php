<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * A single-use password reset token (AUT-01), stored only as a keyed hash.
 *
 * @property string $user_id
 * @property string $token_hash
 * @property string $channel
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 */
trait PasswordResetRecord
{
    public function initializePasswordResetRecord(): void
    {
        $this->timestamps = false;
        $this->mergeCasts([
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ]);
        $this->makeHidden(['token_hash']);
    }
}
