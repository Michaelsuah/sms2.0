# Runbook — Hostinger KVM 4 provisioning (Prompt 11, ADR 0016)

Audience: AfroLandTech platform operators. **Claude Code never runs this against a real server.** A real run needs an
**authorization record** written and committed by AfroLandTech in the deployments folder of `docs/decisions/`, whose
file name contains `AUTHORIZED` and which names `infra/kvm4/provision.sh` and the target host (CLAUDE.md rule 8,
EV-21). The script refuses to run without one, and the Claude Code hook blocks remote access. Production provisioning
happens in Prompt 43; staging only if AfroLandTech provides a staging VPS **and** a record (EV-20).

Server: Hostinger KVM 4, 4 vCPU, 16 GB RAM, 200 GB NVMe, Ubuntu Server (D-05, §9.6). No school count or concurrency
figure is claimed for it until load tests measure one (§19.2.4).

## What the scripts do

`infra/kvm4/provision.sh` is **idempotent**: re-running it changes only what differs. `--plan` renders everything into a
scratch directory and prints each command without changing anything (`make infra-test` uses it).

| Step | Contents |
|---|---|
| `hardening` | Admin user (sudo) with **SSH keys only** (no passwords, no root login, `AllowUsers`); **UFW** deny incoming except 22/80/443; **fail2ban** (sshd, nginx-limit-req); **unattended** security upgrades (no automatic reboot: reboots are scheduled outside school hours, D-37) |
| `packages` | Nginx, **certbot**, **PHP-FPM** ${PHP_VERSION} and extensions, Redis, Supervisor, restic, Prometheus packages. MySQL 8.4 LTS comes from the MySQL APT repository (step 3 below) |
| `storage` | Directories matching the **§19.2.3** allocation: MySQL data and binary logs ~60 GB (`/var/lib/mysql`); local backup staging ~30 GB (`/srv/sms20/backup-staging`); map assets ~5 GB (`/srv/sms20/maps`); documents and learning materials ~50 GB (`/srv/sms20/app/storage/app`); OS/application/logs ~25 GB; at least 30 GB free. Disk alerts at 70 % and 85 % |
| `services` | MySQL tuned from **measurements** (`innodb_buffer_pool_size`, `max_connections` are required inputs, never defaults), bound to 127.0.0.1, binary logging on; **Redis** bound to localhost with measured `maxmemory` and `noeviction`; PHP-FPM pool with `clear_env` (no provisioning or restore secret in PHP-FPM, decision D5-2); Nginx site + TLS by certbot; **Supervisor** programs per queue: **notifications, sync, billing, aggregation, reports, default**; the Laravel **scheduler** cron (every minute); **logrotate** (14 days) |
| `backup` | Backup agent in `/opt/alt-backup`, `/etc/alt-backup/backup.env`, systemd **backup timers**: binlog stream (service), binlog shipping every 15 min, nightly at 01:30 UTC, work queue every minute, metrics every 5 min (ADR 0014) |
| `monitoring` | The **monitoring** agent and stack: Prometheus, Alertmanager, node/mysqld/redis/blackbox exporters, all on 127.0.0.1; the same rules as tested locally; Alertmanager recipients and relay from the environment file (ADR 0015) |

**D-54:** live audio/video (Jitsi Meet, D-53) **never** runs on this host, in the pilot or in production. It runs on a
separate media server (§10.11.9, §19.2.2). The script stops if it finds a live media package.

## Procedure

1. **Authorization.** AfroLandTech writes, commits and **pushes** the record (`<date>-AUTHORIZED-<purpose>.md` in the
   deployments folder of `docs/decisions/`). Besides who authorizes and why, it must contain these exact lines:

   ```
   Authorizes: infra/kvm4/provision.sh
   Host: <target host name>
   Valid until: YYYY-MM-DD
   ```

   The script refuses a record that is uncommitted, not on a remote branch, expired, or that does not name this script
   and this exact host name, and it refuses to run if `infra/` has local changes. Prompt 43 may extend the format.
2. **Inputs** (EV-20): copy `infra/kvm4/provision.env.example` to `/etc/sms20/provision.env` (root, 0600) and fill in
   the host name, admin user and public key, domain, certbot e-mail, off-server repository, alert recipients and relay,
   and the **measured** sizes. The `MEASURE-ME` markers must be replaced: the script refuses them.
3. **MySQL 8.4 LTS** from the MySQL APT repository (`mysql-apt-config`, choose 8.4 LTS), packages `mysql-server` and
   `mysql-client` (the client provides `mysqlbinlog`). Check `mysql --version` reports 8.4.
4. **Plan:** `sudo infra/kvm4/provision.sh --plan --env=/etc/sms20/provision.env`. Review the rendered files.
5. **Run:** `sudo infra/kvm4/provision.sh --env=/etc/sms20/provision.env --authorization=docs/decisions/<deployments folder>/<record>.md`.
   Keep a second SSH session open while the SSH and UFW settings are applied.
6. **Accounts and secrets** (docs/runbooks/backup-and-restore.md §Production): `alt_backup`, `alt_restore`, `alt_monitor`,
   the restic key with its escrow copy (docs/runbooks/backup-key-management.md), `/etc/mysql/sms20-monitor.cnf`. Re-run
   step 5 (it continues where it stopped).
7. **Application** deployment and migrations: Prompt 43 runbook (not part of provisioning). Take a pre-deployment
   central backup first (`alt-backup central pre_deployment`, then `php artisan backup:assert-recent`).

## Verification checklist (INF-01)

| Check | Command / expected |
|---|---|
| SSH keys only | `sshd -T \| grep -E 'passwordauthentication\|permitrootlogin'` → `no` / `no` |
| Firewall | `ufw status` → only 22, 80, 443 |
| fail2ban | `fail2ban-client status` lists sshd |
| TLS | `curl -sI https://<domain>/up` → 200; certificate valid; `certbot renew --dry-run` |
| PHP-FPM / Nginx | `/up` answers; `nginx -t` |
| MySQL | `mysql -e "SELECT @@innodb_buffer_pool_size, @@log_bin, @@bind_address"` → measured value, 1, 127.0.0.1 |
| Redis | `redis-cli CONFIG GET maxmemory-policy` → noeviction; listening on 127.0.0.1 only (`ss -ltn`) |
| Queues | `supervisorctl status` → six `sms20-*` programs RUNNING |
| Scheduler | `/var/log/sms20/scheduler.log` updated every minute |
| Backups | `systemctl list-timers 'alt-backup*'`; `systemctl status alt-backup-stream`; after the first night `php artisan backup:status` |
| Monitoring | `ss -ltn` shows 9090/9093/9100/9104/9115/9121 on 127.0.0.1 only; through an SSH tunnel Prometheus shows all targets up; the Watchdog e-mail arrives |
| Restore | A single-school restore drill (docs/runbooks/restore-single-school.md) before the first school (§33.6) |
| D-54 | No live media package or service on this host |
