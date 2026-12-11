<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Database\TenantModel;

/**
 * The channels the school chose for one notification type, within what the platform allows (§22).
 *
 * @property string $type_key
 * @property list<string> $channels
 * @property string $updated_by
 */
final class NotificationPreference extends TenantModel
{
    protected $table = 'notification_preferences';

    protected $primaryKey = 'type_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['channels' => 'array'];
    }
}
