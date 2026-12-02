"""Alert rule unit tests (Prompt 11 AC3; INF-02 "alert tests"; ADR 0015).

Every alert in infra/monitoring/prometheus/rules/alerts.yml has a FIRING case (synthetic series above the threshold:
the alert must fire with exactly these labels) and a QUIET case (below the threshold: it must not fire). This file
generates a promtool test file; the expected annotations are read from the rules file itself, so a summary or runbook
change can never make a test pass vacuously. A rule without a case fails the run (coverage check).

Usage: python3 -I tests/monitoring/alert_cases.py RULES_FILE OUTPUT_FILE
"""

import json
import re
import sys

M = 60          # one minute, in seconds
H = 3600
D = 86400


def series(name, values, **labels):
    lab = ",".join(f'{k}="{v}"' for k, v in labels.items())
    return {"series": f"{name}{{{lab}}}" if lab else name, "values": values}


# alert -> list of (kind, interval, eval_time, input_series, expected label sets)
CASES = {
    "DiskUsageWarning": [
        ("firing", "1m", "15m", [series("node_filesystem_avail_bytes", "25x20", device="sda1", fstype="ext4", mountpoint="/"),
                                 series("node_filesystem_size_bytes", "100x20", device="sda1", fstype="ext4", mountpoint="/")],
         [{"severity": "warning", "device": "sda1", "fstype": "ext4", "mountpoint": "/"}]),
        ("quiet", "1m", "15m", [series("node_filesystem_avail_bytes", "40x20", device="sda1", fstype="ext4", mountpoint="/"),
                                series("node_filesystem_size_bytes", "100x20", device="sda1", fstype="ext4", mountpoint="/")], []),
    ],
    "DiskUsageCritical": [
        ("firing", "1m", "10m", [series("node_filesystem_avail_bytes", "10x20", device="sda1", fstype="ext4", mountpoint="/"),
                                 series("node_filesystem_size_bytes", "100x20", device="sda1", fstype="ext4", mountpoint="/")],
         [{"severity": "critical", "device": "sda1", "fstype": "ext4", "mountpoint": "/"}]),
        ("quiet", "1m", "10m", [series("node_filesystem_avail_bytes", "25x20", device="sda1", fstype="ext4", mountpoint="/"),
                                series("node_filesystem_size_bytes", "100x20", device="sda1", fstype="ext4", mountpoint="/")], []),
    ],
    "CpuHighSustained": [
        ("firing", "1m", "40m", [series("node_cpu_seconds_total", "0+12x45", cpu="0", mode="idle")], [{"severity": "warning"}]),
        ("quiet", "1m", "40m", [series("node_cpu_seconds_total", "0+30x45", cpu="0", mode="idle")], []),
    ],
    "MemoryHighSustained": [
        ("firing", "1m", "35m", [series("node_memory_MemAvailable_bytes", "10x40", instance="host"),
                                 series("node_memory_MemTotal_bytes", "100x40", instance="host")], [{"severity": "warning", "instance": "host"}]),
        ("quiet", "1m", "35m", [series("node_memory_MemAvailable_bytes", "30x40", instance="host"),
                                series("node_memory_MemTotal_bytes", "100x40", instance="host")], []),
    ],
    "SeparationTriggerCpuOrRam": [
        # One week plus two hours of 80% CPU (idle 0.2 s per second); school hours are weekdays 08-16 UTC.
        ("firing", "1m", "7d2h", [series("node_cpu_seconds_total", "0+12x10200", cpu="0", mode="idle")],
         [{"severity": "warning", "capacity": "separation-trigger"}]),
        ("quiet", "1m", "7d2h", [series("node_cpu_seconds_total", "0+30x10200", cpu="0", mode="idle")], []),
    ],
    "SwapInUse": [
        ("firing", "1m", "20m", [series("node_memory_SwapFree_bytes", "20x25", instance="host"),
                                 series("node_memory_SwapTotal_bytes", "100x25", instance="host")], [{"severity": "warning", "instance": "host"}]),
        ("quiet", "1m", "20m", [series("node_memory_SwapFree_bytes", "80x25", instance="host"),
                                series("node_memory_SwapTotal_bytes", "100x25", instance="host")], []),
    ],
    "DiskIoSaturated": [
        ("firing", "1m", "40m", [series("node_disk_io_time_seconds_total", "0+57x45", device="sda")], [{"severity": "warning", "device": "sda"}]),
        ("quiet", "1m", "40m", [series("node_disk_io_time_seconds_total", "0+30x45", device="sda")], []),
    ],
    "MysqlDown": [
        ("firing", "1m", "5m", [series("mysql_up", "0x10", job="mysql")], [{"severity": "critical", "job": "mysql"}]),
        ("quiet", "1m", "5m", [series("mysql_up", "1x10", job="mysql")], []),
    ],
    "MysqlConnectionsHigh": [
        ("firing", "1m", "15m", [series("mysql_global_status_threads_connected", "90x20", job="mysql"),
                                 series("mysql_global_variables_max_connections", "100x20", job="mysql")], [{"severity": "warning", "job": "mysql"}]),
        ("quiet", "1m", "15m", [series("mysql_global_status_threads_connected", "50x20", job="mysql"),
                                series("mysql_global_variables_max_connections", "100x20", job="mysql")], []),
    ],
    "MysqlSlowQueriesGrowing": [
        ("firing", "1m", "150m", [series("mysql_global_status_slow_queries", "0+1x160", job="mysql")], [{"severity": "warning", "job": "mysql"}]),
        ("quiet", "1m", "150m", [series("mysql_global_status_slow_queries", "0+0.1x160", job="mysql")], []),
    ],
    "MysqlBinlogDisabled": [
        ("firing", "1m", "10m", [series("mysql_global_variables_log_bin", "0x15", job="mysql")], [{"severity": "critical", "job": "mysql"}]),
        ("quiet", "1m", "10m", [series("mysql_global_variables_log_bin", "1x15", job="mysql")], []),
    ],
    "SeparationTriggerMysqlData": [
        ("firing", "5m", "70m", [series("alt_database_size_bytes", "30e9x20", database="alt_tenant_a"),
                                 series("alt_database_size_bytes", "15e9x20", database="alt_tenant_b")],
         [{"severity": "warning", "capacity": "separation-trigger"}]),
        ("quiet", "5m", "70m", [series("alt_database_size_bytes", "20e9x20", database="alt_tenant_a"),
                                series("alt_database_size_bytes", "15e9x20", database="alt_tenant_b")], []),
    ],
    "RedisDown": [
        ("firing", "1m", "5m", [series("redis_up", "0x10", job="redis")], [{"severity": "critical", "job": "redis"}]),
        ("quiet", "1m", "5m", [series("redis_up", "1x10", job="redis")], []),
    ],
    "RedisMemoryHigh": [
        ("firing", "1m", "15m", [series("redis_memory_used_bytes", "90x20", job="redis"),
                                 series("redis_memory_max_bytes", "100x20", job="redis")], [{"severity": "warning", "job": "redis"}]),
        # maxmemory not set: never fires, whatever the use.
        ("quiet", "1m", "15m", [series("redis_memory_used_bytes", "90x20", job="redis"),
                                series("redis_memory_max_bytes", "0x20", job="redis")], []),
    ],
    "NotificationQueueWaitHigh": [
        ("firing", "1m", "5m", [series("alt_queue_oldest_wait_seconds", "400x10", queue="notifications")],
         [{"severity": "critical", "capacity": "separation-trigger", "queue": "notifications"}]),
        ("quiet", "1m", "5m", [series("alt_queue_oldest_wait_seconds", "200x10", queue="notifications"),
                               series("alt_queue_oldest_wait_seconds", "400x10", queue="reports")], []),
    ],
    "QueueWaitHigh": [
        ("firing", "1m", "15m", [series("alt_queue_oldest_wait_seconds", "1000x20", queue="reports")], [{"severity": "warning", "queue": "reports"}]),
        ("quiet", "1m", "15m", [series("alt_queue_oldest_wait_seconds", "500x20", queue="reports")], []),
    ],
    "FailedJobsIncreasing": [
        ("firing", "1m", "15m", [series("alt_failed_jobs", "0x10 1x10")], [{"severity": "warning"}]),
        ("quiet", "1m", "35m", [series("alt_failed_jobs", "3x40")], []),
    ],
    "HighErrorRate": [
        ("firing", "1m", "25m", [series("alt_http_requests_total", "0+10x30", status="5xx"),
                                 series("alt_http_requests_total", "0+90x30", status="2xx")], [{"severity": "critical"}]),
        ("quiet", "1m", "25m", [series("alt_http_requests_total", "0+1x30", status="5xx"),
                                series("alt_http_requests_total", "0+99x30", status="2xx")], []),
    ],
    "SlowResponses": [
        ("firing", "1m", "35m", [series("alt_http_request_duration_seconds_bucket", "0+10x40", le="1"),
                                 series("alt_http_request_duration_seconds_bucket", "0+100x40", le="2"),
                                 series("alt_http_request_duration_seconds_bucket", "0+100x40", le="+Inf")], [{"severity": "warning"}]),
        ("quiet", "1m", "35m", [series("alt_http_request_duration_seconds_bucket", "0+90x40", le="1"),
                                series("alt_http_request_duration_seconds_bucket", "0+100x40", le="2"),
                                series("alt_http_request_duration_seconds_bucket", "0+100x40", le="+Inf")], []),
    ],
    "AppUnavailable": [
        ("firing", "1m", "5m", [series("probe_success", "0x10", job="blackbox-http", instance="http://web:8080/up")],
         [{"severity": "critical", "job": "blackbox-http", "instance": "http://web:8080/up"}]),
        ("quiet", "1m", "5m", [series("probe_success", "1x10", job="blackbox-http", instance="http://web:8080/up")], []),
    ],
    "AppMetricsStale": [
        ("firing", "1m", "15m", [series("alt_app_metrics_timestamp_seconds", "0x20")], [{"severity": "warning"}]),
        ("quiet", "1m", "15m", [series("alt_app_metrics_timestamp_seconds", "0+60x20")], []),
    ],
    "CertificateExpiringSoon": [
        ("firing", "1m", "2m", [series("probe_ssl_earliest_cert_expiry", f"{10 * D}x5", job="blackbox-tls", instance="app.example:443")],
         [{"severity": "warning", "job": "blackbox-tls", "instance": "app.example:443"}]),
        ("quiet", "1m", "2m", [series("probe_ssl_earliest_cert_expiry", f"{30 * D}x5", job="blackbox-tls", instance="app.example:443")], []),
    ],
    "TileServiceUnhealthy": [
        ("firing", "1m", "10m", [series("probe_success", "0x15", job="blackbox-tiles", instance="http://tiles:8080/health")],
         [{"severity": "warning", "job": "blackbox-tiles", "instance": "http://tiles:8080/health"}]),
        ("quiet", "1m", "10m", [series("probe_success", "1x15", job="blackbox-tiles", instance="http://tiles:8080/health")], []),
    ],
    "SeparationTriggerLocalFiles": [
        ("firing", "5m", "70m", [series("alt_backup_last_size_bytes", "40e9x20", kind="files")],
         [{"severity": "warning", "capacity": "separation-trigger", "kind": "files"}]),
        ("quiet", "5m", "70m", [series("alt_backup_last_size_bytes", "30e9x20", kind="files")], []),
    ],
    "ExporterDown": [
        ("firing", "1m", "10m", [series("up", "0x15", job="redis", instance="redis-exporter:9121")],
         [{"severity": "warning", "job": "redis", "instance": "redis-exporter:9121"}]),
        ("quiet", "1m", "10m", [series("up", "1x15", job="redis", instance="redis-exporter:9121")], []),
    ],
    "BackupFailed": [
        ("firing", "1m", "1m", [series("alt_backup_last_run_success", "0x5", kind="tenant", database="alt_tenant_demo1")],
         [{"severity": "critical", "kind": "tenant", "database": "alt_tenant_demo1"}]),
        ("quiet", "1m", "1m", [series("alt_backup_last_run_success", "1x5", kind="tenant", database="alt_tenant_demo1")], []),
    ],
    "BackupMissing": [
        ("firing", "1h", "27h", [series("alt_backup_last_success_timestamp_seconds", "0x30", kind="tenant", database="alt_tenant_demo1")],
         [{"severity": "critical", "kind": "tenant", "database": "alt_tenant_demo1"}]),
        # Backed up 2 hours after the start: 25 hours old at the evaluation, and binlog runs never count here.
        ("quiet", "1h", "27h", [series("alt_backup_last_success_timestamp_seconds", f"{2 * H}x30", kind="tenant", database="alt_tenant_demo1"),
                                series("alt_backup_last_success_timestamp_seconds", "0x30", kind="binlog")], []),
    ],
    "BinlogShippingStale": [
        ("firing", "1m", "40m", [series("alt_backup_last_success_timestamp_seconds", "0x45", kind="binlog")],
         [{"severity": "critical", "kind": "binlog"}]),
        ("quiet", "1m", "40m", [series("alt_backup_last_success_timestamp_seconds", "1500x45", kind="binlog")], []),
    ],
    "BackupAgentDown": [
        ("firing", "1m", "25m", [series("alt_backup_agent_heartbeat_timestamp_seconds", "0x30")], [{"severity": "critical"}]),
        # The heartbeat metric missing altogether also fires (absent()).
        ("firing", "1m", "10m", [series("some_other_metric", "1x15")], [{"severity": "critical"}]),
        ("quiet", "1m", "25m", [series("alt_backup_agent_heartbeat_timestamp_seconds", "0+60x30")], []),
    ],
    "BackupAgentError": [
        ("firing", "1m", "15m", [series("alt_backup_agent_error_timestamp_seconds", "0+60x20")], [{"severity": "warning"}]),
        ("quiet", "1m", "20m", [series("alt_backup_agent_error_timestamp_seconds", "0x25")], []),
    ],
    "RestoreTestOverdue": [
        ("firing", "1h", "36d", [series("alt_restore_last_verified_timestamp_seconds", "0x900")], [{"severity": "warning"}]),
        ("quiet", "1h", "36d", [series("alt_restore_last_verified_timestamp_seconds", f"{10 * D}x900")], []),
    ],
    "Watchdog": [
        ("firing", "1m", "1m", [series("some_metric", "1x5")], [{"severity": "none"}]),
    ],
}


