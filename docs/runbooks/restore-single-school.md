# Runbook — Restore one school (Prompt 11, ADR 0014)

Audience: AfroLandTech platform operators. BAK-02, §19, §19.3, D-36: one school restored within **4 hours** (RTO),
at most **1 hour** of database data loss (RPO). Monthly restore test of one randomly chosen school into an isolated
environment, results recorded (§19.3).

A restore **never** writes over a live school. It always creates a new isolated database `alt_restore_<id>`; the MySQL
account used (`alt_restore`) has rights on nothing else. Replacing a live school with a restored copy is Part B, a
separate step that needs written authorization.

## Part A — restore into an isolated database (tests, drills, investigations)

1. Choose the school (monthly test: at random, e.g. `php artisan tenants:list` and pick one) and the point in time
   (UTC, `YYYY-MM-DD HH:MM:SS`), or none for "as late as possible".
2. Start a timer. Run, as the operator on the host (CLI only). The restore password is read from the operator-only
   file named by `ALT_RESTORE_PASSWORD_FILE`, never from the application's environment file or the config cache:

   ```
   ALT_RESTORE_PASSWORD_FILE=/etc/alt-backup/secrets/mysql_restore_password \
   php artisan backup:restore-tenant <school key or code> ['<point in time>'] \
       --reason="Monthly restore test <month>" --smoke-user=<username> --report=/tmp/restore-<school>.json
   ```

   The command asks for the smoke-login password; never type it on the command line, where shell history keeps it.

   Without `--smoke-user` the smoke check is structural (an active account with a recognised password hash).
   Add `--verify-others` only on a quiet system (it checksums every other database before and after).
   Add `--keep` to keep the copy for inspection; drop it afterwards (see below).
3. The command waits for the backup agent (it runs queued restores every minute), then verifies and prints:
   source backup, binlog files applied, newest event recovered, restore and total time against the 4-hour RTO,
   data-loss window against the 1-hour RPO, checksums, smoke login, decryption check, other databases unchanged.
4. Record the result: the row in `restore_drills` is the record. For the monthly test, add a line to
   `docs/evidence/dr/restore-tests.md` (date, school, times, verdict, operator). A human confirms the timing (Prompt 11 §13).
5. The agent drops a kept copy after `ALT_BACKUP_RESTORE_KEEP_HOURS` (24 h) and a failed restore drops its own copy.
   Drop a kept copy sooner as the `alt_restore` account (`DROP DATABASE alt_restore_<id>`): it holds a full school's data.

A restore waits while the nightly backup holds the agent's main lock; that wait counts against the 4-hour RTO, so
avoid starting an urgent restore just after 01:30 UTC, or stop the nightly first (`systemctl stop alt-backup@nightly`).
If the agent is down the command records the drill as failed after `ALT_BACKUP_RESTORE_WAIT_SECONDS` (default 4 h).

## Part B — replace a live school with a restored copy (authorized step only)

Only after a written AfroLandTech authorization (record in the deployments folder of `docs/decisions/`) naming the
school, the reason and the point in time, and after the school has been told (§9.10 lifecycle, D-46 notice rules).

1. Part A with `--keep` and the agreed point in time; the drill must be `verified`.
2. Put the school in maintenance (Prompt 13 lifecycle tooling; until then, stop its access by status).
3. Take a fresh backup of the live school database (`alt-backup work` after queuing an export; Prompt 13 adds the
   command), so the replacement itself can be undone.
4. As MySQL root, copy the verified data into a **new school database outside the restore scope**. Never point a school
   at an `alt_restore_*` database: the restore account could drop it (security review S11-4). Create
   `alt_tenant_<key>_r<date>`, load a dump of the verified copy into it, recreate the triggers with the school's own MySQL
   user as definer and grant that user the new schema only. Then point `tenant_databases.database` at the new database
   (TEN-10: a registry change, not a code change). Keep the old database until the school confirms; drop the
   `alt_restore_*` copy.
5. Smoke-test the school's sign-in through the application, re-enable access, record the timings.

## Measured local drill

docs/evidence/dr/ holds the Prompt 11 drill (timings, data-loss window, checksums, other schools unchanged).
