<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

/** Emergency SMS is the highest-priority send and goes to its own queue ahead of everything else (§12.3, D-31). */
enum Priority: string
{
    case Normal = 'normal';
    case Emergency = 'emergency';

    public function queue(): string
    {
        return $this === self::Emergency ? 'notifications-priority' : 'notifications';
    }
}
