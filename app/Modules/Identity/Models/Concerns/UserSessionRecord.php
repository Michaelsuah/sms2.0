<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models\Concerns;

use Carbon\CarbonImmutable;

/**
 * One signed-in session (AUT-03, §18.3): lets the user see their sessions and sign the others out, and lets the
 * server end a session that was signed out elsewhere.
 *
 * @property string $user_id
 * @property string|null $device_id
 * @property string|null $user_agent_summary
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $end_reason
 */
trait UserSessionRecord
{
    public function initializeUserSessionRecord(): void
    {
        $this->timestamps = false;
        $this->mergeCasts([
            'started_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ]);
        $this->makeHidden(['ip_hash']);
    }
}
