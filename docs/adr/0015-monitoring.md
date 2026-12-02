# ADR 0015 — Monitoring and alerting stack

- Status: Proposed (Prompt 11). Reviews: docs/reviews/prompt-11-code-review.md, docs/reviews/prompt-11-security-review.md.
- Every choice the document does not fix is marked **[IMPL-REC]**.
- **Type:** implementation recommendation. It changes no confirmed decision. It implements §19.2.4 (signals), §19.2.5 (separation triggers), §19.2.3 (disk alerts 70/85 %), §24.1 (observability) and D-37 (availability target, INF-03).
- **Numbering:** Prompt 11 names it "0013-monitoring"; 0013 was used by Prompt 10, so it is 0015.
- **Date:** 2 December 2026 (Prompt 11).
- Requirements: INF-01 (monitoring agent), INF-02, INF-03, BAK-01 (backup success, size, duration), OPS-02.

## Decisions

| # | Choice | Reason |
|---|---|---|
| M1 | **[IMPL-REC]** Prometheus 3 + Alertmanager + node-exporter + mysqld-exporter + redis-exporter + blackbox-exporter. Locally pinned containers (`compose.monitoring.yaml`); on the KVM 4 host the Ubuntu packages, configured from the same files | Lightweight (a few hundred MB of RAM on KVM 4), rule logic unit-testable with `promtool`, no SaaS dependency. Netdata is heavier and harder to test; Uptime Kuma is kept as an option for the off-server check (M7) |
| M2 | **[IMPL-REC]** Application and backup signals are written as **Prometheus textfiles** read by node-exporter: the backup agent writes `alt_backup.prom` (last result, time, size, duration per database and kind; newest shipped binlog event; per-school database size; last verified restore; agent heartbeat); the scheduler runs `monitoring:write-metrics` every minute (queue depth and oldest-job wait per queue, failed jobs, request count by status class, request duration histogram) | No HTTP metrics endpoint exists at all ("no public monitoring endpoints"); backup signals do not depend on the application being healthy |
| M3 | Request metrics: middleware `RecordRequestMetrics` adds counters in Redis after the response is sent; a Redis failure never affects the request; labels are only the status class and duration bucket (no school, user or path) | §19.2.4 response time and error rate; privacy |
| M4 | Thresholds from the document or Prompt 11 are used as given (disk 70/85 %, CPU 70 %, RAM 80 %, notification wait 5 min, backup failure, certificate < 14 days, §19.2.5 separation triggers). All others are **[IMPL-REC]** and marked "rec" in `alerts.yml`: "sustained" = 30 min; MySQL connections > 80 %; > 20 slow queries per hour; error rate > 5 %; median response > 1 s (§24.1 "typical"); binlog not shipped for 30 min; no backup for 26 h; no verified restore for 35 days (§19.3 monthly); peak school hours = weekdays 08:00–16:00 UTC (Q-120) | No invented capacity figure: every threshold is an alert level, refined from measurements (§19.2.4) |
| M5 | Every alert has a firing and a quiet unit test generated from `tests/monitoring/alert_cases.py` and run with `promtool test rules`; the expected annotations are read from the rules file; a rule without a case fails the run. A live drill (`make monitoring-drill`) proves the path exporter → Prometheus → Alertmanager → receiver for Watchdog, BackupFailed and NotificationQueueWaitHigh | Prompt 11 §12 "alert rules fire in a drill", AC3 "each alert has been tested" |
| M6 | Nothing is published: no host ports in `compose.monitoring.yaml`; on the host every component listens on 127.0.0.1 and UFW opens only 22/80/443. Operators use an SSH tunnel | Prompt 11 §10 "no public monitoring endpoints" |
| M7 | **[IMPL-REC]** Off-server alerting where possible (§19.2.2): the always-firing Watchdog alert is e-mailed daily; its absence is the dead-man signal. An external uptime check of `/up` from outside the VPS is recommended once AfroLandTech chooses where it runs (EV-20) | A monitor on the same host cannot report the host's own death |
| M8 | Tile container health and latency: the probe job and alert exist; targets are added when Prompt 14 enables the tile service | Prompt 11 task 6 "(later)" |
| M9 | Alert recipients and the mail relay are chosen by AfroLandTech (EV-20). Locally alerts go to Mailpit | Never invent contacts |
