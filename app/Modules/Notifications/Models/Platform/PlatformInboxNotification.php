<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Platform;

use App\Modules\Notifications\Models\Concerns\InboxShape;
use App\Support\Database\CentralModel;

/** Platform store (no school behind it, §12.6): same shape as the school table. */
final class PlatformInboxNotification extends CentralModel
{
    use InboxShape;

    protected $table = 'platform_notifications';

    protected $guarded = ['*'];
}
