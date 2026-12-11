<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\DeliveryShape;
use App\Support\Database\TenantModel;

/** One delivery to one recipient on one channel in this school. */
final class Delivery extends TenantModel
{
    use DeliveryShape;

    protected $table = 'notification_deliveries';

    protected $guarded = ['*'];
}
