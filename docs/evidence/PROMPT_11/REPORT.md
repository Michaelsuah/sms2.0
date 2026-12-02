# Prompt 11 — Backup, restore, monitoring and KVM 4 provisioning baseline (Phase 0 exit) — Final Report

**Status: Passed with recorded deferrals.**
- No VPS was provisioned and no VPS drill was run. This is the Q-084 safe default (a), gated by EV-20 and EV-21, and moves to Prompt 43.
- The human §13 restore check is still open.

## Branch, PR and commits

- Branch: `prompt/11-backup-monitoring`, from `main` at 705ee24 (PR #11 merged).
- Commits: db9b1f4 (code), 5d416b3 (tests), b521a0d (docs and evidence). PR #12 (https://github.com/Michaelsuah/sms2.0/pull/12).
- Tag `phase-0`: to be set on `main` after this PR is merged and approved by AfroLandTech.

## Current state found at start

- Prompts 05–10 had passed, and PR #11 was merged with CI green.
- There was no backup, monitoring or provisioning code. `infra/` held only evidence folders. MySQL ran with `log-bin` but no binlog consumer.
- ADR numbers 0012 and 0013 were already taken.
- Uncommitted, unrelated local changes were found: an MFA dev bypass, a vite CORS fix and stale Prompt 16 evidence. With the user's choice, they were set aside in `git stash` ("pre-prompt-11 local dev changes"). They are not part of this prompt.

## Requirements addressed

Details are in `requirement-verification.md`.

- **INF-02:** Done.
- **Prompt 11 share done; the requirement stays Partial overall:**
  - BAK-01 and BAK-02 continue in Prompts 39 and 43;
  - EXP-01 continues in Prompt 13;
  - INF-01 continues in Prompt 43;
  - SEC-01 and SEC-02 continue in Prompts 38 and 43;
  - OPS-06 continues in later phase exits.
- **INF-03:** Partial (probe and alert only).
- **Gated-EV:** EV-20 and EV-21 (production destination, VPS, authorization). The safe interim is local or staging only, and the scripts refuse to run without them.
- **Follow-up closed:** P10-F7 (Q-023).

## What was built

**Backup agent** — `infra/backup/` and image `docker/backup/Dockerfile` (ADR 0014)
- Tools: mysqldump 8.4.13, signed mysqlbinlog 8.4.8, restic 0.20.0.
- Nightly run: central database plus every school, one export job and one artefact each.
- Binlogs streamed continuously and shipped every 15 minutes.
- File storage backed up nightly, with a weekly full run.
- Retention 14/8/12 per database, with expiry recorded.
- Central backup before deployments, with a gate command.
- Encryption before anything leaves the host.
- Isolated point-in-time restores, with checksums and the copy dropped on failure or after 24 hours.
- Each operation runs as its own process with errexit active. Locks are named `main` and `binlog`. Every failure is recorded and appears in the metrics.
- MySQL accounts `alt_backup`, `alt_restore` (rights on `alt_restore_*` only) and `alt_monitor` (`docker/mysql/06-backup-users.sh`).
- Local stand-in for the off-server provider: the `offsite` rest-server container on its own network.

**Application** — `app/Modules/Backup`
- Central tables `backup_runs` (read-only for the app), `export_jobs` and `restore_drills`.
- `TenantExportPipeline`: manual exports are refused until Prompt 13.
- `backup:restore-tenant`, which requests the restore, waits for it, then verifies (checksums, smoke login, decryption) and judges RTO/RPO.
- `backup:status` and `backup:assert-recent`.
- `RestoreVerifier` is the only user of the `restore_verification` connection. Outside development it reads the password from a file only.
- The tenant resolver refuses `alt_restore_*` databases.

**Q-023 issuance hold**
- `app/Support/Issuance` and the `issuance_holds` table.
- Every central dump ends with a hold insert, and `CodeAllocator` refuses to issue codes while a hold is active.
- `registries:release-issuance-hold` releases the hold. It needs evidence and an operator name, and moves counters forward only.

**Monitoring** — `compose.monitoring.yaml`, `infra/monitoring/`, `app/Modules/Monitoring` (ADR 0015)
- Prometheus, Alertmanager, and the node, mysqld, redis and blackbox exporters. Nothing is published.
- 32 alerts covering every §19.2.4 signal and the §19.2.5 triggers.
- Application metrics through a textfile (`monitoring:write-metrics` and the `RecordRequestMetrics` middleware). There is no HTTP metrics endpoint.

**KVM 4 provisioning** — `infra/kvm4/` (ADR 0016)
- Idempotent bash with a `--plan` mode.
- Authorization-record gate: committed, pushed, unexpired, exact script and host, unmodified scripts.
- The environment file is parsed as data, never executed.
- D-54 guard.
- Templates for SSH, UFW, fail2ban and unattended upgrades; MySQL and Redis from measured inputs; PHP-FPM; nginx with certbot webroot, HSTS and rate limiting; Supervisor with six queues; scheduler; logrotate; backup timers; monitoring on localhost.

**Documentation**
- Runbooks: kvm4-provisioning, backup-and-restore, restore-single-school, restore-full-platform, backup-key-management, monitoring-alerts.
- `docs/modules/backup-monitoring.md`.
- New CI job "Backup, restore, monitoring and provisioning".

## Database changes

- **Central:** `backup_runs`, `export_jobs`, `restore_drills` and `issuance_holds`, all on the allow-list.
- **Tenant:** none.

## Tests

- **Shell suites:**
  - `make backup-test`: 68/68.
  - `make monitoring-test`: 32 alerts, 64 cases (firing and quiet for each).
  - `make monitoring-drill`: 3/3, including a real failed backup.
  - `make infra-test`: 31/31.
- **Final `make test`, on the final code and images:**
  - Hook fixtures: 152/152.
  - Gitleaks: clean.
  - Pint and PHPStan: clean.
  - Pest: 1073 passed, 0 failed (13,008 assertions), Ac1–Ac5 included.
  - Coverage gate: passed (`app/Support` 90.9 %, `app/Modules` 89.4 %).
  - Isolation: 97/97, including 6 new tests.
  - E2E (Playwright + axe): 51/51.
- **`make scan`:** clean. Gitleaks, Trivy fs, config, and both images (app and the new backup image, now part of the gate), plus composer and npm audit.
- **Fixes made during the scan:**
  - The app image's Alpine security refresh was bumped for an OpenSSL CVE.
  - A build argument was renamed: DS-0031 was a false positive on a public-key digest.
  - MySQL Shell and gosu were removed from the backup image, as unused tools with known CVEs.
- **Command:** `make test`, `make backup-test`, `make monitoring-test`, `make monitoring-drill`, `make infra-test`, `make scan`.

## Acceptance criteria

See `ACCEPTANCE_CHECKLIST.md`.

| AC | Result |
|---|---|
| AC1 | PASS |
| AC2 | PASS, local drill: 12 s and 24 s against the 4-hour RTO; 5 s measured data loss against the 1-hour RPO; human check open |
| AC3 | PASS |
| AC4 | PASS |
| AC5 | Phase 0 exit document; the sign-off line is in `docs/evidence/PHASE_0_EXIT.md` |

## Reviews

| Review | First pass | Re-review |
|---|---|---|
| Code | Changes required, 2 Blocking | **Approve with nits**, all fixed |
| Security | Fail, 1 Blocking | **Pass with non-blocking findings**; R-1 follow-up P11-F10 before Prompt 43 |
| Architecture | Design passes with A-1 to A-4 | A-3 done; others are follow-ups. Phase 0 sign-off: see `PHASE_0_EXIT.md` |

Resolutions are in `REVIEW_RESOLUTION.md`.

## External gates honoured

- **EV-20:** destination, domains and VPS are required inputs, never invented. Locally the off-server copy goes to a container.
- **EV-21:** no remote or production action was taken. The scripts refuse without a record.
- **D-45:** manual exports are refused in both the application and the agent.
- **D-54:** live media is refused on the host.

## ADRs written

- 0014 backup tooling.
- 0015 monitoring.
- 0016 provisioning scripts.
- The numbers moved because 0012 and 0013 were taken (N11-1).

## Deviations, open issues and questions for AfroLandTech

| Item | Detail |
|---|---|
| Deferral D11-1 | No VPS and no authorization; Prompt 43 |
| Deferral D11-2 | The human restore check |
| Questions | Q-120 (peak school hours), Q-121 (key escrow), Q-122 (who releases the issuance hold) |
| Follow-ups | P11-F1 to P11-F12 in `docs/decisions/2026-12-02-prompt-11-decisions.md`; P11-F6 needs a repository admin to add the new CI job to the required checks |
| `mysqlbinlog` version | It is 8.4.8 while the server is 8.4.13; same LTS binlog format, proven by the restore drill |
| Stash | The set-aside local changes need `git stash pop` after switching back, by the user |

## Next prompt readiness

Prompt 12 can start. Phase 0 is complete apart from the externally gated VPS items and the human check, which are recorded.
