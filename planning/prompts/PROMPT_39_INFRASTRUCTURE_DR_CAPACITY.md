# PROMPT 39 — Infrastructure, disaster recovery drills and capacity testing

## 1. Purpose
Prove operational readiness on the KVM 4 design:
- full backup coverage, including learning files and tile releases
- single-school and full-platform restore drills within the RTO and RPO targets
- monitoring of every §19.2.4 signal
- separation triggers wired to alerts
- k6 load tests that measure real capacity (no capacity claim without evidence)
- the 99.5% availability target measurement

## 2. Architecture sections to review
§9.6, §9.7, §19, §19.1, §19.2.1–§19.2.5, §19.3, §19.4, §23, §24.1, §10.11.13 (storage reserve), §10.11.14 (combined load test), D-36, D-37, D-63.

## 3. Implementation objectives
Recovery is proven by drills. Capacity is known from measurement. Monitoring catches every trigger.

## 4. Detailed tasks
1. **Backup coverage audit.** Central DB, every tenant DB, binlogs, file storage (documents, photos, signatures, learning materials, recordings if any), map tile releases, and configuration (excluding secrets, which are backed up separately and encrypted under key management). Confirm learning content is never only on the VPS (D-63).
2. **Drills.**
   - Monthly-style single random school restore: time it (≤ 4 h) and check point-in-time recovery data loss (≤ 1 h).
   - Full-platform restore onto a fresh VM or container set from off-server backups: ≤ 8 h.
   - File storage restore: ≤ 24 h RPO.
   - Record everything in `docs/evidence/dr/`.
   - Schedule the recurring drills (monthly and quarterly) in the runbook calendar.
3. **Monitoring completeness.** Every §19.2.4 signal is on dashboards with the Prompt 11 thresholds. Add separation-trigger alerts from §19.2.5:
   - CPU above 70% or RAM above 80% sustained for a week at peak
   - local files above 70% of their allocation
   - MySQL data above 70% of its allocation, or slow-query growth
   - notification queue wait above 5 minutes at peak
   - live-media triggers (Prompt 32)
   - map traffic affecting response time

   Disk alerts at 70% and 85%.
4. **Storage allocation.** Implement directory layout, quotas and monitoring matching §19.2.3 (OS and app 25 GB, MySQL 60 GB, backup staging 30 GB, maps 5 GB, documents and materials 50 GB, headroom ≥ 30 GB). These are initial planning numbers, revised from measurements.
5. **Load tests (k6; local or staging only).**
   - Scenarios:
     - morning attendance peak across N schools
     - grade entry burst
     - Print All report cards
     - bulk SMS queueing
     - PWA sync storm
     - billing run
     - aggregation run
     - public verification traffic
     - map browsing
     - the §10.11.14 combined test (SMS activity + PDFs + recordings + submissions + live session token issuing)
   - Measure p50/p95, error rates, queue waits, DB latency, CPU, RAM and I/O.
   - Compare against §24.1 (page under 3 s, server under 1 s for common tasks on 3G).
   - Report `docs/performance/capacity-<date>.md` with the environment spec. **Only measured statements**: no extrapolated school counts.
6. **Tuning.** PHP-FPM pool size, MySQL buffer pool and connections, Redis memory, queue worker counts per queue, OPcache, from the measurements. Record the changes as ADRs.
7. **Availability measurement.** Uptime monitoring with monthly availability calculation excluding announced maintenance windows (outside school hours). Internal report only; not an SLA (D-37).
8. **Scale playbooks.** Runbooks for each §19.2.5 action: upgrade the VPS, move queue workers, move files to object storage (storage abstraction config), move one school DB to another server via the tenant registry (rehearse with a local second MySQL), move tiles.

## 5. Required Claude Code agents
infrastructure-dr-engineer (lead), performance-engineer, devops-container-engineer, database-architect, security-engineer.

## 6. Required skills
backup-disaster-recovery, monitoring-observability, performance-testing, docker-compose-containers.

## 7. Required external tools
k6, the monitoring stack, backup tooling, a staging VPS if authorized.

## 8. Expected files and deliverables
DR evidence, capacity report, tuning ADRs, scale runbooks, alert configurations.

## 9. Database changes
None functional. Possible index additions from load findings.

## 10. Security requirements
- Load tests never target production or third parties.
- Restores go to isolated targets.
- Keys are handled per the runbook.

## 11. Tenant isolation requirements
A single-school restore doesn't touch other schools (checksums). Moving a school DB to another host keeps isolation (rerun the isolation suite against the moved tenant).

## 12. Automated tests
- Scripted drill verification.
- Alert firing tests per trigger.
- k6 thresholds as pass/fail where targets exist.
- Tenant move test.

## 13. Manual verification
An AfroLandTech operator performs one restore from the runbook without help from the engineer who wrote it.

## 14. Acceptance criteria
- AC1: Restore drills within RTO 4 h (school) and 8 h (platform), with DB data loss ≤ 1 h and files ≤ 24 h, evidenced.
- AC2: Every §19.2.4 signal is monitored and every §19.2.5 trigger alerts.
- AC3: Capacity measured and reported, with no unmeasured claims.
- AC4: Scale playbooks rehearsed (the tenant DB move at minimum).

## 15. Dependencies on previous prompts
11, 38 Passed.

## 16. Conditions before proceeding
A staging environment is strongly recommended (EV-20). Otherwise drills run on the local simulation and are repeated in Prompt 43.

## 17. Documentation updates
Runbooks, capacity report, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus drill timings and the capacity table.
