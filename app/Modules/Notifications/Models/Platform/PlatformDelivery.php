<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Platform;

use App\Modules\Notifications\Models\Concerns\DeliveryShape;
use App\Support\Database\CentralModel;

/** Platform store (no school behind it, §12.6): same shape as the school table. */
final class PlatformDelivery extends CentralModel
{
    use DeliveryShape;

    protected $table = 'platform_notification_deliveries';

    protected $guarded = ['*'];
}
