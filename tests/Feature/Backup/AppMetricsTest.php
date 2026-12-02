<?php

declare(strict_types=1);

use App\Modules\Monitoring\AppMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;

// Prompt 11 (INF-02, §19.2.4; ADR 0015): the application signals written for node-exporter: queue depth and wait,
// failed jobs, request count, error rate and duration. No HTTP metrics endpoint exists.

uses(RefreshDatabase::class);

beforeEach(function () {
    Redis::connection()->del('queues:reports', AppMetrics::HTTP_KEY);
});

afterEach(function () {
    Redis::connection()->del('queues:reports', AppMetrics::HTTP_KEY);
});

test('queue depth and the wait of the oldest job are reported per queue', function () {
    Redis::connection()->rpush('queues:reports', json_encode(['uuid' => 'a', 'createdAt' => time() - 400]));
    Redis::connection()->rpush('queues:reports', json_encode(['uuid' => 'b', 'createdAt' => time() - 10]));

    $text = app(AppMetrics::class)->render();

    expect($text)->toContain('alt_queue_depth{queue="reports",state="ready"} 2')
        ->and($text)->toContain('alt_queue_depth{queue="notifications",state="ready"} 0')
        ->and($text)->toContain('alt_queue_oldest_wait_seconds{queue="notifications"} 0');
    preg_match('/alt_queue_oldest_wait_seconds\{queue="reports"\} (\d+)/', $text, $m);
    expect((int) $m[1])->toBeGreaterThanOrEqual(400)->toBeLessThan(460);
});

test('requests are counted by status class and duration, with no person or school in any label', function () {
    $this->get('/up')->assertOk();
    $this->get('/this-page-does-not-exist')->assertNotFound();
    app()->terminate();

    $text = app(AppMetrics::class)->render();

    expect($text)->toMatch('/alt_http_requests_total\{status="2xx"\} [1-9]/')
        ->and($text)->toMatch('/alt_http_requests_total\{status="4xx"\} [1-9]/')
        ->and($text)->toMatch('/alt_http_request_duration_seconds_count [1-9]/')
        ->and($text)->toContain('alt_failed_jobs 0')
        ->and($text)->not->toMatch('/tenant|school|user|email/i');
});

test('monitoring:write-metrics writes the textfile atomically', function () {
    $dir = storage_path('framework/testing/metrics-'.bin2hex(random_bytes(3)));
    config(['alt.monitoring.textfile_dir' => $dir]);

    $this->artisan('monitoring:write-metrics')->assertSuccessful();

    expect(file_get_contents($dir.'/alt_app.prom'))->toContain('alt_app_metrics_timestamp_seconds')
        ->and(glob($dir.'/.alt_app.prom.*'))->toBe([]);
    array_map('unlink', glob($dir.'/*'));
    rmdir($dir);
});

test('a monitoring failure never breaks a request', function () {
    config(['database.redis.default.port' => 1]);
    Redis::purge();

    $this->get('/up')->assertOk();
    expect(fn () => app()->terminate())->not->toThrow(Throwable::class);
});
