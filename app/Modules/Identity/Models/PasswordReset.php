<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Models\Concerns\PasswordResetRecord;
use App\Support\Database\TenantModel;

/** PasswordResetRecord in the school database (ADR 0009). */
final class PasswordReset extends TenantModel
{
    use PasswordResetRecord;

    protected $table = 'password_resets';

    protected $guarded = ['id'];
}
