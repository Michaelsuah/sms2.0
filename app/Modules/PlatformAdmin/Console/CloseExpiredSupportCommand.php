<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Console;

use App\Modules\PlatformAdmin\Support\SupportSessions;
use Illuminate\Console\Command;

/** Closes support sessions past their end time and records it in both logs (AUZ-05; scheduled every minute). */
final class CloseExpiredSupportCommand extends Command
{
    protected $signature = 'support:close-expired';

    protected $description = 'Close expired AfroLandTech support sessions and record it in the platform and school logs';

    public function handle(SupportSessions $sessions): int
    {
        $closed = $sessions->closeExpired();
        $this->info("Closed {$closed} expired support session(s).");

        return self::SUCCESS;
    }
}
