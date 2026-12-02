# Prompt 11 — independent security and privacy review

- Reviewer: security-engineer (independent of the implementing agent). Date: 2 December 2026.
- Scope: branch `prompt/11-backup-monitoring`, working tree vs `main`, including untracked files. Covered: the backup agent (`infra/backup`, `docker/backup`), the MySQL accounts (`docker/mysql/06-backup-users.sh` and the production SQL in `docs/runbooks/backup-and-restore.md`), the Backup and Monitoring modules, `app/Support/Issuance`, the `CodeAllocator` change, `compose*.yaml`, `infra/monitoring`, `infra/kvm4`, and the runbooks and ADRs 0014–0016. Requirements: BAK-01, BAK-02, EXP-01, SEC-01, SEC-02, INF-01, INF-02, INF-03. Sections: §18.5, §19, §19.1, §19.2.2–§19.2.4, §19.3, §8.5, §9.10. Decisions: D-05, D-36, D-45, D-54, D5-2. Open questions: Q-023, Q-121, Q-122.
- Method: read-only review. No containers, `make` targets or scanners were run. One local `sed` experiment was run on a synthetic file in the scratchpad to confirm S11-1.

## Verdict: Fail (one Blocking finding)

There is one Blocking finding (S11-1). Once it is fixed and tested, the change can pass with the Should-fix items below tracked.

The core design is sound:
- restic encrypts every artefact on the host before it leaves. The local `offsite` service is on its own internal network, which only the agent joins.
- Secrets are read from files only. MySQL credentials go into 0600 option files in a 0700 run directory and never appear on a command line. Every secret is checked against a strict character set.
- Identifiers that reach SQL or file names are validated (`valid_db`, `valid_ulid`, `valid_trigger`). Agent-produced text goes through `sq()`.
- Each run dumps exactly one database (no `--databases`, so the dump has no `CREATE DATABASE`/`USE`).
- Restore targets are generated (`alt_restore_<ULID>`). The agent checks the prefix and the verifier checks prefix + ULID. The `alt_restore` account has rights only on `alt\_restore\_%`, and negative tests show it cannot read or write a live school or the central database.
- `RestoreVerifier` refuses to run in a web request.
- No monitoring component publishes a port. On the host every component binds to 127.0.0.1, and the Alertmanager cluster port is disabled. Metric labels hold only kind, database name, queue and status class: no personal data and no request paths.
- The application cannot create a manual export (`TenantExportPipeline` allows only `pre_deletion`), and no route or menu reaches the module.
- The KVM 4 gate resolves `realpath` and confines records to `docs/decisions/deployments/`. It requires `AUTHORIZED` in the file name, the record to be tracked by git, a clean deployments folder, and the record to name the script and host, and it checks the hostname. The D-54 package check is present.
- The Q-023 hold is the last statement of every central dump and is part of the recorded checksum.

## Findings

### Blocking

**S11-1 (Blocking): definer stripping rewrites school data, so a restore can silently lose or alter rows.** `infra/backup/lib/restore.sh:69`:

```
sed -i -E 's/DEFINER=`[^`]+`@`[^`]+`//g' "$dir/dump.sql"
```

