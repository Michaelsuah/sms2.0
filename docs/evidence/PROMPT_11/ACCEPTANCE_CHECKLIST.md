# Prompt 11 — acceptance checklist

Evidence lives in `docs/evidence/PROMPT_11/test-output/` (MANIFEST.md lists commits and SHA-256s). Shell suites:
`make backup-test` (68 checks), `make monitoring-test` (32 alerts, 64 cases), `make monitoring-drill` (3 live alerts),
`make infra-test` (31 checks). Pest: `tests/Acceptance/Prompt11/` plus the feature, arch and isolation tests.

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Nightly full backups, binlog shipping (15 min), encrypted off-host copy and retention implemented (§19.3) | **PASS** | `test-output/backup/results.txt`: nightly run; a `backup_runs` record and exactly one encrypted artefact per database, read back with the recorded SHA-256; no readable school data or SQL off-server; wrong key refused; one school per artefact; export history; binlogs shipped; pre-deployment backup and gate; failure recorded and exported as a metric; retention 14/8/12 with a simulated calendar (independent expectation; pre-deletion kept); expiry recorded, and refused on an empty or failed listing. `tests/Acceptance/Prompt11/Ac1BackupScheduleRetentionTest.php` pins the §19.3 configuration |
| AC2 | Single-school restore drill passes within the 4-hour RTO, with ≤ 1 hour data loss demonstrated using binlogs | **PASS (local)** | `docs/evidence/dr/restore-drill-2026-12-02.md`: point-in-time restore verified in 12 s with expected checksums matched; "latest" restore in 24 s; binlog-only write recovered; write after T excluded; measured data loss 5 s; other schools unchanged; smoke login. `Ac2RestoreVerificationTest.php` covers the verifier against a real isolated database. Human repetition (§13): **open**, `MANUAL_CHECK.md` |
| AC3 | Monitoring and alerts cover the §19.2.4 signals, and each alert has been tested | **PASS** | `test-output/monitoring/alert-tests.txt` (config and rule checks; every alert has a firing and a quiet case, generated with the expected annotations read from the rules). `test-output/monitoring/alert-drill.txt`: live path to the receiver for Watchdog, BackupFailed (a real failed backup) and NotificationQueueWaitHigh. `Ac3MonitoringAlertsTest.php` maps each §19.2.4 signal to a metric and an alert |
| AC4 | KVM 4 runbook and scripts complete, reviewed and authorization-gated | **PASS** | `test-output/infra/infra-tests.txt`: ShellCheck, plan rendering with security properties, rendered Prometheus and Alertmanager validated; as root in a container, refusals without a record, uncommitted, unpushed, expired, wrong script, wrong or prefix host, modified scripts, env-file injection, `RENDER_ROOT=/`; D-54 stop; a valid record passes. Reviews: `docs/reviews/prompt-11-code-review.md`, `docs/reviews/prompt-11-security-review.md`. `Ac4ProvisioningRunbookTest.php` |
| AC5 | Phase 0 exit gate documented and signed off | See `docs/evidence/PHASE_0_EXIT.md` (sign-off line) | `Ac5PhaseZeroExitTest.php` requires an actual "APPROVED" sign-off and existing evidence paths |

## Prompt 11 §12 tests

| Required test | Where |
|---|---|
| Backup command produces an encrypted artefact per database plus a `backup_runs` record | `tests/backup/run.sh` section 1 |
| Restore to an isolated database reproduces the checksums | `run.sh` "restored copy reproduces the expected per-table checksums" |
| Other tenants unchanged | `run.sh` "other schools and the central database unchanged by the restore"; `tests/Isolation/BackupRestoreIsolationTest.php` |
| Retention pruning logic (simulated calendar) | `tests/backup/retention.sh` |
| Alert rules fire in a drill (scripted test) | `tests/monitoring/drill.sh`, plus `tests/monitoring/run.sh` for every rule |

## §11 tenant isolation

- **One school per tenant backup file:** proven in `run.sh`.
- **Single-school restore does not touch other tenants:** checksummed before and after, in `run.sh`.
- **Restore account cannot read or write live schools:**
  - plain SQL and binlog row events are both refused, with a control (`binlog-replay-isolation.sh`);
  - the resolver refuses `alt_restore_*` databases (A-3);
  - Pest isolation tests cover these as well.
