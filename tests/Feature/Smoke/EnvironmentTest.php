<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\Fixtures\RecordsThatItRan;

test('the health endpoint returns 200', function () {
    $this->get('/up')->assertOk();
});

test('the welcome page is shown', function () {
    $this->withoutVite()->get('/')->assertOk()->assertSee('AfroLandTech SMS 2.0 — development');
});

test('dates are stored in UTC and displayed in Liberian time', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config('app.display_timezone'))->toBe('Africa/Monrovia');
});

test('the central database connection works and is the testing database', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::scalar('select database()'))->toStartWith('alt_central_testing')
        ->and(DB::scalar('select version()'))->toStartWith('8.4');
});

test('redis answers a ping', function () {
    expect((bool) Redis::ping())->toBeTrue();
});

test('a queued job runs with the sync driver', function () {
    $marker = 'smoke-sync-'.Str::uuid();

    RecordsThatItRan::dispatch($marker)->onConnection('sync');

    expect(Redis::get($marker))->toBe('ran');
});

test('a queued job waits in redis until a worker runs it', function () {
    $marker = 'smoke-redis-'.Str::uuid();
    $queue = 'testing-'.Str::uuid();

    RecordsThatItRan::dispatch($marker)->onConnection('redis')->onQueue($queue);

    expect(Queue::connection('redis')->size($queue))->toBe(1)
        ->and((bool) Redis::exists($marker))->toBeFalse();

    Artisan::call('queue:work', ['connection' => 'redis', '--queue' => $queue, '--once' => true]);

    expect(Redis::get($marker))->toBe('ran')
        ->and(Queue::connection('redis')->size($queue))->toBe(0);
});
