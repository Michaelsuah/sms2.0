# PROMPT 11 — Backup, restore, monitoring and KVM 4 provisioning baseline (Phase 0 exit)

## 1. Purpose
Establish backup and recovery and monitoring as foundations (§29.A.6), prepare the Hostinger KVM 4 provisioning runbook, and pass the Phase 0 exit gate: test school provisioned, isolation tests failing as expected, and a restore test passing.

## 2. Architecture sections to review
§9.6, §19 (intro and confirmed decisions), §19.1 (export pipeline used by backups), §19.2–§19.2.5, §19.3, §19.4, §24.1 (recoverability, observability), §27 Phase 0 (provisioning and restore test), D-05, D-36, D-37.

## 3. Implementation objectives
- Automated, encrypted, per-database backups (central DB plus each school), with binlog shipping and an off-server copy.
- A tested single-school restore within the RTO.
- A monitoring stack that alerts on the §19.2.4 signals.
- A complete, reviewed KVM 4 provisioning runbook and scripts. They are run against a real VPS only with authorization.

## 4. Detailed tasks
1. **ADR `0012-backup-tooling`.** Recommend `mysqldump --single-transaction` per database plus `mysqlbinlog --read-from-remote-server --raw --stop-never`, with 15-minute shipping, plus restic (or borg) for encryption and the off-server repository. Keys are stored outside the repository and outside the backups (§18.5).
2. **Backup jobs.** Run as a platform artisan command or host script, scheduled:
   - Nightly full logical backup of `alt_central` and every tenant DB, iterating the tenant registry.
   - Binlogs shipped every 15 minutes.
   - File storage: nightly incremental, weekly full.
   - Retention: 14 daily, 8 weekly, 12 monthly.
   - A central backup before every deployment that changes structure.
   - Record each run (DB, size, duration, checksum, status) in central `backup_runs`.
   - Frequency, retention and storage destination are operational configuration, never hard-coded in application logic (§19 "Operational configuration"). The values above are the §19.3 initial targets.
   - A tenant-level backup reuses the **tenant export pipeline** (Prompt 13 adds the UI and approvals; build the pipeline core here). No manual export trigger is exposed until Prompt 13 adds the two-person approval (D-45); only scheduled runs exist in this prompt.
3. **Encryption and off-server copy.** Encrypt before data leaves the host. Locally, use a second container or volume to simulate the "separate provider". In production the destination is chosen by AfroLandTech (EV-20).
4. **Restore procedures.**
   - `backup:restore-tenant {tenant} {point-in-time?}` restores into an **isolated** database or container, never over the live one, unless the runbook's authorized restore step is followed.
   - Verification: row counts and checksums of key tables, an application smoke login against the restored DB, and timing.
   - Full-platform restore runbook for a replacement VPS.
5. **Restore drill.** Run a single-school restore drill locally or in staging and record the timing against the 4-hour RTO and the data-loss window against the 1-hour RPO. Evidence goes in `docs/evidence/dr/`.
6. **Monitoring (ADR `0013-monitoring`).**
   - Recommend a lightweight stack that fits KVM 4, for example Netdata or node-exporter, Prometheus and Alertmanager, Uptime Kuma, and Laravel health checks.
   - Monitor CPU, RAM, swap, disk use and I/O, MySQL (connections, slow queries, binlog health), Redis memory, queue depth and wait per queue, failed jobs, response time and error rate, tile container health (later), backup success, size and duration, certificate expiry, and per-school DB size.
   - Alerts: disk 70%/85%; notification queue wait > 5 min; CPU > 70% or RAM > 80% sustained; backup failure; certificate < 14 days.
   - No public dashboards.
7. **KVM 4 provisioning runbook** (`infra/kvm4/` + `docs/runbooks/kvm4-provisioning.md`):
   - Ubuntu hardening: users, SSH keys only, UFW 22/80/443, fail2ban, unattended security updates.
   - Nginx + TLS (certbot), PHP-FPM, MySQL 8.4 tuned from measurements (buffer pool sizing placeholder), Redis bound to localhost.
   - Supervisor programs per queue: notifications, sync, billing, aggregation, reports, default.
   - Scheduler cron, log rotation, the monitoring agent, backup timers.
   - Storage allocation directories matching §19.2.3.
   - A note that live media **never** runs on this host (D-54).
   - Scripts are idempotent shell or Ansible (choose by ADR). They **must refuse to run** without an authorization record (the hook also blocks).
8. **Staging (optional).** If AfroLandTech provides a staging VPS **and** a written authorization record, run the runbook there and repeat the restore drill. Otherwise use the local Docker simulation and record the deferral (production provisioning happens in Prompt 43).
9. **Phase 0 exit gate.** Run the combined evidence: provisioning a test school (Prompt 05), the isolation suite, the restore drill, MFA enforcement, feature-state tests. Write `docs/evidence/PHASE_0_EXIT.md`. chief-architect signs off.

## 5. Required Claude Code agents
infrastructure-dr-engineer (lead), devops-container-engineer, security-engineer, chief-architect (Phase 0 sign-off).

## 6. Required skills
backup-disaster-recovery, monitoring-observability, production-deployment (runbook only), docker-compose-containers.

## 7. Required external tools
mysqldump/mysqlbinlog, restic or borg, the monitoring stack, certbot (runbook), UFW and fail2ban (runbook), Supervisor (runbook).

## 8. Expected files and deliverables
`app/Modules/Backup/**` or `infra/backup/**`, artisan commands, `infra/kvm4/**`, runbooks (provisioning, backup, restore single school, restore full platform), ADRs 0012/0013, `docs/evidence/dr/*`, `docs/evidence/PHASE_0_EXIT.md`.

## 9. Database changes
Central: `backup_runs`, `restore_drills`, `export_jobs` (pipeline core; extended in Prompt 13).

## 10. Security requirements
- Backups are encrypted before leaving the host.
- Keys are stored outside the repository and the backups, with named-role access.
- Restores go to isolated targets.
- Runbook scripts are authorization-gated.
- No public monitoring endpoints.

## 11. Tenant isolation requirements
- One school per tenant backup file (§19.1).
- A single-school restore must not touch other tenants. Verify by checksumming the other tenant DBs before and after.

## 12. Automated tests
- The backup command produces an encrypted artefact per DB plus a `backup_runs` record.
- Restore to an isolated DB reproduces the checksums.
- Other tenants are unchanged.
- Retention pruning logic (unit test with a simulated calendar).
- Alert rules fire in a drill (scripted test).

## 13. Manual verification
A human performs the documented single-school restore following the runbook and confirms the timing.

## 14. Acceptance criteria
- AC1: Nightly full backups, binlog shipping (15 min), encrypted off-host copy and retention implemented (§19.3).
- AC2: A single-school restore drill passes within the 4-hour RTO, with ≤ 1 hour data loss demonstrated using binlogs.
- AC3: Monitoring and alerts cover the §19.2.4 signals, and each alert has been tested.
- AC4: The KVM 4 runbook and scripts are complete, reviewed and authorization-gated.
- AC5: The Phase 0 exit gate is documented and signed off.

## 15. Dependencies on previous prompts
05–10 Passed.

## 16. Conditions before proceeding
None for local work. A real VPS needs EV-20 and EV-21.

## 17. Documentation updates
Runbooks, ADRs, the Phase 0 exit doc, CHANGELOG and the register (tag `phase-0`).

## 18. Final report requirements
Protocol section D, plus drill timings, the alert test log and the Phase 0 gate verdict.
