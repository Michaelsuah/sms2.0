# Prompt 11 — review resolution

Reviews:
- `docs/reviews/prompt-11-code-review.md` (code-reviewer): changes required, 2 Blocking.
- `docs/reviews/prompt-11-security-review.md` (security-engineer): Fail, 1 Blocking.

Every Blocking and Should-fix item was fixed and tested, not deferred. The only exceptions are the two items marked "accepted / follow-up", which need AfroLandTech's decision or a later prompt.

## Blocking

| ID | Fix | Proof |
|---|---|---|
| C11-B1 errexit ignored | Every agent operation (`central`, `exports`, `export-one`, `restores`, `restore-one`, `files`, `prune`, `binlog-ship`, `nightly`, `work`) now runs as its own `alt-backup` process with errexit active at top level. `inherit_errexit` is on. Functions return results through variables, not `$(…)`. One EXIT handler records the failure on the run, export or restore that process owned, then refreshes the metrics. `mark_expired` refuses when the repository lists no snapshot while backups are recorded. `checksum_others` fails instead of returning `{}` | tests/backup/run.sh: "retention refuses to mark anything expired when the repository cannot be listed", "nothing was marked expired by the failed listing", "a snapshot missing from the repository is marked expired", "every real snapshot is still succeeded", "unavailable off-server repository makes the backup fail", "failed backup recorded", "failure metric exported" |
| C11-B2 one lock | Named locks: `main` for dumps, exports, restores, files and retention; `binlog` for shipping. A child of an operation that already holds a lock does not wait for it again (`ALT_BACKUP_LOCKS`). restic waits for repository locks (`--retry-lock 30m`) | Code: `infra/backup/lib/common.sh` (`with_lock`, `restic`), `infra/backup/bin/alt-backup` |
| S11-1 DEFINER sed altered data | `strip_definers` skips every `INSERT INTO` line. mysqldump writes each data row on an INSERT line and escapes newlines | Regression test: the seeder stores ``Remark `x`@`y` DEFINER=`a`@`b` and `c` `` plus a second backquoted row. The point-in-time restore must reproduce the expected per-table checksums and that exact text ("school text that looks like a DEFINER clause is restored byte for byte") |

## Should-fix (code review)

| ID | Fix |
|---|---|
| C11-S1 streamer kept the lock | The daemon itself takes no lock. Every step and the streamer are child processes |
| C11-S2 copies left behind | The `restore-one` EXIT hook drops the copy on any failure. `backup:restore-tenant` catches verification errors and cleans up. Test: "the failed restore left no isolated copy behind" |
| C11-S3 late agent overwrote a timeout | The final update is conditional (`AND status='restoring'`). If the drill was already ended, the agent drops its copy |
| C11-S4 wrong command name | The message now names `registries:release-issuance-hold`, asserted in `tests/Feature/Backup/IssuanceHoldTest.php` |
| C11-S5 vacuous retention test | Replaced by the assertions under C11-B1 |
| C11-S6 / S11-5 BINLOG replay untested | `tests/backup/binlog-replay-isolation.sh`, a controlled experiment. Writing as the restore account into an `alt_restore_*` copy of a live school's `users` table produces real row events. Rewritten to the live school and replayed as the restore account, they are refused and the live table is unchanged. As a control, the same events rewritten to a second copy the account owns are applied. MySQL reports the refused `BINLOG` statement as ERROR 1105, not as "access denied", which is why the first version of the test, looking for "denied", failed even though nothing was written. The live school's checksums are also compared before and after |
| C11-S7 nginx not idempotent | Certificates come from `certbot certonly --webroot`, which never edits the site file. A bootstrap site is used on the first run only. The final template carries TLS, HSTS and the `limit_req` zone |
| C11-S8 option-file leak | The streamer is no longer `exec`'d. Option files of dead processes and staging older than 1 day are removed at start. TERM/INT exit through the handler |

## Should-fix (security review)

