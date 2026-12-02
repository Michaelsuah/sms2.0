# Prompt 11 — Requirement verification

- **Prompt:** 11, backup, restore, monitoring and the KVM 4 provisioning baseline (Phase 0 exit).
- **Date:** 2 December 2026.
- **Branch:** `prompt/11-backup-monitoring`.
- **Method:**
  1. Every catalogue row whose `prompt` field includes 11 was loaded with `python3 -I` from `planning/requirements-analysis/requirements_data.py`. There are 8 rows: SEC-01, SEC-02, EXP-01, BAK-01, BAK-02, INF-01, INF-02, OPS-06. INF-03 (prompts 39/43) is also partly served.
  2. Each row was checked against the code, the tests and the evidence of this prompt.
- **Status rule:** "Done" means the Prompt 11 share is implemented and tested. A row owned jointly with later prompts stays "Partial" overall.

| ID | § | Requirement (short) | Prompt 11 status | Code | Tests | Evidence |
|---|---|---|---|---|---|---|
| BAK-01 | 19, 19.2.2, 19.3, D-36 | Nightly full logical backup per database; binlogs off-server every 15 min; files nightly incremental + weekly full; encrypted before leaving the VPS; separate provider; retention 14/8/12; pre-deployment central backup; settings as configuration | **Done locally**, Partial overall. The production destination (EV-20) and host timers are Prompt 43; cadence evidence is Prompt 39 | `infra/backup/`, `docker/backup/Dockerfile`, `infra/kvm4/files/systemd/`, `app/Modules/Backup/Console/AssertRecentBackupCommand.php` | `tests/backup/run.sh` (67 checks), `tests/backup/retention.sh`, `tests/Acceptance/Prompt11/Ac1BackupScheduleRetentionTest.php` | `test-output/backup/results.txt` |
| BAK-02 | 19.3 | Restore testing; single-school restore without affecting others; RTO 4 h / 8 h, database RPO 1 h | **Done for one drill**, Partial overall. Monthly/quarterly cadence and the full-platform drill are Prompt 39 (Q-088) | `infra/backup/lib/restore.sh`, `app/Modules/Backup/Restore/` | `tests/backup/run.sh`, `Ac2RestoreVerificationTest.php`, `tests/Isolation/BackupRestoreIsolationTest.php` | `docs/evidence/dr/restore-drill-2026-12-02.md` |
| EXP-01 | 19.1, D-45, D-46, D-47 | Tenant export pipeline: one school per export, optional files, queued, encrypted, checksummed, history | **Pipeline core done**, Partial overall. Manual exports are refused in the application and the agent; approval, notice and downloads are Prompt 13 | `app/Modules/Backup/Exports/`, `infra/backup/lib/dump.sh` | `BackupModuleTest.php`, isolation test, `tests/backup/run.sh` (pre-deletion export with files, manual refusal) | `test-output/backup/results.txt` |
| INF-01 | 9.6, 19.2.1–19.2.2, D-05, D-54 | KVM 4 workload placement | **Scripts and runbook done, gated and tested**, Partial overall. Real provisioning is Prompt 43 | `infra/kvm4/`, `docs/runbooks/kvm4-provisioning.md` | `tests/infra/run.sh` (30 checks), `Ac4ProvisioningRunbookTest.php` | `test-output/infra/infra-tests.txt` |
| INF-02 | 19.2.3–19.2.5 | Storage allocation, disk alerts 70/85 %, monitoring signals, separation triggers alerting | **Done** (Prompt 11 share). Thresholds are refined from measurements in Prompt 39 | `infra/monitoring/`, `app/Modules/Monitoring/`, `compose.monitoring.yaml` | `tests/monitoring/` (31 alerts, 62 cases), live drill, `Ac3MonitoringAlertsTest.php`, `AppMetricsTest.php` | `test-output/monitoring/` |
| INF-03 | 19.4, D-37 | 99.5 % availability target | Partial: the availability probe and the AppUnavailable alert exist; the monthly report is Prompts 39/43 | `infra/monitoring/prometheus/` | alert cases | `test-output/monitoring/alert-tests.txt` |
| SEC-01 | 18.5 | Encrypted backups, among other items | Prompt 11 share **done** (restic client-side encryption; no plaintext in the off-server repository; a wrong key opens nothing). The row stays Partial (Prompts 38/43) | `infra/backup/` | `tests/backup/run.sh` encryption checks | `test-output/backup/results.txt` |
| SEC-02 | 18.5 | Keys outside the repository and the backups; rotation; named roles | Prompt 11 share **done**: key runbook and rotation drill. Escrow choice is Q-121; rotation on staff departure is operational, and Prompt 38 continues | `docs/runbooks/backup-key-management.md`, `bin/init-local.sh` | `tests/backup/key-rotation-drill.sh` | `docs/evidence/dr/key-rotation-drill.md` |
| OPS-06 | 27 | Each phase ends with an evidenced exit check | **Phase 0 exit documented** and submitted for chief-architect sign-off | `docs/evidence/PHASE_0_EXIT.md` | `Ac5PhaseZeroExitTest.php` | `docs/evidence/PHASE_0_EXIT.md` |

## Gated by external items (none blocks local acceptance)

- **EV-20:** production credentials, domains, VPS access and the off-server provider. The safe interim is local or staging only; the scripts require these values as inputs.
- **EV-21:** written deployment authorization. The scripts refuse to run without a record, and the hook blocks remote access.

## Placeholders

There are none presented as complete. The `MEASURE-ME` markers in `infra/kvm4/provision.env.example` are required inputs that a real run refuses; they are not defaults.
