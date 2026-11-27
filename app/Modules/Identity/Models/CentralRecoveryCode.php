<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\RecoveryCodeRecord;
use App\Support\Database\CentralModel;

/** RecoveryCodeRecord in the central database (ADR 0009). */
final class CentralRecoveryCode extends CentralModel
{
    use RecoveryCodeRecord;

    protected $table = 'central_recovery_codes';

    protected $guarded = ['id'];
}
