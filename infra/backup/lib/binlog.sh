# shellcheck shell=bash
# Binary log streaming and 15-minute off-server shipping (§19.3, D-36 RPO 1 hour; Prompt 11, ADR 0014).

binlog_files_on_server() { mysql --defaults-extra-file="$BACKUP_CNF" -N -B -e "SHOW BINARY LOGS"; }   # name size encrypted

# Continuous copy of the server's binary logs into local staging (mysqlbinlog --raw --stop-never). It resumes from the
# newest staged file, which it downloads again completely. Runs until killed; the daemon or systemd restarts it. Not
# exec'd, so the EXIT handler removes this process's option file (review: credential file leak).
binlog_stream() {
    local start
    start="$(find "$BINLOG_DIR" -maxdepth 1 -type f -name '*.[0-9]*' -printf '%f\n' | sort | tail -n 1)"
    [[ -n "$start" ]] || start="$(binlog_files_on_server | head -n 1 | cut -f1)"
    [[ "$start" =~ ^[A-Za-z0-9_.-]+$ ]] || fail "no binary log found on the server (is log_bin enabled?)"
    log "binlog stream from $start"
    mysqlbinlog --defaults-extra-file="$BACKUP_CNF" --read-from-remote-server --raw --stop-never \
        --connection-server-id="$ALT_BACKUP_SERVER_ID" --result-file="$BINLOG_DIR/" "$start"
}

# Time of the newest event in a binary log file (UTC, "YYYY-MM-DD HH:MM:SS"), or nothing.
binlog_last_event() {
    { mysqlbinlog "$1" 2>/dev/null || true; } | grep -E '^#[0-9]{6} +[0-9]{1,2}:[0-9]{2}:[0-9]{2} server id' | tail -n 1 \
        | sed -E 's/^#([0-9]{2})([0-9]{2})([0-9]{2}) +([0-9]{1,2}):([0-9]{2}):([0-9]{2}).*/20\1-\2-\3 \4:\5:\6/' \
        | awk '{ split($2, t, ":"); printf "%s %02d:%s:%s", $1, t[1], t[2], t[3] }' || true
}

# Close the current binary log, wait until the streamer holds every closed file completely, and ship the closed files
# to the off-server repository (encrypted by restic before they leave the host). The open file is never shipped: it
# may end in the middle of an event.
binlog_ship() {
    local closed name size staged waited=0 last='' last_event oldest active out
    run_start binlog scheduled "" ""
    mysql --defaults-extra-file="$BACKUP_CNF" -e "FLUSH BINARY LOGS" || fail "FLUSH BINARY LOGS failed"
    closed="$(binlog_files_on_server | head -n -1)"
    oldest="$(find "$BINLOG_DIR" -maxdepth 1 -type f -printf '%f\n' | sort | head -n 1)"
    while IFS=$'\t' read -r name size _; do
        [[ -n "$name" ]] || continue
        staged="$BINLOG_DIR/$name"
        # A file older than the oldest staged one was shipped before and then removed from local staging.
        if [[ ! -e "$staged" && -n "$oldest" && "$name" < "$oldest" ]]; then continue; fi
        while [[ ! -e "$staged" || $(stat -c %s "$staged") -lt $size ]]; do
            ((waited++ < 120)) || fail "the binlog stream has not caught up with $name (is the streamer running?)"
            sleep 1
        done
        last="$name"
    done <<<"$closed"
    [[ -n "$last" ]] || fail "no closed binary log to ship"
    active="$(binlog_files_on_server | tail -n 1 | cut -f1)"
    out="$(cd "$BINLOG_DIR" && restic backup --json --quiet --host "$ALT_BACKUP_SNAPSHOT_HOST" --tag kind:binlog \
        --exclude "$active" ${RESTIC_TIME:+--time "$RESTIC_TIME"} . | jq -r 'select(.message_type=="summary") | "\(.snapshot_id)\t\(.data_added)"')"
    [[ "$out" =~ ^[0-9a-f]{64}$'\t'[0-9]+$ ]] || fail "restic did not report a binlog snapshot"
    last_event="$(binlog_last_event "$BINLOG_DIR/$last")"
    run_finish "snapshot_id=$(sq "${out%%$'\t'*}")" "stored_bytes=${out##*$'\t'}" "binlog_file=$(sq "$last")" \
        "last_event_at=$([[ -n "$last_event" ]] && sq "$last_event" || echo NULL)"
    # Local staging copies older than the local retention are removed; the two newest files always stay.
    local old
    while IFS= read -r old; do
        if [[ -n "$old" && "$old" < "$last" ]]; then rm -f "${BINLOG_DIR:?}/$old"; fi
    done < <(find "$BINLOG_DIR" -maxdepth 1 -type f -mtime +"$ALT_BACKUP_BINLOG_LOCAL_DAYS" -printf '%f\n' | sort | head -n -2)
    log "shipped binary logs up to $last (newest event ${last_event:-unknown})"
}
