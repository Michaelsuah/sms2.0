# Prompt 11 — implementation notes, questions and follow-ups (2 December 2026)

Written by Claude Code during Prompt 11 (backup, restore, monitoring and KVM 4 provisioning baseline; Phase 0 exit).
Implementation recommendations are in ADR 0014 (backup tooling), ADR 0015 (monitoring) and ADR 0016 (provisioning
scripts). Nothing here changes a confirmed decision (D-01…D-71).

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N11-1 | **ADR numbers.** Prompt 11 names ADRs 0012 and 0013, already used by Prompts 09 and 10. They are 0014 (backup), 0015 (monitoring) and 0016 (provisioning scripts, "choose by ADR") |
| N11-2 | **Safe defaults applied from acknowledged Phase 0 questions.** Q-084 (a): local drill plus runbook, no VPS in Phase 0 (deferral recorded; production in Prompt 43). Q-088: Prompt 11 proves one drill, Prompt 39 schedules the cadence. Q-005 (a): the backup agent and the restore verifier are audited platform operations, not new normal-operation cross-tenant services. Q-023: identifier issuance is paused after a restore (ADR 0014 B16; closes P10-F7) |
| N11-3 | **Data plane outside PHP.** The agent is bash + Oracle MySQL tools + restic in its own image (`docker/backup/Dockerfile`). The PHP image is Alpine (cannot run Oracle's glibc tools) and MariaDB tools cannot read MySQL 8.4 binlogs. `mysqlbinlog` is the signed 8.4.8 binary (MySQL's el9 repository stops at 8.4.8; same LTS binlog format); `mysqldump` is 8.4.13 from the server image |
| N11-4 | **The `artisan backup:restore-tenant` command requests, waits and verifies; the agent restores.** The prompt's command name is kept; the restore itself runs in the agent because only the agent has the tools and the `alt_restore` account. The tables `export_jobs` and `restore_drills` are the queue between them |
| N11-5 | **Point-in-time bug found by the drill:** `mysqlbinlog` applies `--rewrite-db` before `--database`; filtering on the source name dropped every event, so binlog-only writes were missing. Fixed (filter on the target) and covered by the drill's marker accounts |
| N11-6 | **Smoke login on an isolated copy** uses the application's identifier rule and password hasher against the restored `users` table; the HTTP sign-in path would resolve the live school, because the copy is deliberately not a registered tenant |
| N11-7 | **Local "separate provider"**: a `restic/rest-server` container with its own volume on its own internal network that only the agent joins, without authentication (unreachable from anything else). Production uses the provider chosen by AfroLandTech (EV-20) |
| N11-8 | **Dev stack**: new secrets (`make init`), then on an existing volume `make migrate` and `make backup-accounts`, then `make up`. The `backup` container starts the daemon loop (it runs a nightly backup on its first start of the day) |
| N11-9 | **Monitoring packages on the host** are the Ubuntu 24.04 packages, while the local stack and the rule tests use Prometheus 3.16. The rules use only functions available in both; Prompt 43 re-runs `promtool test rules` on the host (P11-F9) |

## Questions for AfroLandTech (also in docs/decisions/open-questions.md)

| ID | Question | Interim behaviour |
|---|---|---|
| Q-120 | **Peak school hours for the §19.2.5 separation trigger** ("sustained CPU > 70 % or RAM > 80 % at peak school hours for a week"). | Weekdays 08:00–16:00 Africa/Monrovia (= UTC), a recording rule that can be changed in one place |
| Q-121 | **Backup key escrow.** Where is the second copy of the restic key and the application keys kept, and who are the named custodians? (§18.5) | Runbook requires an escrow copy outside the VPS and outside the backup destination; production provisioning (Prompt 43) waits for the choice |
| Q-122 | **Who may release the code-issuance hold after a restore (Q-023)?** | A platform operator with server access, with written evidence, audited. Option: make it a D-60 maker-checker operation when the platform console exists (Prompt 12) |

## Deferrals (recorded; none weakens an acceptance criterion)

| ID | Item | Reason | Owner |
|---|---|---|---|
| D11-1 | Provisioning and the restore drill on a real KVM 4 / staging VPS | No VPS and no authorization record (EV-20, EV-21; Q-084 safe default (a)). The drill ran locally in Docker; the scripts' gates were executed in a container | Prompt 43 / AfroLandTech |
| D11-2 | Human run of the documented single-school restore (Prompt 11 §13) | Needs a person; checklist in docs/evidence/PROMPT_11/MANUAL_CHECK.md | AfroLandTech |

## Follow-ups

| ID | Follow-up | Prompt |
|---|---|---|
| P11-F1 | Manual tenant export with D-45 two-person approval, mandatory reason, D-46 school notice, short-lived single-use download links and download history; the pre-deletion caller; expiry of manual exports | 13 |
| P11-F2 | Tile container probe targets (`infra/monitoring/prometheus/targets/tiles.yml`) | 14 |
| P11-F3 | Student ID and document-number allocators call `IssuanceGuard`; school dumps end with a school-level hold marker once school counters exist | 16, 27 |
| P11-F4 | Schedule the monthly random-school restore test and the quarterly full-platform drill; `docs/evidence/dr/restore-tests.md` log | 39 |
| P11-F5 | Production: authorization record format, PHP package source, native services versus containers, deploy script runs `alt-backup central pre_deployment` and `php artisan backup:assert-recent` before migrations, external uptime check | 43 |
| P11-F6 | Add the CI job "Backup, restore, monitoring and provisioning" to the required status checks (`scripts/apply-branch-protection.sh`, needs a repository admin) | AfroLandTech |
| P11-F7 | `SYSTEM_USER` protection of `alt_backup`/`alt_restore`; append-only (ransomware-resistant) mode at the backup provider; rotation evidence log | 38 |
| P11-F8 | Platform console page for backup status and restore history (read-only), when the platform console exists | 12 |
| P11-F9 | Run `promtool test rules` with the host's Prometheus version after provisioning | 43 |
| P11-F10 | Authorization gate (security re-review R-1): require the record's commit to be an ancestor of a freshly fetched `origin/main`, or signed by an allow-listed key, and apply the same check to `infra/` (local remote-tracking refs can be forged by someone on the host) | 43 (before the first real run) |
| P11-F11 | Architecture review A-2: the restore drill on the real VPS before the first school; S11-2 and S11-8 checks re-verified on the host | 43 |
| P11-F12 | Architecture review A-1: the Q-005 classification of the backup agent and restore verifier rests on the Q-005 safe default (a) until AfroLandTech answers Q-005 | AfroLandTech |

## Review conditions recorded

- Architecture review (`docs/reviews/prompt-11-architecture-review.md`): A-1 → P11-F12; A-2 → P11-F11; **A-3 done in Prompt 11** (the tenant resolver refuses an `alt_restore_*` database; isolation test "the resolver never resolves a school to an isolated restore copy"); A-4 → P11-F3.
- Security re-review: R-1 → P11-F10; R-2, R-3 and R-4 done in Prompt 11 (orphan copies swept, the file-only restore password outside development, UPDATE/DELETE events and a non-empty control in the replay test, no `pid: host` in production artefacts).
- Code re-review: S1 (hold check), S2 (all-or-nothing metrics plus the BackupAgentError alert) and S3 (claim failure) are done, along with the nits (restic prune weekly, the restore result write checked, events created disabled, no-event binlog file, empty-listing test, RTO note on the nightly lock, node-exporter comment).
