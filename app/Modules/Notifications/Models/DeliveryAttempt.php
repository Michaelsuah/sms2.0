<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\AttemptShape;
use App\Support\Database\TenantModel;

/** One provider attempt of a school delivery. */
final class DeliveryAttempt extends TenantModel
{
    use AttemptShape;

    protected $table = 'notification_attempts';

    public $timestamps = false;

    protected $guarded = ['*'];
}
