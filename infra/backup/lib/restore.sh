# shellcheck shell=bash
# Single-school restore into an ISOLATED database (§19, §19.3; Prompt 11 task 4, ADR 0014).
#
# A restore never writes to a live database: it runs as the MySQL account alt_restore, which has privileges only on
# `alt\_restore\_%` schemas. Restoring over a live school is a separate, authorized runbook step
# (docs/runbooks/restore-single-school.md), never done by this agent. The target name comes from the restore_drills
# row and must be alt_restore_<ULID>.

drill_set() {   # id assignments...
    local id="$1"; shift
    q "UPDATE restore_drills SET $(IFS=,; printf '%s' "$*"), updated_at=UTC_TIMESTAMP(6) WHERE id='$id'" >/dev/null
}

drop_copy() {   # target
    if [[ "$1" =~ ^alt_restore_[0-9a-hjkmnp-tv-z]{26}$ ]]; then q_restore -e "DROP DATABASE IF EXISTS \`$1\`" || true; fi
}

DRILL_ID=""; DRILL_TARGET=""
# On any failure: record it on the drill (unless something else already ended it) and drop the half-restored copy,
# which may hold a full school's data (review should-fix 2, S11-3).
record_drill_failure() {   # rc
    if (($1 != 0)) && [[ -n "$DRILL_ID" ]]; then
        q "UPDATE restore_drills SET status='failed', error=$(sq "$(printf '%s' "${LAST_ERR:-restore failed}" | sanitize)"), updated_at=UTC_TIMESTAMP(6)
           WHERE id='$DRILL_ID' AND status IN ('requested','restoring')" >/dev/null || true
        drop_copy "$DRILL_TARGET"
        rm -rf "${STAGING:?}/restore-$DRILL_ID"
    fi
}