def rules(path):
    """alert name -> {"summary": ..., "runbook": ...} read with a strict pattern from the rules file."""
    text = open(path, encoding="utf-8").read()
    out = {}
    for m in re.finditer(r'- alert: (\w+).*?\n(?:(?!- alert:).*\n)*?\s*annotations: \{ (.*?) \}\n', text):
        ann = dict(re.findall(r'(\w+): ("(?:[^"\\]|\\.)*"|[^,}]+)', m.group(2)))
        out[m.group(1)] = {k: (json.loads(v) if v.startswith('"') else v.strip()) for k, v in ann.items()}
    return out


def main(rules_path, out_path):
    annotations = rules(rules_path)
    missing = sorted(set(annotations) - set(CASES))
    unknown = sorted(set(CASES) - set(annotations))
    if missing or unknown:
        sys.exit(f"alert test coverage: no case for {missing}; cases for unknown alerts {unknown}")
    tests = []
    for alert, cases in CASES.items():
        kinds = {c[0] for c in cases}
        if alert != "Watchdog" and kinds != {"firing", "quiet"}:
            sys.exit(f"{alert} needs a firing and a quiet case")
        for kind, interval, at, inputs, expected in cases:
            tests.append({
                "name": f"{alert} {kind}",
                "interval": interval,
                "input_series": inputs,
                "alert_rule_test": [{"eval_time": at, "alertname": alert,
                                     "exp_alerts": [{"exp_labels": e, "exp_annotations": annotations[alert]} for e in expected]}],
            })
    with open(out_path, "w", encoding="utf-8") as f:
        json.dump({"rule_files": ["alerts.yml"], "evaluation_interval": "1m", "tests": tests}, f, indent=1)
    print(f"{len(annotations)} alerts, {len(tests)} cases")


if __name__ == "__main__":
    main(sys.argv[1], sys.argv[2])
