---
name: monitoring-observability
description: "Configure monitoring and alerting for \u00a719.2.4 signals and application health."
---

# monitoring-observability

Covers: Monitoring. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Collect CPU, RAM, swap, disk/I/O, MySQL connections & slow queries & binlog health, Redis memory, queue depth/wait per queue, failed jobs, response time/error rate, tile container health, backup success/size/duration, certificate expiry, per-school DB size.
2. Alert thresholds: disk 70/85%, notification queue wait >5 min, CPU>70%/RAM>80% sustained, backup failure, cert <14 days.
3. Route alerts to AfroLandTech on-call contact list; test each alert.

## Checklist
- [ ] No public monitoring dashboards
- [ ] Logs rotated and bounded

## Quality bar
Each alert fired once in a drill with evidence.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
