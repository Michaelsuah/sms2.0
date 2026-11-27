<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\MfaFactorRecord;
use App\Support\Database\TenantModel;

/** MfaFactorRecord in the school database (ADR 0009). */
final class MfaFactor extends TenantModel
{
    use MfaFactorRecord;

    protected $table = 'mfa_factors';

    protected $guarded = ['id'];
}
