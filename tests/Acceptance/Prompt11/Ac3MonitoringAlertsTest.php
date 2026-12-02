<?php

declare(strict_types=1);

// Prompt 11 AC3 (INF-02, §19.2.4, §19.2.5): "Monitoring and alerts cover the §19.2.4 signals, and each alert has been
// tested." Every alert has a firing and a quiet promtool case (tests/monitoring/run.sh, make monitoring-test) and the
// live drill proves the path to the receiver (tests/monitoring/drill.sh, make monitoring-drill). This test pins the
// coverage: each §19.2.4 signal maps to a collected metric and an alert, the Prompt 11 thresholds are those in the
// rules, every alert has a test case, and nothing is published.

function p11File(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
}

test('every §19.2.4 signal is collected and alerted', function (string $signal, string $metric, string $alert) {
    $rules = p11File('infra/monitoring/prometheus/rules/alerts.yml');

    expect($rules)->toContain("- alert: {$alert}")->toContain($metric);
})->with([
    ['CPU', 'node_cpu_seconds_total', 'CpuHighSustained'],
    ['RAM', 'node_memory_MemAvailable_bytes', 'MemoryHighSustained'],
    ['swap', 'node_memory_SwapFree_bytes', 'SwapInUse'],
    ['disk use', 'node_filesystem_avail_bytes', 'DiskUsageWarning'],
    ['disk I/O', 'node_disk_io_time_seconds_total', 'DiskIoSaturated'],
    ['MySQL connections', 'mysql_global_status_threads_connected', 'MysqlConnectionsHigh'],
    ['slow queries', 'mysql_global_status_slow_queries', 'MysqlSlowQueriesGrowing'],
    ['binlog health', 'mysql_global_variables_log_bin', 'MysqlBinlogDisabled'],
    ['binlog shipping', 'alt_backup_last_success_timestamp_seconds{kind="binlog"}', 'BinlogShippingStale'],
    ['Redis memory', 'redis_memory_used_bytes', 'RedisMemoryHigh'],
    ['queue depth and wait per queue', 'alt_queue_oldest_wait_seconds', 'QueueWaitHigh'],
    ['failed jobs', 'alt_failed_jobs', 'FailedJobsIncreasing'],
    ['response time', 'alt_http_request_duration_seconds_bucket', 'SlowResponses'],
    ['error rate', 'alt_http_requests_total{status="5xx"}', 'HighErrorRate'],
    ['tile container health', 'probe_success{job="blackbox-tiles"}', 'TileServiceUnhealthy'],
    ['backup success', 'alt_backup_last_run_success', 'BackupFailed'],
    ['backup size', 'alt_backup_last_size_bytes', 'SeparationTriggerLocalFiles'],
    ['certificate expiry', 'probe_ssl_earliest_cert_expiry', 'CertificateExpiringSoon'],
    ['per-school database size', 'alt_database_size_bytes', 'SeparationTriggerMysqlData'],
]);

test('the Prompt 11 thresholds are the ones in the rules', function () {
    expect(p11File('infra/monitoring/prometheus/rules/alerts.yml'))
        ->toContain('> 0.70', '> 0.85')                                            // disk 70% / 85%
        ->toContain('alt_queue_oldest_wait_seconds{queue="notifications"} > 300')  // notification wait > 5 min
        ->toContain('alt:cpu_utilisation:ratio > 0.70')                            // CPU > 70% sustained
        ->toContain('alt:memory_utilisation:ratio > 0.80')                         // RAM > 80% sustained
        ->toContain('alt_backup_last_run_success == 0')                            // backup failure
        ->toContain('probe_ssl_earliest_cert_expiry - time() < 14 * 86400');       // certificate < 14 days
});

test('every alert has a unit test case', function () {
    preg_match_all('/- alert: (\w+)/', p11File('infra/monitoring/prometheus/rules/alerts.yml'), $alerts);
    $cases = p11File('tests/monitoring/alert_cases.py');

    expect(count($alerts[1]))->toBeGreaterThanOrEqual(30);
    foreach ($alerts[1] as $alert) {
        expect($cases)->toContain("\"{$alert}\": [");
    }
});

test('no monitoring component is published on a host port and the application has no metrics route', function () {
    $uris = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri());

    expect(p11File('compose.monitoring.yaml'))->not->toContain('ports:')
        ->and($uris->filter(fn ($u) => str_contains($u, 'metrics'))->values()->all())->toBe([]);
});
