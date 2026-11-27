<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\RecoveryCodeRecord;
use App\Support\Database\TenantModel;

/** RecoveryCodeRecord in the school database (ADR 0009). */
final class RecoveryCode extends TenantModel
{
    use RecoveryCodeRecord;

    protected $table = 'recovery_codes';

    protected $guarded = ['id'];
}
