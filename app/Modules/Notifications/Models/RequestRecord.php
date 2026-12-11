<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\RequestShape;
use App\Support\Database\TenantModel;

/** A notification request raised in this school (NOT-01). */
final class RequestRecord extends TenantModel
{
    use RequestShape;

    protected $table = 'notification_requests';

    protected $guarded = ['*'];
}
