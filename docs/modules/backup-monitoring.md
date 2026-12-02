# Backup, restore and monitoring (Prompt 11)

Requirements: BAK-01, BAK-02, EXP-01 (pipeline core), INF-01, INF-02, INF-03, SEC-01 (backups), SEC-02, OPS-06.
Decisions: ADR 0014 (backup tooling), ADR 0015 (monitoring), ADR 0016 (provisioning scripts).
Runbooks: `docs/runbooks/` backup-and-restore, restore-single-school, restore-full-platform, backup-key-management,
monitoring-alerts, kvm4-provisioning.

## Shape

```
          control plane (Laravel)                         data plane (backup agent, infra/backup)
  backup:restore-tenant ─┐                         ┌─ nightly: central + every school + files + retention
  TenantExportPipeline ──┼──> central tables <─────┼─ every 15 min: binlog shipping
  RestoreVerifier <──────┘   backup_runs           ├─ every minute: queued exports and restores
  monitoring:write-metrics   export_jobs           └─ restic ──encrypted──> off-server repository (EV-20)
                             restore_drills
                             issuance_holds (Q-023)
```

- **Agent** (`infra/backup/bin/alt-backup`, image `docker/backup/Dockerfile`): mysqldump/mysqlbinlog/restic. MySQL
  accounts `alt_backup` (read all, write only the three record tables) and `alt_restore` (only `alt_restore_*`).
  Locally the `backup` service runs `alt-backup daemon`; on the host systemd timers run the same commands.
- **Application** (`app/Modules/Backup`): models `BackupRun` (read-only for the app), `ExportJob`, `RestoreDrill`;
  `TenantExportPipeline` (pre-deletion requests; manual refused until Prompt 13); `RestoreRequests`;
  `RestoreVerifier` (the only user of the `restore_verification` connection); commands `backup:restore-tenant`,
  `backup:status`, `backup:assert-recent`. No route, menu or Livewire component.
- **Issuance hold** (`app/Support/Issuance`): every central dump ends with a hold insert; `CodeAllocator` refuses while a
  hold is active; `registries:release-issuance-hold` releases it with evidence, moving counters forward first.
- **Monitoring** (`app/Modules/Monitoring`, `infra/monitoring`, `compose.monitoring.yaml`): Prometheus, Alertmanager,
  node/mysqld/redis/blackbox exporters; application and backup signals as textfiles; 31 alerts, each with a firing and
  a quiet test. Nothing published.
- **Provisioning** (`infra/kvm4`): idempotent, `--plan` mode, authorization-gated, D-54 guard.

## Commands

| Command | What |
|---|---|
| `make backup-test` | Agent tests and the single-school restore drill (test stack) |
| `make monitoring-test` | promtool/amtool checks and the alert unit tests |
| `make monitoring-up` / `monitoring-drill` / `monitoring-alerts` | Local stack, live alert drill, current alerts |
| `make infra-test` | KVM 4 scripts: ShellCheck, plan rendering, gate refusals |
| `make backup-accounts` | Create the backup/restore/monitor MySQL accounts on an existing dev volume (after migrations) |
| `php artisan backup:status` | Newest backup per database; exit 1 on failed or stale |
| `php artisan backup:restore-tenant <school> [time]` | Isolated restore + verification (runbook restore-single-school) |
| `php artisan backup:assert-recent` | Pre-deployment gate |
| `php artisan registries:release-issuance-hold` | List or release the Q-023 hold |
