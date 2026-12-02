<?php

declare(strict_types=1);

namespace App\Modules\Monitoring;

use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Application signals for §19.2.4 (INF-02; ADR 0015), rendered in the Prometheus text format: queue depth and the
 * wait of the oldest job per queue, failed jobs, and request count, error rate and duration. Values only: no school,
 * person or request detail is ever a label.
 */
final class AppMetrics
{
    public const HTTP_KEY = 'alt:metrics:http';

    public function __construct(private readonly Redis $redis, private readonly DatabaseManager $db) {}

    public function render(): string
    {
        $lines = [];
        $this->queues($lines);
        $this->failedJobs($lines);
        $this->http($lines);
        $lines[] = '# HELP alt_app_metrics_timestamp_seconds When the application last wrote these metrics.';
        $lines[] = '# TYPE alt_app_metrics_timestamp_seconds gauge';
        $lines[] = 'alt_app_metrics_timestamp_seconds '.time();

        return implode("\n", $lines)."\n";
    }

    /** @param list<string> $lines */
    private function queues(array &$lines): void
    {
        $redis = $this->redis->connection((string) config('queue.connections.redis.connection', 'default'));
        $lines[] = '# HELP alt_queue_depth Jobs waiting in each queue (ready, delayed, reserved).';
        $lines[] = '# TYPE alt_queue_depth gauge';
        $wait = ['# HELP alt_queue_oldest_wait_seconds Age of the oldest ready job in each queue (queue wait).', '# TYPE alt_queue_oldest_wait_seconds gauge'];

        foreach ((array) config('alt.monitoring.queues') as $queue) {
            $key = 'queues:'.$queue;
            $lines[] = sprintf('alt_queue_depth{queue="%s",state="ready"} %d', $queue, (int) $redis->llen($key));
            $lines[] = sprintf('alt_queue_depth{queue="%s",state="delayed"} %d', $queue, (int) $redis->zcard($key.':delayed'));
            $lines[] = sprintf('alt_queue_depth{queue="%s",state="reserved"} %d', $queue, (int) $redis->zcard($key.':reserved'));
            $head = $redis->lindex($key, 0);
            $created = is_string($head) ? (json_decode($head, true)['createdAt'] ?? null) : null;
            $wait[] = sprintf('alt_queue_oldest_wait_seconds{queue="%s"} %d', $queue, is_int($created) ? max(0, time() - $created) : 0);
        }

        array_push($lines, ...$wait);
    }

    /** @param list<string> $lines */
    private function failedJobs(array &$lines): void
    {
        $lines[] = '# HELP alt_failed_jobs Failed jobs kept for investigation (7 days, Prompt 05).';
        $lines[] = '# TYPE alt_failed_jobs gauge';
        $lines[] = 'alt_failed_jobs '.(int) $this->db->connection('central')->table('failed_jobs')->count();
    }

    /** @param list<string> $lines */
    private function http(array &$lines): void
    {
        try {
            /** @var array<string, string> $h */
            $h = (array) $this->redis->connection()->hgetall(self::HTTP_KEY);
        } catch (Throwable) {
            $h = [];
        }

        $lines[] = '# HELP alt_http_requests_total Requests handled, by status class.';
        $lines[] = '# TYPE alt_http_requests_total counter';
        foreach (['2xx', '3xx', '4xx', '5xx'] as $class) {
            $lines[] = sprintf('alt_http_requests_total{status="%s"} %d', $class, (int) ($h['status:'.$class] ?? 0));
        }

        $lines[] = '# HELP alt_http_request_duration_seconds Server time per request.';
        $lines[] = '# TYPE alt_http_request_duration_seconds histogram';
        foreach ((array) config('alt.monitoring.http_buckets') as $le) {
            $lines[] = sprintf('alt_http_request_duration_seconds_bucket{le="%s"} %d', $le, (int) ($h['le:'.$le] ?? 0));
        }
        $lines[] = sprintf('alt_http_request_duration_seconds_bucket{le="+Inf"} %d', (int) ($h['count'] ?? 0));
        $lines[] = sprintf('alt_http_request_duration_seconds_sum %.3f', ((int) ($h['sum_ms'] ?? 0)) / 1000);
        $lines[] = sprintf('alt_http_request_duration_seconds_count %d', (int) ($h['count'] ?? 0));
    }
}
