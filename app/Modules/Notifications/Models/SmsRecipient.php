<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Models\Concerns\SmsRecipientShape;
use App\Support\Database\TenantModel;

/** One recipient line of a school SMS. */
final class SmsRecipient extends TenantModel
{
    use SmsRecipientShape;

    protected $table = 'sms_recipients';

    protected $guarded = ['*'];
}
