<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Stores\PlatformStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Processes one platform notification request (§12.6: no school behind it). Carries the request id only. */
final class ProcessPlatformNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $requestId) {}

    public function handle(NotificationEngine $engine, PlatformStore $store): void
    {
        $engine->process($store, $this->requestId);
    }
}
