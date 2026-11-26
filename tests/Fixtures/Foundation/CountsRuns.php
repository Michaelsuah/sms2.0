<?php

declare(strict_types=1);

namespace Tests\Fixtures\Foundation;

use App\Support\Idempotency\IdempotentJob;
use App\Support\Idempotency\RunOnce;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** Job fixture that counts how often it really ran. */
final class CountsRuns implements IdempotentJob, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public string $key) {}

    public function idempotencyScope(): string
    {
        return 'p04-counter';
    }

    public function idempotencyKey(): string
    {
        return $this->key;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RunOnce];
    }

    public function handle(): void
    {
        Cache::increment('p04-runs-'.$this->key);
    }
}
