<?php

declare(strict_types=1);

namespace App\Integrations\Push;

/** What the push service answered (security review M3: only an expired subscription is revoked). */
enum PushOutcome: string
{
    case Sent = 'sent';
    case Expired = 'expired';
    case Failed = 'failed';
}