| ID | Fix |
|---|---|
| S11-2 restore password reachable by PHP-FPM | In production the password is read at connect time from the file named by `ALT_RESTORE_PASSWORD_FILE` (in the verifier, not in config). It is never in the environment file or the config cache. The runbooks are updated, and the verifier refuses to run outside the console. Development keeps it in the git-ignored local env file (S11-19, accepted for local use) |
| S11-3 copies left behind | As C11-S2, plus expiry: the agent drops kept or failed copies after `ALT_BACKUP_RESTORE_KEEP_HOURS` (24 h) |
| S11-4 runbook pointed a school at `alt_restore_*` | Part B now copies the verified data into a new `alt_tenant_*` database outside the restore scope |
| S11-6 table-name injection | Identifiers are quoted with backquote doubling (`qi`) in `checksum_db` and in the event handling |
| S11-7 sanitizer | Removes URL userinfo and every single-quoted value, as well as key=value credentials |
| S11-8 gate weaknesses | The environment file is parsed as data with an allow-list (it cannot set PLAN or RENDER_ROOT). `--plan` refuses `RENDER_ROOT=/` and non-empty directories, and `RENDER_ROOT` outside plan mode. The record must be on a remote branch, `infra/` must be unmodified, and the record needs exact `Authorizes:`, `Host:` and `Valid until:` lines; an expired record is refused. Each case has a refusal test in tests/infra/run.sh |
| S11-9 altbackup in the app group | Replaced by a read-only ACL on `storage/app` only |
| S11-10 Alertmanager file unreadable | `chgrp prometheus` after install |
| S11-11 password on the command line | The runbook uses the interactive prompt; no password appears in shell history |
| S11-12 manual exports without approval | The agent refuses a `manual` export unless an approver different from the requester is recorded. Test: "a manual export without a D-45 approval is refused and recorded" |
| S11-13 hold release anonymous | `--operator` (full name) is required and recorded with the OS account in the audit actor |

## Nits

| ID | Resolution |
|---|---|
| S11-14 | Fixed (as C11-S4) |
| S11-15 | Follow-up P11-F3 (Prompts 16, 27) |
| S11-16 | Fixed (as C11-S8) |
| S11-17 | Events in restored copies are disabled after loading |
| S11-18 `alt_backup` can read `mysql.user` | **Accepted / follow-up P11-F7 (Prompt 38).** It needs `partial_revokes`, which is a server-wide setting |
| S11-19 | Accepted for local development only |
| S11-20 | HSTS and a `limit_req` zone are added; SSH uses `ufw limit` |
| S11-21 | Provider credentials live in `/etc/alt-backup/provider.env`, which the provisioning never overwrites |
| S11-22 append-only repository | **Follow-up P11-F7 (Prompt 38)** |
| S11-23 school keys in metric labels | Accepted: internal monitoring only, required by §19.2.4 per-school size; no personal data |
| `alt_monitor` reading statement text | The `performance_schema` grant was removed (revoked on existing volumes) |
| Code-review nits | NULL coordinates handled (`COALESCE`/`nn`); `--skip-gtids`; loop statuses; comments corrected; the RPO window of a "latest" restore now ends at the newest shipped event |

## Re-review (2 December 2026)

| Review | Verdict | Remaining items and their resolution |
|---|---|---|
| Code re-review | **Approve with nits**; no Blocking item | S1 hold check: fixed (a failed query now ends the run). S2 metrics: fixed (all or nothing, plus the new BackupAgentError alert with firing and quiet cases). S3 claim loop: fixed. Nits: fixed (restic prune weekly, restore result write checked, events created disabled, no-event binlog file tolerated, empty-listing guard tested against an empty repository, RTO note on the nightly lock, node-exporter without `pid: host`) |
| Security re-review (appended to `docs/reviews/prompt-11-security-review.md`) | **Pass with non-blocking findings** | R-1 remote-ref forgery: follow-up P11-F10, must close before the first real run (Prompt 43). R-2 orphan copies swept and the file-only restore password outside development: done. R-3 UPDATE/DELETE events and a non-empty control in the replay test: done. R-4 no `pid: host` in production artefacts, with an infra test: done |
| Architecture review (`docs/reviews/prompt-11-architecture-review.md`) | Design **passes** with conditions A-1 to A-4; the Phase 0 sign-off was withheld until the evidence is stored (G-1) | A-3: done (the resolver refuses `alt_restore_*`, with an isolation test). A-1 → P11-F12, A-2 → P11-F11, A-4 → P11-F3. G-1: evidence stored in `docs/evidence/PROMPT_11/test-output/`, then sign-off requested again |

The full suites were re-run after these changes. The results are in `docs/evidence/PROMPT_11/REPORT.md`.
