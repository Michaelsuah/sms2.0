<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * A send waiting for its time (§12.3 "Scheduled SMS"). Credits were reserved when it was scheduled (D18-5).
 *
 * @property string $id
 * @property string $request_id
 * @property CarbonImmutable $scheduled_for
 * @property string $status
 * @property CarbonImmutable|null $dispatched_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancelled_by
 * @property string|null $cancel_reason
 */
final class ScheduledNotification extends TenantModel
{
    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    public const CANCELLED = 'cancelled';

    protected $table = 'scheduled_notifications';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'immutable_datetime', 'dispatched_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }
}
