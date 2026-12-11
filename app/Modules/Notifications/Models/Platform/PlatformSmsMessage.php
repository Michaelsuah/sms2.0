<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models\Platform;

use App\Modules\Notifications\Models\Concerns\SmsMessageShape;
use App\Support\Database\CentralModel;

/** Platform store (no school behind it, §12.6): same shape as the school table. */
final class PlatformSmsMessage extends CentralModel
{
    use SmsMessageShape;

    protected $table = 'platform_sms_messages';

    protected $guarded = ['*'];
}
