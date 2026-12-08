# Runbook — Monitoring alerts (Prompt 11, ADR 0015)

Audience: AfroLandTech platform operators. INF-01, INF-02, INF-03; §19.2.4, §19.2.5. Rules:
`infra/monitoring/prometheus/rules/alerts.yml` (every alert has a firing and a quiet test: `make monitoring-test`).
Nothing is published: on the host use `ssh -L 9090:127.0.0.1:9090 -L 9093:127.0.0.1:9093 <admin>@<host>`; locally
`make monitoring-up` and `make monitoring-alerts`.

The thresholds are alert levels, refined from measurements; none is a capacity claim (§19.2.4).

## disk
DiskUsageWarning (70 %), DiskUsageCritical (85 %), DiskIoSaturated. Find the largest consumers (`du -xh --max-depth=2 /`),
check the §19.2.3 allocation (MySQL ~60 GB, staging ~30 GB, documents ~50 GB), clean local backup staging
(`/srv/sms20/backup-staging`), old logs. Persistent growth → separation trigger review.

## cpu-ram
CpuHighSustained (70 % for 30 min), MemoryHighSustained (80 %), SwapInUse. Check `top`, PHP-FPM children, queue
workers, MySQL. If it is the peak-school-hours pattern, see separation triggers.

## separation-triggers
SeparationTriggerCpuOrRam, SeparationTriggerMysqlData, SeparationTriggerLocalFiles, NotificationQueueWaitHigh
(label `capacity=separation-trigger`): §19.2.5 actions — profile and optimize, then upgrade the VPS or move queue
workers; move the largest school databases to another server via the tenant registry; move files to object storage;
separate queue server. A capacity review happens before any large onboarding batch.

## mysql
MysqlDown, MysqlConnectionsHigh, MysqlSlowQueriesGrowing (slow log `/var/log/mysql/slow.log`), MysqlBinlogDisabled
(critical: point-in-time recovery impossible — restore `log_bin`).

## redis
RedisDown (queues and cache stop), RedisMemoryHigh (80 % of `maxmemory`; with `noeviction` writes will fail at 100 %).

## queues
NotificationQueueWaitHigh (> 5 min), QueueWaitHigh, FailedJobsIncreasing, AppMetricsStale. Check `supervisorctl status`,
`php artisan queue:failed`, the scheduler log.

## application
AppUnavailable (D-37 availability), HighErrorRate (> 5 % 5xx; error references in the log), SlowResponses (median > 1 s),
TileServiceUnhealthy (map list view stays available; diagnosis, recreation and rollback: `docs/runbooks/maps.md` §8).

## tls
CertificateExpiringSoon (< 14 days): `certbot renew`; check the certbot timer.

## backups
BackupFailed, BackupMissing (26 h), BinlogShippingStale (30 min: RPO at risk), BackupAgentDown, BackupAgentError (the agent
could not record or report: database unreachable or a query failed), RestoreTestOverdue
(35 days). See docs/runbooks/backup-and-restore.md.

## monitoring
ExporterDown. The **Watchdog** alert is always firing: its daily e-mail proves the alert path works. If it stops
arriving, monitoring itself is broken — check Prometheus and Alertmanager first.
