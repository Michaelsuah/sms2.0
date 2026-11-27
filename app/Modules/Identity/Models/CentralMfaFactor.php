<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\MfaFactorRecord;
use App\Support\Database\CentralModel;

/** MfaFactorRecord in the central database (ADR 0009). */
final class CentralMfaFactor extends CentralModel
{
    use MfaFactorRecord;

    protected $table = 'central_mfa_factors';

    protected $guarded = ['id'];
}
