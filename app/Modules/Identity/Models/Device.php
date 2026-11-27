<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One browser or installed-PWA installation of one user (§14.6.1, AUT-04), in the central device registry (§9.2).
 * Holds only the §14.6.1 fields. The user is referenced opaquely (user_ref); their name can be found only in the
 * database that owns the identity, through an audited lookup (§14.6.1).
 *
 * @property string $id
 * @property string $installation_id
 * @property string $user_ref
 * @property string|null $tenant_id
 * @property string $domain
 * @property DeviceStatus $status
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $last_active_on
 * @property int $active_days
 * @property int $sessions_count
 */
final class Device extends CentralModel
{
    /** The only columns the registry may hold (§14.6.1). Checked by the data-minimisation test (AC4). */
    public const COLUMNS = [
        'id', 'installation_id', 'user_ref', 'tenant_id', 'domain', 'device_type', 'os_name', 'os_version',
        'browser_name', 'browser_version', 'mode', 'app_version', 'first_seen_at', 'last_activity_at',
        'last_active_on', 'active_days', 'sessions_count', 'status', 'created_at', 'updated_at',
    ];

    protected $table = 'devices';

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => DeviceStatus::class,
            'first_seen_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'last_active_on' => 'immutable_date',
            'active_days' => 'integer',
            'sessions_count' => 'integer',
        ];
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(DeviceStatusChange::class, 'device_id');
    }
}
