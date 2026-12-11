<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Platform;

use App\Modules\Notifications\Models\Concerns\AttemptShape;
use App\Support\Database\CentralModel;

/** Platform store (no school behind it, §12.6): same shape as the school table. */
final class PlatformDeliveryAttempt extends CentralModel
{
    use AttemptShape;

    protected $table = 'platform_notification_attempts';

    public $timestamps = false;

    protected $guarded = ['*'];
}
