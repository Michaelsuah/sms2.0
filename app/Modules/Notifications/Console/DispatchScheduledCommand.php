<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Models\ScheduledNotification;
use App\Modules\Tenancy\Support\ForEachTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Queues scheduled sends whose time has come, in every school (§12.3 scheduling, D18-5). Runs every minute. */
final class DispatchScheduledCommand extends Command
{
    protected $signature = 'notifications:dispatch-scheduled';

    protected $description = 'Queue scheduled notifications and SMS whose time has come, school by school';

    public function handle(ForEachTenant $forEach, NotificationEngine $engine): int
    {
        $count = 0;
        $forEach->run('notifications.dispatch_scheduled', function () use ($engine, &$count) {
            ScheduledNotification::query()->where('status', ScheduledNotification::PENDING)->where('scheduled_for', '<=', CarbonImmutable::now())
                ->orderBy('scheduled_for')->limit(200)->get()
                ->each(function (ScheduledNotification $scheduled) use ($engine, &$count) {
                    $engine->dispatchScheduled($scheduled);
                    $count++;
                });
        });
        $this->info("Scheduled sends queued: {$count}");

        return self::SUCCESS;
    }
}
