# Runbook — Backups (Prompt 11, ADR 0014)

Audience: AfroLandTech platform operators. Requirements BAK-01, EXP-01 (pipeline core), SEC-01, SEC-02; §19, §19.1, §19.3, D-36.

## What runs, and when

| What | When | Command (agent) | Record |
|---|---|---|---|
| Central database, full logical | Nightly 01:30 UTC | `alt-backup nightly` | `backup_runs` kind=central |
| Every school database, one export each | Nightly, same run, through the export pipeline | (inside `nightly`) | `export_jobs` trigger=scheduled + `backup_runs` kind=tenant |
| File storage | Nightly; weekly full on Sunday (`--force`) | (inside `nightly`) | kind=files |
| Retention 14 daily / 8 weekly / 12 monthly | After the nightly run | `alt-backup prune` | snapshots removed → `expired` |
| Binary logs off-server | Every 15 minutes | `alt-backup binlog-ship` (+ the `binlog-stream` service) | kind=binlog, `last_event_at` |
| Central backup before a structural deployment | Before migrations | `alt-backup central pre_deployment`, then `php artisan backup:assert-recent` | trigger=pre_deployment |
| Queued exports and restores | Every minute | `alt-backup work` | `export_jobs`, `restore_drills` |

Every artefact is encrypted by restic **before** it leaves the host and stored at the off-server destination
(EV-20). Local plain copies are deleted as soon as they are stored. Manual tenant exports do not exist until Prompt 13
(D-45 two-person approval).

## Daily check

- `php artisan backup:status` → every database `ok`; exit code 0.
- Alerts: BackupFailed, BackupMissing, BinlogShippingStale, BackupAgentDown, RestoreTestOverdue (docs/runbooks/monitoring-alerts.md#backups).

## When a backup fails

1. `php artisan backup:status` names the database; `backup_runs.error` holds a sanitized message.
2. Agent log: `journalctl -u 'alt-backup@*' --since today` (host) or `docker compose logs backup` (local).
3. Typical causes: off-server destination unreachable (network, credentials, quota); MySQL account changed; disk full
   in the staging directory.
4. Re-run the step: `sudo -u altbackup alt-backup nightly` (or `central`, `binlog-ship`). Confirm with `backup:status`.

## Local development

- `make init` creates the secrets (backup, restore, monitor passwords and the restic key) in `docker/secrets/`.
- Existing development volume: `make artisan cmd=migrate`, then `make backup-accounts` (creates the accounts and the
  record grants), then `make up`. The `backup` container runs the agent's daemon loop (stream, 15-minute shipping,
  nightly at 01:30 UTC or on first start of the day); the `offsite` container is the simulated provider.
- Tests and drill: `make backup-test`.

## Production accounts (operator, once; never in the repository)

Run as the MySQL root user on the host. Passwords: long random values, letters/digits/`._-` only, stored as files in
`/etc/alt-backup/secrets/` (owner `altbackup`, mode 0400) and in the AfroLandTech password manager.

```sql
CREATE USER 'alt_backup'@'localhost' IDENTIFIED BY '<from secrets>';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT, RELOAD, REPLICATION CLIENT, REPLICATION SLAVE ON *.* TO 'alt_backup'@'localhost';
GRANT INSERT, UPDATE ON alt_central.backup_runs TO 'alt_backup'@'localhost';
GRANT INSERT, UPDATE ON alt_central.export_jobs TO 'alt_backup'@'localhost';
GRANT UPDATE ON alt_central.restore_drills TO 'alt_backup'@'localhost';
GRANT UPDATE ON alt_central.tenant_export_downloads TO 'alt_backup'@'localhost';   -- Prompt 13 (D13-1), after the Prompt 13 migration
CREATE USER 'alt_restore'@'localhost' IDENTIFIED BY '<from secrets>';
GRANT ALL PRIVILEGES ON `alt\_restore\_%`.* TO 'alt_restore'@'localhost';
GRANT REPLICATION_APPLIER, SESSION_VARIABLES_ADMIN ON *.* TO 'alt_restore'@'localhost';
CREATE USER 'alt_monitor'@'localhost' IDENTIFIED BY '<from secrets>' WITH MAX_USER_CONNECTIONS 3;
GRANT PROCESS, REPLICATION CLIENT ON *.* TO 'alt_monitor'@'localhost';
```

`backup:restore-tenant` reads the restore password from the file named by `ALT_RESTORE_PASSWORD_FILE` at the moment it
connects (security review S11-2). Never put `DB_RESTORE_PASSWORD` in the production environment file: PHP-FPM and
`config:cache` would see it. The verifier refuses to run outside the console. `/etc/mysql/sms20-monitor.cnf`
(`[client]` user and password of `alt_monitor`, mode 0640, group `prometheus`) is read by mysqld-exporter.
Off-server provider credentials, if the repository needs any (EV-20), go in `/etc/alt-backup/provider.env` (owned by
root, mode 0600): the provisioning never overwrites that file.

`alt_backup` can read every school: it is as sensitive as the root account. Its password exists only on the agent.
