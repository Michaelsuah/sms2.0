# shellcheck shell=bash
# Storage allocation directories matching §19.2.3 (initial planning allocation, revised from measurements):
# OS/application/logs ~25 GB; MySQL data and binary logs ~60 GB; local backup staging ~30 GB; map assets ~5 GB;
# documents and learning materials ~50 GB; at least 30 GB free. Disk alerts at 70% and 85% (alerts.yml).
step_storage() {
    run mkdir -p "$APP_DIR" "$STORAGE_ROOT/backup-staging" "$STORAGE_ROOT/maps" "$APP_DIR/storage/app/private" \
        /var/lib/node-exporter/textfile/backup /var/lib/node-exporter/textfile/app
    run chmod 700 "$STORAGE_ROOT/backup-staging"
    log "allocation (§19.2.3): MySQL /var/lib/mysql ~60 GB; staging $STORAGE_ROOT/backup-staging ~30 GB; maps $STORAGE_ROOT/maps ~5 GB; documents $APP_DIR/storage/app ~50 GB; keep 30 GB free"
}
