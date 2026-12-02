# Runbook — Restore the whole platform on a replacement VPS (Prompt 11, ADR 0014)

Audience: AfroLandTech platform operators. §19.3, D-36: the entire platform on a replacement VPS within **8 hours**;
databases lose at most 1 hour, file storage at most 24 hours. A quarterly full-platform drill is required (§19.3;
scheduled from Prompt 39). Production actions need an AfroLandTech authorization record (CLAUDE.md rule 8).

The backup agent is plain bash + MySQL client tools + restic, so this works before the application is installed.

## Inputs you must have (kept outside the VPS)

- The restic repository location and its credentials (EV-20) and the **restic key** from escrow
  (docs/runbooks/backup-key-management.md). Without the key every backup is unreadable.
- The application key and the sensitive-field key (`APP_KEY`, `ALT_FIELD_ENCRYPTION_KEY`) from escrow: without them
  encrypted fields (MFA secrets, identity documents) cannot be read.
- The authorization record for the rebuild.

## Steps (target times)

| # | Step | Target |
|---|---|---|
| 1 | New KVM 4 VPS; `infra/kvm4/provision.sh` (runbook kvm4-provisioning) with the same domain; DNS to the new address | 1 h 30 |
| 2 | Restic key and repository credentials into `/etc/alt-backup/secrets/`; `restic snapshots` lists the backups | 15 min |
| 3 | Central database: `restic dump <newest kind:central snapshot> /alt_central.sql > central.sql`; check the SHA-256 against the record printed by `restic snapshots` tags / the old `backup_runs` (also inside the dump of the central DB); `mysql -e 'CREATE DATABASE alt_central'`; `mysql alt_central < central.sql` | 30 min |
| 4 | Every school: for each `db:alt_tenant_*` tag, the newest snapshot → `CREATE DATABASE`, load, recreate the school's MySQL user from `tenant_databases` (operator reads the encrypted password with the application key) and grant it its own schema only | 2–3 h (measure) |
| 5 | Binary logs: restore all `kind:binlog` snapshots into one directory; for each database replay from the dump's `SOURCE_LOG_FILE/POS` (head of each dump) with `mysqlbinlog --database=<db> <files> \| mysql` (same name, so no rewrite) | 1 h |
| 6 | Files: `restic restore <newest kind:files snapshot> --target /srv/sms20/app/storage/app` | 30 min |
| 7 | Application release (Prompt 43 runbook), keys from escrow, `php artisan backup:status`, sign in as a platform user and as one school user per sample school | 1 h |
| 8 | Re-create the backup/monitoring accounts, start the timers, confirm the first binlog shipment and the Watchdog e-mail | 15 min |

Record every step's actual time in `docs/evidence/dr/platform-drill-<date>.md`. The quarterly drill runs this on a
staging VPS (or locally against a fresh Docker volume) and compares with the 8-hour target.
