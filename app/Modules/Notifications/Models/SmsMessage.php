<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\SmsMessageShape;
use App\Support\Database\TenantModel;

/** One SMS send of this school (§12.3 history). */
final class SmsMessage extends TenantModel
{
    use SmsMessageShape;

    protected $table = 'sms_messages';

    protected $guarded = ['*'];
}
