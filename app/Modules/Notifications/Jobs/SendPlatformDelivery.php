<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\DeliveryRunner;
use App\Modules\Notifications\Stores\PlatformStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Sends one delivery of a platform notification, with the same retry policy as school deliveries. */
final class SendPlatformDelivery implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly string $deliveryId) {}

    public function tries(): int
    {
        return count((array) config('alt.sms.retry_backoff')) + 1;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_map('intval', (array) config('alt.sms.retry_backoff'));
    }

    public function handle(DeliveryRunner $runner, PlatformStore $store): void
    {
        $runner->run($store, $this->deliveryId, $this->attempts() >= $this->tries());
    }

    public function failed(?Throwable $e): void
    {
        app(DeliveryRunner::class)->giveUp(app(PlatformStore::class), $this->deliveryId, 'gave_up');
    }
}
