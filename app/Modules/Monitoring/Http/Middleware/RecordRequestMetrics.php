<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Middleware;

use App\Modules\Monitoring\AppMetrics;
use Closure;
use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Http\Request;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts every response by status class and server time (§19.2.4 "application response time and error rate").
 * The counters are written after the response is sent (terminate) and a monitoring failure never affects a request.
 */
final class RecordRequestMetrics
{
    public function __construct(private readonly Redis $redis) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('alt.monitoring.record_requests')) {
            return;
        }

        $start = defined('LARAVEL_START') ? (float) LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $seconds = max(0.0, microtime(true) - $start);
        $class = intdiv($response->getStatusCode(), 100).'xx';

        try {
            /** @var PhpRedisConnection $connection */
            $connection = $this->redis->connection();
            $connection->pipeline(function ($pipe) use ($class, $seconds) {
                $pipe->hincrby(AppMetrics::HTTP_KEY, 'status:'.$class, 1);
                $pipe->hincrby(AppMetrics::HTTP_KEY, 'count', 1);
                $pipe->hincrby(AppMetrics::HTTP_KEY, 'sum_ms', (int) round($seconds * 1000));
                foreach ((array) config('alt.monitoring.http_buckets') as $le) {
                    if ($seconds <= (float) $le) {
                        $pipe->hincrby(AppMetrics::HTTP_KEY, 'le:'.$le, 1);
                    }
                }
            });
        } catch (Throwable) {
            // Monitoring never breaks a request.
        }
    }
}
