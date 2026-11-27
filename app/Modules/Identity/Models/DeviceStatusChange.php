<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;

/** Append-only status history of a device (§14.6.1 "status history", §14.6.3). */
final class DeviceStatusChange extends CentralModel
{
    use AppendOnly;

    protected $table = 'device_status_history';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'from_status' => DeviceStatus::class,
            'to_status' => DeviceStatus::class,
            'changed_at' => 'immutable_datetime',
        ];
    }
}
