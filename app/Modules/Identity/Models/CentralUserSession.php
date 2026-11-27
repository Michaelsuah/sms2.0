<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\UserSessionRecord;
use App\Support\Database\CentralModel;

/** UserSessionRecord in the central database (ADR 0009). */
final class CentralUserSession extends CentralModel
{
    use UserSessionRecord;

    protected $table = 'central_user_sessions';

    protected $guarded = ['id'];
}