This runs on every line of the dump, including the extended `INSERT` lines. mysqldump does not escape backticks inside string values, and `[^`]+` matches quotes, commas and row separators. Any school user who can type free text can therefore trigger it.

Scenario: a teacher saves the remark "DEFINER=\`a\`@\`b\`" and the text is silently removed in every restored copy. Worse, a value ending in ``DEFINER=`x`` in one row and a value starting with ``y`@`z` `` in a later row makes the match span the row boundary. Verified locally:

```
in : INSERT INTO `notes` VALUES (1,'remark DEFINER=`a`@`b` end'),(2,'DEFINER=`x'),(3,'y`@`z` tail');
out: INSERT INTO `notes` VALUES (1,'remark  end'),(2,' tail');
```

In the second case row 3 disappears and row 2 changes, and the SQL stays valid. Other inputs produce a syntax error, so the school cannot be restored at all. Neither check catches it: the agent's `checksums` and the verifier's `agentMatch` are both computed on the already-altered copy. Part B of the restore-single-school runbook would then make that copy live. This breaks BAK-02 (§19.3 restore integrity) and lets one tenant user corrupt their own school's disaster recovery.

**Fix:** strip definers only on DDL lines. For example, skip `INSERT` lines (`sed -E '/^INSERT INTO /!s/…//g'`), or better, match only the mysqldump forms: `/*!50017 DEFINER=…*/`, `/*!50013 DEFINER=… SQL SECURITY …*/`, and `CREATE DEFINER=…` on `CREATE PROCEDURE/FUNCTION/EVENT` lines. Add a test to `tests/backup/run.sh` that stores both payloads above in drill-a, then asserts that the restored copy has identical row counts and values, and that `--expect` checksums match.

### Should fix

**S11-2: the "never in PHP-FPM" control for the `alt_restore` password does not exist in production.** `docs/runbooks/backup-and-restore.md:61-62`, `infra/kvm4/files/php-fpm-pool.conf:15-16`, `config/database.php` (`restore_verification`).
- `clear_env = yes` does not help: Laravel reads `APP_DIR/.env` itself, so FPM sees `DB_RESTORE_PASSWORD` if it is in `.env`.
- If `php artisan config:cache` runs with the variable set, the password is written into `bootstrap/cache/config.php`.
- FPM, the queue workers and the CLI all run as `${APP_USER}`, so any file the CLI can read is readable after an FPM RCE.

Scenario: web RCE → `alt_restore` → read every kept or orphaned `alt_restore_*` copy (full school data, see S11-3) and run `BINLOG` statements.

**Fix:** run `backup:restore-tenant` as a separate OS user, or read the password at run time from a file such as `DB_RESTORE_PASSWORD_FILE` that is readable only by that user (owner altrestore, mode 0400). Exclude it from `config:cache`. Document the mechanism concretely in the provisioning and deployment runbooks (Prompt 43), and add a check to `tests/infra/run.sh`.

**S11-3: isolated copies with full school data are left behind.** `infra/backup/lib/restore.sh:127-136` (`restore_drill` removes the staging directory but never drops the target) and `app/Modules/Backup/Console/RestoreTenantCommand.php:156` (cleanup only when `restored_at !== null`).

Scenario: a drill that fails after `CREATE DATABASE` (bad binlog chain, PIT after the newest event, load error) keeps a partly or fully loaded copy of a school indefinitely. `--keep` copies have no expiry either. This conflicts with §9.10 retention and minimisation, and widens what S11-2 exposes.

**Fix:**
1. In the agent's failure path, `DROP DATABASE IF EXISTS` the target as `alt_restore`.
2. Add a scheduled sweep, or a `backup:status` check plus an alert, for any `alt_restore_*` schema whose drill is `failed` or `cleaned`, or that is older than N days.
3. Give `--keep` an expiry.

**S11-4: the runbook suggests making an `alt_restore_*` copy a live school.** `docs/runbooks/restore-single-school.md:44-47` (Part B, step 4: "point `tenant_databases.database` at the copy").

A live school under that name is inside `alt_restore`'s ALL-privileges scope, and `RestoreVerifier::cleanUp` or any `DROP` by that account can delete it. It also loses the "restore never touches a live school" guarantee and the S11-3 sweep would target it.

**Fix:** Part B must always move the tables into a database outside `alt\_restore\_%`, under the `alt_tenant_` naming (create the new database, `RENAME TABLE` each table, recreate triggers and routines with the school definer). State explicitly that the registry must never point at an `alt_restore_` name, and add a guard in the tenancy resolver or registry that refuses that prefix.

**S11-5: the `BINLOG` privilege boundary of `alt_restore` is untested.** `docker/mysql/06-backup-users.sh:263` and the runbook (`REPLICATION_APPLIER, SESSION_VARIABLES_ADMIN ON *.*`).

MySQL documents that a holder of `REPLICATION_APPLIER` without `BINLOG_ADMIN` still needs the privileges for each event inside a `BINLOG` statement, so a row event for `alt_tenant_x` should be refused. That is the only barrier against a crafted base64 row event, and no test proves it. `SESSION_VARIABLES_ADMIN` also lets the account set `sql_log_bin=0` and `gtid_next` for its own session. That is acceptable only because the schema scope holds.

**Fix:** add negative tests to `tests/backup/run.sh`:
- (a) run `mysqlbinlog` (no rewrite) on a binlog containing a write to `alt_tenant_drill_b`, pipe it to `q_restore`, and assert it fails and drill_b is unchanged;
- (b) as `alt_restore`, `SET sql_log_bin=0; INSERT INTO alt_central_testing.backup_runs …` is denied.

Also record `SYSTEM_USER` protection (already P11-F7) and the minimal privilege set in ADR 0014 B5.

**S11-6: SQL injection through table names in `checksum_db`.** `infra/backup/lib/common.sh:131-137`.

Table names from `information_schema` go inside backticks without escaping, and the `mysql -e` client runs multiple statements.

Scenario: with a school's own DB credentials (app compromise), an attacker creates a table named ``x`; UPDATE alt_central.export_jobs SET … ; SELECT `1``. The next `--verify-others` drill, `checksum_others`, runs the injected SQL as `alt_backup`: global SELECT, and writes to the backup records. That crosses the tenant boundary.

**Fix:** skip any table not matching `^[A-Za-z0-9_$]{1,64}$`, failing the checksum loudly. Or escape it with `${t//\`/\`\`}`. Use the same rule for `CHECKSUM TABLE $list`. Also validate `tenant` with `valid_ulid` in `restore_drill_inner` (`restore.sh:41-43`) before it is put into SQL at line 52.

**S11-7: error sanitization misses credentials in URLs and personal data from MySQL.** `infra/backup/lib/common.sh:49`.

`sanitize` only removes `password=`/`key:` forms:
- A restic error with a repository URL carrying user info (`rest:https://user:pass@host/…`, provider tokens in URLs) is stored in `backup_runs.error` and `restore_drills.error`.
- MySQL errors such as `Duplicate entry 'jane@…' for key …` copy school data into central records.

**Fix:** also strip `[a-z0-9+.-]+://[^@/ ]+@` userinfo and anything in single quotes (`'[^']*'` → `'…'`). Extend the S11-1 test to assert that a failure caused by a duplicate key stores no value.

**S11-8: the authorization gate can be bypassed or weakened from the environment.** `infra/kvm4/lib/common.sh:10-11`, `infra/kvm4/provision.sh:30-34,45-47`, `common.sh:67-81`.
- (a) `PLAN` and `RENDER_ROOT` are inherited from the caller's environment and from the sourced env file. As root, `RENDER_ROOT=/ provision.sh --plan …` writes the real `/etc/ssh/sshd_config.d`, `/etc/mysql`, systemd units and so on without any authorization record. Services are not restarted, but the next reboot or reload applies them.
- (b) The env file is `source`d with `set -a` before the gate runs, so it can override `REPO_ROOT`/`KVM4_ROOT` (pointing the git checks at another repository) or redefine functions. Its owner and mode are not checked.
- (c) "Committed" only means tracked locally. A record committed on the host itself, never reviewed or pushed, passes. The gate does not check that `infra/kvm4` and `infra/backup` themselves are unmodified. A record never expires. The `grep -F "$TARGET_HOSTNAME"` check is a substring match (`sms20` matches `sms20-staging`).

**Fix:**
- Ignore inherited `PLAN`/`RENDER_ROOT`. In plan mode require a new empty directory from `mktemp -d` and refuse `/`.
- Make the gate variables `readonly` before reading the env file, and parse it as allow-listed `KEY=VALUE` instead of `source`. Refuse it unless it is owned by root and not group- or world-writable.
- Require a clean worktree for `infra/` and that the record's commit is an ancestor of `origin/main`, or signed by an allow-listed key.
- Match the host as a whole word or field (`^Target host: <name>$`) and require an expiry date in the record.

Add refusal tests for each case to `tests/infra/run.sh`.

**S11-9: `altbackup` joins the application group.** `infra/kvm4/steps/50-backup.sh:6`. The group usually grants read access to `APP_DIR/.env` (`APP_KEY`, `ALT_FIELD_ENCRYPTION_KEY`, DB passwords) and often write access to `storage/`. The runbook's `sudo -u altbackup alt-backup …` (`backup-and-restore.md:32`) runs outside the systemd `ReadOnlyPaths` sandbox.

That puts the backup data and the keys that decrypt it in one account, against SEC-02 / §18.5 key separation. **Fix:** grant read access to `storage/app` only, with a POSIX ACL (`setfacl -R -m u:altbackup:rX`, plus a default ACL), instead of group membership. In the runbook, use `systemctl start alt-backup@<cmd>` instead of `sudo -u`.

**S11-10: alerting may never start on the host.** `infra/kvm4/steps/60-monitoring.sh:12` installs `/etc/prometheus/alertmanager.yml` with mode 0640 and owner root:root (`install_content` never chowns). The Debian `prometheus-alertmanager` service runs as `prometheus` and cannot read it. The `amtool` test passes only because it runs as root. If it fails, every security and backup alert (BackupFailed, disk, Watchdog) goes silent. **Fix:** chown `root:prometheus`. Add an infra test that renders the file with its owner and group, or runs amtool as a non-root user.

**S11-11: drill instructions expose real user passwords.** `docs/runbooks/restore-single-school.md:18-20`. `ALT_RESTORE_SMOKE_PASSWORD='<password of a known account in that school>' php artisan …` puts a school user's password in shell history and in the process environment. It also requires platform operators to know school users' passwords (least privilege, §18). **Fix:** use the interactive `secret()` prompt the command already offers, and remove the inline form. Recommend structural mode, or a dedicated drill account per school created through Prompt 13 tooling, rather than a real user's credentials.

**S11-12: the agent runs `manual` exports without checking for an approval.** `infra/backup/lib/common.sh:43` accepts `manual`, and `dump.sh:75-114` runs any queued `export_jobs` row. The application refuses manual triggers, but the agent is the real gate. A future code path, or the app's DB account, could insert `trigger='manual'` with no D-45 approval. The impact today is low: there is no download path, and the dump goes only to the encrypted repository. **Fix:** in `run_export`, fail any `manual` job unless `approved_by IS NOT NULL AND approved_by <> requested_by AND reason IS NOT NULL` (Prompt 13 completes this). Add a test now that a queued manual job is refused.

**S11-13: releasing the issuance hold records no operator.** `app/Modules/Registry/Console/ReleaseIssuanceHoldCommand.php:122`. The actor is `AuditActor::system('Console: …')`, so the audit trail for releasing a Q-023 hold has no human identity, even under Q-122 option (a) "platform operator … audited". **Fix:** require `--operator=<central user email>` and resolve it to a central user with a platform permission. Also record `SUDO_USER`/`get_current_user()`. Revisit maker-checker under Q-122.

### Nits

- **S11-14:** `app/Support/Issuance/IssuanceGuard.php:20` tells operators to run `backup:release-issuance-hold`, but the command is `registries:release-issuance-hold`.
- **S11-15:** Q-023 covers central counters only. Tenant-level permanent numbers (Student IDs, document numbers in Prompts 16 and 27) live in school databases, and a single-school Part B restore places no hold. Record this as a forward item: tenant dumps need their own trailing hold, or Part B must place a central hold scoped to that school.
- **S11-16:** `binlog_stream` uses `exec` (`infra/backup/lib/binlog.sh:14`), so the `EXIT` trap never removes its `backup.<pid>.cnf`. A new password file builds up in `$STATE/run` on every restart, and SIGKILL or OOM leaves the same behind for other commands. Also plaintext dumps in `$STAGING/<run>` survive a crash. Clear stale `*.cnf` and staging directories at startup while holding the lock.
- **S11-17:** restored copies keep the school's `EVENT`s enabled (the definer is now `alt_restore`). Run `ALTER EVENT … DISABLE` after loading, or load with `event_scheduler` behaviour in mind, so the copy does not change between restore and verification.
- **S11-18:** `alt_backup` has global `SELECT`, which includes `mysql.user` password hashes. With `partial_revokes=ON`, `REVOKE SELECT ON mysql.*` (mysqldump of one school does not need it). `alt_monitor`'s `SELECT ON performance_schema.*` exposes statement text with literal values (personal data). Grant only the tables mysqld-exporter's enabled collectors read.
- **S11-19:** in development, `bin/init-local.sh` writes `DB_RESTORE_PASSWORD` into `.env`, which the dev PHP-FPM container reads. This is acceptable locally, but say so in the `.env.example` comment. In `compose.monitoring.yaml`, Prometheus and Alertmanager do not need the `backend` network.
- **S11-20:** fail2ban's `nginx-limit-req` jail does nothing without a `limit_req` zone in `nginx-site.conf`. Add HSTS after certbot. Consider `ufw limit 22/tcp`. The D-54 guard checks dpkg only (not containers, snaps or binaries), and only at provision time.
- **S11-21:** `install_template /etc/alt-backup/backup.env` overwrites the file on every run, so provider credentials an operator adds there (`backup.env:8`) are lost. Put provider credentials in a separate root/altbackup-only file referenced by a second `EnvironmentFile=`.
- **S11-22:** ransomware resistance (append-only or object-lock credentials for the job that writes backups, and a separate offline credential for `prune`) is already deferred as P11-F7 (Prompt 38). The EV-20 provider choice should require it, because today a host compromise can delete every off-server backup with the agent's own credentials.
- **S11-23:** the `database="alt_tenant_<key>"` label names schools in metrics and alert e-mails. This is not personal data and §19.2.4 requires per-school size, but list it in the module privacy note as accepted platform-internal data.

## Requirement coverage notes

- **§10 security:**
  - "Encrypted before leaving host": met by restic.
  - "Keys outside repository and backups, named-role access": met in design. Escrow is open as Q-121, and S11-9 should be fixed.
  - "Restores to isolated targets": met, apart from S11-3 and S11-4.
  - "Runbook scripts authorization-gated": met with the weaknesses in S11-8.
  - "No public monitoring endpoints": met.
- **§11 tenant isolation:** each tenant backup file holds one school, which is met. The other-database checksum check before and after a restore exists and is tested. S11-6 is the one path from one school into platform records.
- **D-45:** manual exports cannot be reached from the application. S11-12 adds defence in depth in the agent.

## Closure

S11-1 must be fixed, with its regression test, before merge. S11-2 to S11-13 should be fixed and tested before merge, or recorded as accepted risk by AfroLandTech. S11-2 and S11-8 must in any case be closed before the first production run (Prompt 43). Track the nits in the register.

## Re-review (2 December 2026)

- Inputs: `docs/evidence/PROMPT_11/REVIEW_RESOLUTION.md` and the working tree after the fixes. The re-review was read-only; the reviewer ran no tests.

### Verdict: Pass with non-blocking findings

**S11-1: closed.** `strip_definers` (`infra/backup/lib/restore.sh:58-61`) no longer applies the substitution to `INSERT INTO` lines. mysqldump writes every data row on an INSERT line and escapes newlines inside strings, so school text can no longer reach the substitution. The seeder stores backquoted "DEFINER" text across rows, and the point-in-time drill must reproduce it exactly against the expected checksums. That is an adequate regression test.

**S11-5: closed. The experiment is sufficient proof of the boundary.** `tests/backup/binlog-replay-isolation.sh` produces genuine row events. The table comes from `SHOW CREATE TABLE` of the live table, so it is identical. The same events are replayed twice as `alt_restore`, and the only difference between the two runs is the rewritten database name:
- into the live school: refused, and the live row count stays at 0;
- into a copy the account owns: applied, row count 1.

So the refusal can only come from the privilege check, not from replay mechanics. That MySQL reports the refused `BINLOG` statement as the generic ERROR 1105 does not matter, because the assertion is on the data, not the message. The `sql_log_bin=0` write to the central database is already covered: `q_restore` sets `sql_log_bin=0`, and "restore account cannot write the central database" uses `q_restore`. Two small additions would make the experiment complete (R-3).

**Should-fix items (S11-2 to S11-13): all closed.**
- **S11-2:** `RestoreVerifier::connect` reads the password from `ALT_RESTORE_PASSWORD_FILE` at connect time, so it never enters the config cache. The console-only guard is still in place.
- **S11-3:** the EXIT hook drops the copy on any failure, and `expire_copies` removes copies after 24 h.
- **S11-4:** Part B of the runbook now copies the verified data into a new `alt_tenant_*` database outside the restore scope.
- **S11-6:** identifiers are quoted with `qi` (backquote doubling) in `checksum_db` and in the event handling.
- **S11-7:** `sanitize` now also removes URL userinfo and every single-quoted value.
- **S11-8:**
  - `load_env` parses the environment file as allow-listed `KEY=VALUE` data, rejecting `$` and backquotes. The file cannot set `PLAN` or `RENDER_ROOT`.
  - `--plan` refuses `/` and non-empty directories. `RENDER_ROOT` is refused outside plan mode.
  - The record needs exact `Authorizes:`, `Host:` and `Valid until:` lines, and an expired record is refused.
  - The record must be on a remote branch, and `infra/` must be clean.
- **S11-9 to S11-13:** checked and closed:
  - S11-9: a read-only ACL on `storage/app` replaces the group membership.
  - S11-10: `alertmanager.yml` is now group `prometheus`.
  - S11-11: the runbook uses the interactive password prompt.
  - S11-12: the agent refuses a `manual` export unless an approver different from the requester is recorded, and the refusal is tested.
  - S11-13: `--operator` is required and is recorded together with the OS account.

**Nits:** fixed or tracked as the resolution table says.
- S11-18 and S11-22 → P11-F7, Prompt 38. They must be closed before go-live.
- S11-15 → P11-F3.
- S11-19 (development only) and S11-23 (school keys in metric labels): accepted.

**New changes:**
- **Metrics textfiles at mode 0644:** acceptable. They hold numeric gauges and database names only, with no credentials and no personal data, and the directories are not web-served.
- **`pid: host` for node-exporter in `compose.monitoring.yaml`:** acceptable for local development only. The container is `read_only`, has `cap_drop: ALL` and `no-new-privileges`, runs as a non-root user and has no published port. It can see host process names and command lines, but not other users' environments. The KVM 4 host runs node-exporter natively, so this setting must never be copied into a host-facing compose file (R-4).

### Remaining findings (all non-blocking)

- **R-1 (Should fix, before Prompt 43):** the gate's check that the record is on a remote branch uses local remote-tracking refs, which a local user can forge. Require the record's commit to be an ancestor of a freshly fetched `origin/main`, or signed by an allow-listed key. Apply the same check to `infra/`, because `git status` does not show committed but unpushed local changes.
- **R-2 (Nit):**
  - `expire_copies` only drops copies that have a `restore_drills` row. Also sweep any `alt_restore_*` schema older than the keep period that has no drill row.
  - When `APP_ENV=production`, refuse a non-empty `DB_RESTORE_PASSWORD` (the config fallback), so that only the file path is used.
- **R-3 (Nit):** extend the replay isolation test with UPDATE and DELETE row events, and assert that `own.sql` contains at least one `BINLOG` event.
- **R-4 (Nit):** add an infra test asserting that no host-facing artefact uses `pid: host`.

## Closure (re-review)

The Blocking finding and all Should-fix findings are closed. R-1 must be closed before the first run on the KVM 4 host. R-2 to R-4 and the follow-ups P11-F3 and P11-F7 are tracked in the register.
