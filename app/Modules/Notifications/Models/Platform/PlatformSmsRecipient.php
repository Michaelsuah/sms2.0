<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Platform;

use App\Modules\Notifications\Models\Concerns\SmsRecipientShape;
use App\Support\Database\CentralModel;

/** Platform store (no school behind it, §12.6): same shape as the school table. */
final class PlatformSmsRecipient extends CentralModel
{
    use SmsRecipientShape;

    protected $table = 'platform_sms_recipients';

    protected $guarded = ['*'];
}
