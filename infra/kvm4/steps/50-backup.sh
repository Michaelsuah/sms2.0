# shellcheck shell=bash
# Backup agent (ADR 0014): the same scripts as the local container, run by systemd timers. The MySQL accounts and the
# secret files are created by the operator (docs/runbooks/backup-and-restore.md), never by this script.
step_backup() {
    id altbackup >/dev/null 2>&1 || run adduser --system --group --home "$STORAGE_ROOT/backup-staging" --shell /usr/sbin/nologin altbackup
    # Read-only access to storage/app ONLY (security review S11-9: membership of the application group could expose the
    # application's environment file, which holds the keys that decrypt the backups).
    apt_install acl
    run setfacl -R -m u:altbackup:rX "$APP_DIR/storage/app"
    run setfacl -R -d -m u:altbackup:rX "$APP_DIR/storage/app"
    run install -d -m 0755 /opt/alt-backup/bin /opt/alt-backup/lib
    run install -m 0555 "$REPO_ROOT/infra/backup/bin/alt-backup" /opt/alt-backup/bin/alt-backup
    local f
    for f in "$REPO_ROOT"/infra/backup/lib/*.sh; do run install -m 0444 "$f" /opt/alt-backup/lib/; done
    run chown altbackup:altbackup "$STORAGE_ROOT/backup-staging" /var/lib/node-exporter/textfile/backup
    # Prompt 13 (D13-1): encrypted export download bundles. The agent writes them; the application reads each once and
    # deletes it. Nothing else of storage/app is writable by the agent.
    run install -d -m 0770 -o "$APP_USER" -g "$APP_USER" "$APP_DIR/storage/app/platform-exports"
    run setfacl -m u:altbackup:rwx -d -m u:altbackup:rwx -d -m u:"$APP_USER":rwx "$APP_DIR/storage/app/platform-exports"
    run install -d -m 0755 /etc/alt-backup/keys
    install_template /etc/alt-backup/backup.env 640 backup.env
    # Provider credentials (EV-20) live in a separate file the operator owns; provisioning never overwrites it.
    if [[ "$PLAN" != 1 && ! -e /etc/alt-backup/provider.env ]]; then install_content /etc/alt-backup/provider.env 600 "# Off-server provider credentials (EV-20), if the repository needs any."; fi
    for f in mysql_backup_password mysql_restore_password restic_password; do
        [[ "$PLAN" == 1 || -s "/etc/alt-backup/secrets/$f" ]] || die "/etc/alt-backup/secrets/$f is missing (docs/runbooks/backup-key-management.md)"
    done
    # The export PUBLIC key (D13-1). Without it downloads are refused (fail closed); exports and backups still run.
    [[ "$PLAN" == 1 || -s /etc/alt-backup/keys/export-public-key.pem ]] || log "WARNING: /etc/alt-backup/keys/export-public-key.pem is missing: export downloads are refused until it is installed (docs/runbooks/offboard-a-school.md)"
    command -v mysqlbinlog >/dev/null 2>&1 || [[ "$PLAN" == 1 ]] || die "mysqlbinlog is missing: install mysql-client 8.4 from the MySQL APT repository"
    for f in alt-backup-stream.service alt-backup@.service alt-backup-nightly.timer alt-backup-binlog.timer alt-backup-work.timer alt-backup-metrics.timer; do
        install_template "/etc/systemd/system/$f" 644 "systemd/$f"
    done
    if changed /etc/systemd/system; then run systemctl daemon-reload; fi
    run systemd-run --uid=altbackup --gid=altbackup --wait --pipe --property=EnvironmentFile=/etc/alt-backup/backup.env /opt/alt-backup/bin/alt-backup init-repo
    run systemctl enable --now alt-backup-stream.service alt-backup-nightly.timer alt-backup-binlog.timer alt-backup-work.timer alt-backup-metrics.timer
}
