<?php

declare(strict_types=1);

namespace App\Modules\Backup\Models;

enum RestoreStatus: string
{
    case Requested = 'requested';
    case Restoring = 'restoring';
    case Restored = 'restored';
    case Verified = 'verified';
    case Failed = 'failed';
    /** Verified, then the isolated copy was dropped. */
    case Cleaned = 'cleaned';

    public function isFinal(): bool
    {
        return in_array($this, [self::Verified, self::Failed, self::Cleaned], true);
    }
}
