<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\InboxShape;
use App\Support\Database\TenantModel;

/** An in-app notice for a school user (COM-04). */
final class InboxNotification extends TenantModel
{
    use InboxShape;

    protected $table = 'notifications';

    protected $guarded = ['*'];
}
