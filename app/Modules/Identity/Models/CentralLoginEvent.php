<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\LoginEventRecord;
use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;

/** LoginEventRecord in the central database (ADR 0009). */
final class CentralLoginEvent extends CentralModel
{
    use AppendOnly;
    use LoginEventRecord;

    protected $table = 'central_login_events';

    protected $guarded = ['id'];
}
