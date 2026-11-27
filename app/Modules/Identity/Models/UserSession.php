<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\UserSessionRecord;
use App\Support\Database\TenantModel;

/** UserSessionRecord in the school database (ADR 0009). */
final class UserSession extends TenantModel
{
    use UserSessionRecord;

    protected $table = 'user_sessions';

    protected $guarded = ['id'];
}
