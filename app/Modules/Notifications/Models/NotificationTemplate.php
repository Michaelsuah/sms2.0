<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Database\TenantModel;

/**
 * The school's wording of one notification type on one channel (§22). Seeded with the platform default.
 *
 * @property string $id
 * @property string $type_key
 * @property string $channel
 * @property string|null $subject
 * @property string $body
 * @property bool $is_default
 * @property string|null $updated_by
 */
final class NotificationTemplate extends TenantModel
{
    protected $table = 'notification_templates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
