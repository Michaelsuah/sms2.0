<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\LoginEventRecord;
use App\Support\Audit\AppendOnly;
use App\Support\Database\TenantModel;

/** LoginEventRecord in the school database (ADR 0009). */
final class LoginEvent extends TenantModel
{
    use AppendOnly;
    use LoginEventRecord;

    protected $table = 'login_events';

    protected $guarded = ['id'];
}
