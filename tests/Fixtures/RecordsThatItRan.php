<?php

namespace Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;

/** Test-only job that leaves a marker in Redis. */
class RecordsThatItRan implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $marker) {}

    public function handle(): void
    {
        Redis::setex($this->marker, 60, 'ran');
    }
}