# Checksums of every database except the one being restored and the restore targets: central plus all schools.
checksum_others() {   # excluded_database -> JSON {"db":{...}}
    local db out='{}' dbs sums
    dbs="$(printf '%s\n' "$ALT_BACKUP_CENTRAL_DB"; q "SELECT \`database\` FROM tenant_databases WHERE status='ready' ORDER BY \`database\`")"
    while IFS= read -r db; do
        if ! valid_db "$db" || [[ "$db" == "$1" ]]; then continue; fi
        sums="$(checksum_db "$db")"
        out="$(jq -c --arg db "$db" --argjson v "$sums" '. + {($db): $v}' <<<"$out")"
    done <<<"$dbs"
    [[ "$out" != '{}' ]] || fail "no database could be checksummed"
    printf '%s' "$out"
}

# Restores binlog snapshots (newest first) into dir until it holds start_file.
fetch_binlogs() {   # dir start_file
    local dir="$1" start="$2" snap snaps
    snaps="$(restic snapshots --json --tag kind:binlog | jq -r 'sort_by(.time) | reverse | .[].id')"
    while IFS= read -r snap; do
        [[ "$snap" =~ ^[0-9a-f]{64}$ ]] || continue
        restic restore --quiet "$snap" --target "$dir" >/dev/null
        if [[ -e "$dir/$start" ]]; then return 0; fi
    done <<<"$snaps"
    fail "binary log $start is not in the off-server repository"
}

# Removes object definers from schema statements only. mysqldump writes every data row on an INSERT line (newlines
# inside values are escaped), so INSERT lines are never touched: a school's own text can never be altered by this
# (security review S11-1, regression test in tests/backup/run.sh).
strip_definers() {   # file
    # shellcheck disable=SC2016 # backquotes are literal MySQL identifier quotes
    sed -i -E '/^INSERT INTO /!s/DEFINER=`[^`]+`@`[^`]+`//g' "$1"
}

restore_drill() {   # drill_id   (top level of its own process)
    local id="$1" row tenant pit target others src run snap sum coords_file coords_pos dir t0 before=''
    valid_ulid "$id" || fail "invalid drill id"
    [[ -n "${RESTORE_CNF:-}" ]] || fail "the restore account secret is not available"
    [[ "$(q "UPDATE restore_drills SET status='restoring', started_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='requested'; SELECT ROW_COUNT()")" == 1 ]] || return 0
    DRILL_ID="$id"; EXIT_HOOKS+=(record_drill_failure)
    t0=$(date +%s)
    row="$(q "SELECT r.tenant_id, COALESCE(DATE_FORMAT(r.point_in_time, '%Y-%m-%d %H:%i:%s'), 'latest'), r.target_database, r.verify_others, d.database
              FROM restore_drills r JOIN tenant_databases d ON d.tenant_id = r.tenant_id WHERE r.id='$id'")"
    IFS=$'\t' read -r tenant pit target others src <<<"$row"
    if [[ "$pit" == latest ]]; then pit=''; fi   # a sentinel, because bash read merges adjacent tabs
    if ! valid_db "${src:-}" || [[ ! "${target:-}" =~ ^alt_restore_[0-9a-hjkmnp-tv-z]{26}$ ]]; then
        fail "target must be an alt_restore_<ULID> database and the school must be in the registry"
    fi
    DRILL_TARGET="$target"

    # The newest successful dump of this school that finished at or before the point in time.
    local cond=""
    if [[ -n "$pit" ]]; then cond="AND finished_at <= $(sq "$pit")"; fi
    IFS=$'\t' read -r run snap sum coords_file coords_pos <<<"$(q "SELECT id, snapshot_id, checksum_sha256, COALESCE(binlog_file, '-'), COALESCE(binlog_position, 0)
        FROM backup_runs WHERE kind='tenant' AND tenant_id='$tenant' AND status='succeeded' $cond ORDER BY finished_at DESC LIMIT 1")"
    if ! valid_ulid "${run:-}" || [[ ! "${snap:-}" =~ ^[0-9a-f]{64}$ ]]; then
        fail "no successful backup of this school before the requested point in time"
    fi
    if [[ "$coords_file" == - ]]; then coords_file=''; fi
    drill_set "$id" "source_backup_run_id='$run'"

    if [[ "$others" == 1 ]]; then before="$(checksum_others "$src")"; fi

    dir="$STAGING/restore-$id"; mkdir -p "$dir/binlog"
    restic dump "$snap" "/$src.sql" > "$dir/dump.sql" || fail "could not read the backup from the repository"
    [[ "$(sha256sum "$dir/dump.sql" | cut -d' ' -f1)" == "$sum" ]] || fail "backup checksum does not match the recorded SHA-256"
    strip_definers "$dir/dump.sql"
    # Scheduled events are created disabled, so nothing in the copy runs before it is checked (review nit).
    sed -i -E '/^INSERT INTO /!{/ EVENT /s/ ENABLE / DISABLE /g}' "$dir/dump.sql"

    q_restore -e "CREATE DATABASE \`$target\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || fail "could not create $target"
    q_restore "$target" < "$dir/dump.sql" 2>"$dir/err" || fail "loading the backup failed: $(tail -n 2 "$dir/err")"

    # Point-in-time recovery: replay this school's events from the dump's binlog coordinates, rewritten to the target.
    local applied=0 last_event=''
    if [[ -n "$coords_file" ]]; then
        fetch_binlogs "$dir/binlog" "$coords_file"
        local files=() f n prev=''
        while IFS= read -r f; do
            if [[ "$f" < "$coords_file" ]]; then continue; fi
            n=$((10#${f##*.}))
            if [[ -n "$prev" && $n -ne $((prev + 1)) ]]; then fail "binary log chain has a gap before $f"; fi
            prev=$n; files+=("$dir/binlog/$f")
        done < <(find "$dir/binlog" -maxdepth 1 -type f -name '*.[0-9]*' -printf '%f\n' | sort)
        local stop=()
        if [[ -n "$pit" ]]; then stop=(--stop-datetime="$(date -u -d "$pit UTC + 1 second" '+%F %T')"); fi
        # --rewrite-db is applied BEFORE --database, so the filter names the rewritten (target) database. GTIDs are not
        # used by this platform (gtid_mode OFF); --skip-gtids keeps a replay correct even if that ever changes.
        mysqlbinlog --rewrite-db="$src->$target" --database="$target" --skip-gtids --start-position="$coords_pos" "${stop[@]}" \
            "${files[@]}" > "$dir/replay.sql" 2>"$dir/err" || fail "reading the binary logs failed: $(tail -n 2 "$dir/err")"
        q_restore < "$dir/replay.sql" 2>"$dir/err" || fail "applying the binary logs failed: $(tail -n 2 "$dir/err")"
        applied=${#files[@]}
        local newest
        newest="$(nn "$(q "SELECT DATE_FORMAT(MAX(last_event_at), '%Y-%m-%d %H:%i:%s') FROM backup_runs WHERE kind='binlog' AND status='succeeded'")")"
        if [[ -n "$pit" ]]; then
            # A point in time later than the newest shipped event cannot be reached: say so instead of pretending.
            if [[ -z "$newest" || "$newest" < "$pit" ]]; then fail "the point in time is after the newest shipped binary log event (${newest:-none})"; fi
            last_event="$pit"
        else
            # "Latest": everything shipped is recovered; the data-loss window ends at the newest shipped event.
            last_event="$newest"
        fi
    fi

    # The restored copy must never act on its own: scheduled events are disabled.
    local ev events
    events="$(q_restore -e "SELECT event_name FROM information_schema.events WHERE event_schema='$target'")"
    while IFS= read -r ev; do
        if [[ -n "$ev" ]]; then q_restore -e "ALTER EVENT $(qi "$target").$(qi "$ev") DISABLE"; fi
    done <<<"$events"

    local sums; sums="$(checksum_db "$target" "$RESTORE_CNF")"
    local sets=("status='restored'" "restored_at=UTC_TIMESTAMP(6)" "restore_seconds=$(($(date +%s) - t0))"
        "binlog_files_applied=$applied" "checksums=$(sq "$sums")")
    if [[ -n "$last_event" ]]; then sets+=("last_event_at=$(sq "$last_event")"); fi
    if [[ "$others" == 1 ]]; then
        local after; after="$(checksum_others "$src")"
        sets+=("others_unchanged=$([[ "$(jq -S -c . <<<"$before")" == "$(jq -S -c . <<<"$after")" ]] && echo 1 || echo 0)")
    fi
    rm -rf "${dir:?}"
    # Only a drill still "restoring" becomes "restored": a drill the application already ended (timed out) stays as it
    # is, and its copy is dropped (review should-fix 3).
    local updated
    updated="$(q "UPDATE restore_drills SET $(IFS=,; printf '%s' "${sets[*]}"), updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='restoring'; SELECT ROW_COUNT()")" \
        || fail "could not record the restore result"
    if [[ "$updated" != 1 ]]; then
        drop_copy "$target"
        log "restore $id finished after the drill was ended elsewhere; the copy was dropped"
        return 0
    fi
    log "restored school database into $target ($applied binary log file(s) applied)"
}

# Kept or failed isolated copies are dropped after ALT_BACKUP_RESTORE_KEEP_HOURS (§18 data minimisation, S11-3).
expire_copies() {
    local target dropped=0 targets
    targets="$(q "SELECT target_database FROM restore_drills WHERE status IN ('restored','verified','failed')
                    AND updated_at < UTC_TIMESTAMP(6) - INTERVAL $((ALT_BACKUP_RESTORE_KEEP_HOURS)) HOUR")"
    while IFS= read -r target; do
        [[ "$target" =~ ^alt_restore_[0-9a-hjkmnp-tv-z]{26}$ ]] || continue
        [[ "$(q_restore -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$target'")" == 1 ]] || continue
        drop_copy "$target"
        q "UPDATE restore_drills SET status=IF(status='failed', 'failed', 'cleaned'), updated_at=UTC_TIMESTAMP(6) WHERE target_database=$(sq "$target")" >/dev/null
        dropped=$((dropped + 1))
    done <<<"$targets"
    # Orphans (security review R-2): an alt_restore_* database without any restore_drills row is never in use, because a
    # drill row always exists before its copy is created.
    local existing
    existing="$(q_restore -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name LIKE 'alt\\_restore\\_%'")"
    while IFS= read -r target; do
        [[ "$target" =~ ^alt_restore_[0-9a-hjkmnp-tv-z]{26}$ ]] || continue
        if [[ "$(q "SELECT COUNT(*) FROM restore_drills WHERE target_database=$(sq "$target")")" == 0 ]]; then
            drop_copy "$target"; dropped=$((dropped + 1))
        fi
    done <<<"$existing"
    if ((dropped > 0)); then log "dropped $dropped expired or orphaned isolated copies"; fi
}

process_restores() {
    local id failed=0 ids
    ids="$(q "SELECT id FROM restore_drills WHERE status='requested' ORDER BY created_at, id")"
    while IFS= read -r id; do
        valid_ulid "$id" || continue
        if ! "$SELF" restore-one "$id"; then failed=$((failed + 1)); fi
    done <<<"$ids"
    if [[ -n "${RESTORE_CNF:-}" ]]; then expire_copies; fi
    ((failed == 0)) || fail "$failed restore(s) failed"
}
