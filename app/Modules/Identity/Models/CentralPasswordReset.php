<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\PasswordResetRecord;
use App\Support\Database\CentralModel;

/** PasswordResetRecord in the central database (ADR 0009). */
final class CentralPasswordReset extends CentralModel
{
    use PasswordResetRecord;

    protected $table = 'central_password_resets';

    protected $guarded = ['id'];
}
