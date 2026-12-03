# shellcheck shell=bash
# Logical backups of exactly one database per run (§19.1, §19.3), the tenant export pipeline, file storage and
# retention (Prompt 11, ADR 0014). Each function runs at the top level of its own alt-backup process (see common.sh).

# restic backup of a file given as stdin; sets STORED_SNAPSHOT and STORED_ADDED (globals, not a subshell, so a
# failure keeps its message). The stdin name is stable ("<db>.sql"),
# so retention groups the snapshots of one database by their tags.
restic_store_file() {   # file stdin-name tags...
    local file="$1" name="$2" args=() t out
    STORED_SNAPSHOT=""; STORED_ADDED=""
    shift 2
    for t in "$@"; do args+=(--tag "$t"); done
    out="$(restic backup --json --quiet --host "$ALT_BACKUP_SNAPSHOT_HOST" --stdin --stdin-filename "$name" "${args[@]}" ${RESTIC_TIME:+--time "$RESTIC_TIME"} < "$file" \
        | jq -r 'select(.message_type=="summary") | "\(.snapshot_id)\t\(.data_added)"')"
    [[ "$out" =~ ^[0-9a-f]{64}$'\t'[0-9]+$ ]] || fail "restic did not report a snapshot"
    STORED_SNAPSHOT="${out%%$'\t'*}"; STORED_ADDED="${out##*$'\t'}"
}

# One database end to end: mysqldump of ONE database (no --databases: no CREATE DATABASE/USE, so a restore can target
# any name), consistent snapshot with its binlog coordinates as a comment, triggers/routines/events, no dump date; then
# encrypted into the off-server repository, recorded, and the plain local copy removed at once (§19.2.2).
backup_database() {   # kind trigger tenant_id|"" database   -> sets LAST_RUN_ID
    local kind="$1" trigger="$2" tenant="$3" db="$4" dir file err sum size coords snap added
    valid_trigger "$trigger" || fail "invalid trigger"
    valid_db "$db" || fail "invalid database name"
    run_start "$kind" "$trigger" "$tenant" "$db"
    local run="$CURRENT_RUN"
    dir="$STAGING/$run"; mkdir -p "$dir"; file="$dir/$db.sql"; err="$dir/err"
    EXIT_HOOKS+=(drop_staging_dir); STAGING_TO_DROP="$dir"
    if ! mysqldump --defaults-extra-file="$BACKUP_CNF" --single-transaction --source-data=2 --routines --triggers --events \
            --hex-blob --no-tablespaces --set-gtid-purged=OFF --skip-dump-date --default-character-set=utf8mb4 \
            "$db" > "$file" 2>"$err"; then
        fail "mysqldump failed: $(tail -n 3 "$err")"
    fi
    chmod 600 "$file"
    # Q-023 (ADR 0014 B16): restoring the central database must pause identifier issuance until the counters are
    # checked against external evidence. The hold is the last statement of every central dump, so no restore forgets it.
    local has_holds=0
    # Assigned on its own line so a failed query ends the run (errexit) instead of silently skipping the hold (review S1).
    if [[ "$kind" == central ]]; then has_holds="$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='issuance_holds'")"; fi
    if [[ "$has_holds" == 1 ]]; then
        printf '\n-- Q-023: a restore of this backup pauses code issuance until an operator checks the counters.\nINSERT IGNORE INTO issuance_holds (id, reason, backup_run_id, placed_at, created_at, updated_at) VALUES (%s, %s, %s, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), UTC_TIMESTAMP(6));\n' \
            "$(sq "$(ulid)")" "$(sq "Restored from central backup $run: codes issued after this backup may be lost. Check the counters against external evidence, then release (registries:release-issuance-hold).")" "$(sq "$run")" >> "$file"
    fi
    sum="$(sha256sum "$file" | cut -d' ' -f1)"
    size="$(stat -c %s "$file")"
    coords="$(grep -m1 -oE "SOURCE_LOG_FILE='[^']+', SOURCE_LOG_POS=[0-9]+" "$file" || true)"
    local tags=("kind:$kind" "db:$db" "trigger:$trigger")
    [[ -n "$tenant" ]] && tags+=("tenant:$tenant")
    restic_store_file "$file" "$db.sql" "${tags[@]}"
    snap="$STORED_SNAPSHOT"; added="$STORED_ADDED"
    local sets=("size_bytes=$size" "stored_bytes=$added" "checksum_sha256='$sum'" "snapshot_id=$(sq "$snap")" "db_size_bytes=$(db_size "$db")")
    if [[ -n "$coords" ]]; then
        sets+=("binlog_file=$(sq "$(sed -E "s/SOURCE_LOG_FILE='([^']+)'.*/\1/" <<<"$coords")")" "binlog_position=${coords##*=}")
    fi
    run_finish "${sets[@]}"
    rm -rf "${dir:?}"
    log "backed up $kind $db ($size bytes, snapshot ${snap:0:8})"
    LAST_RUN_ID="$run"
}
drop_staging_dir() { if [[ -n "${STAGING_TO_DROP:-}" ]]; then rm -rf "${STAGING_TO_DROP:?}"; fi; }

backup_central() {   # trigger
    backup_database central "${1:-scheduled}" "" "$ALT_BACKUP_CENTRAL_DB"
}

# ---- tenant export pipeline (§19.1): one export_jobs row = one school -------------------------------------------
# Schools are read from the tenant registry: every school whose database is provisioned, whatever its lifecycle
# status (a suspended or read-only school still has data to protect).
enqueue_scheduled_exports() {
    local include_files="${1:-0}" tenant n=0 tenants
    [[ "$include_files" =~ ^[01]$ ]] || fail "include_files is 0 or 1"
    tenants="$(q "SELECT t.id FROM tenants t JOIN tenant_databases d ON d.tenant_id = t.id WHERE d.status = 'ready' ORDER BY t.id")"
    while IFS= read -r tenant; do
        valid_ulid "$tenant" || continue
        q "INSERT INTO export_jobs (id, tenant_id, \`trigger\`, include_files, status, created_at, updated_at)
           VALUES ('$(ulid)', '$tenant', 'scheduled', $include_files, 'queued', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >/dev/null
        n=$((n + 1))
    done <<<"$tenants"
    log "queued $n scheduled school export(s)"
}

# Claims and runs every queued export, oldest first, each in its own process. A failure is recorded on the job (by
# that process, or here if it died before it could) and does not stop the others.
process_exports() {
    local id failed=0
    while id="$(q "SELECT id FROM export_jobs WHERE status='queued' ORDER BY created_at, id LIMIT 1")" && [[ -n "$id" ]]; do
        valid_ulid "$id" || fail "unexpected export job id"
        local claimed
        claimed="$(q "UPDATE export_jobs SET status='running', started_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='queued'; SELECT ROW_COUNT()")" \
            || fail "could not claim export $id"   # review S3: never retry the same job forever
        [[ "$claimed" == 1 ]] || continue
        if ! "$SELF" export-one "$id"; then
            failed=$((failed + 1))
            q "UPDATE export_jobs SET status='failed', error=COALESCE(error, 'export stopped unexpectedly (see the agent log)'),
                 finished_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='running'" >/dev/null
        fi
    done
    ((failed == 0)) || fail "$failed export(s) failed"
}

EXPORT_ID=""
record_export_failure() {   # rc
    if (($1 != 0)) && [[ -n "$EXPORT_ID" ]]; then
        q "UPDATE export_jobs SET status='failed', error=$(sq "$(printf '%s' "${LAST_ERR:-export failed}" | sanitize)"),
             finished_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$EXPORT_ID' AND status='running'" >/dev/null
    fi
}

run_export() {   # export_job_id   (top level of its own process)
    local id="$1" row tenant trigger files db key approved requested run frun='' snap sum size
    valid_ulid "$id" || fail "invalid export job id"
    EXPORT_ID="$id"; EXIT_HOOKS+=(record_export_failure)
    row="$(q "SELECT e.tenant_id, e.trigger, e.include_files, d.database, t.\`key\`, COALESCE(e.approved_by, '-'), COALESCE(e.requested_by, '-')
              FROM export_jobs e JOIN tenants t ON t.id = e.tenant_id JOIN tenant_databases d ON d.tenant_id = e.tenant_id WHERE e.id='$id'")"
    IFS=$'\t' read -r tenant trigger files db key approved requested <<<"$row"
    if ! valid_ulid "${tenant:-}" || ! valid_db "${db:-}" || ! [[ "${key:-}" =~ ^[a-z0-9]+(-[a-z0-9]+)*$ ]]; then
        fail "school database not found in the registry"
    fi
    # D-45 (security review S11-12): a manual export needs a recorded approver different from the requester. The
    # application cannot create one before Prompt 13; the agent refuses one inserted any other way.
    if [[ "$trigger" == manual && ( "$approved" == - || "$approved" == "$requested" ) ]]; then
        fail "manual export without a D-45 two-person approval"
    fi
    backup_database tenant "$trigger" "$tenant" "$db"
    run="$LAST_RUN_ID"
    if [[ "$files" == 1 ]]; then backup_files_path "$trigger" "$tenant" "$key"; frun="$LAST_RUN_ID"; fi
    IFS=$'\t' read -r snap sum size <<<"$(q "SELECT snapshot_id, checksum_sha256, size_bytes FROM backup_runs WHERE id='$run'")"
    local frun_sql=NULL; [[ -n "$frun" ]] && frun_sql="'$frun'"
    q "UPDATE export_jobs SET status='succeeded', backup_run_id='$run', files_backup_run_id=$frun_sql,
         size_bytes=$size, checksum_sha256='$sum', storage_ref=$(sq "$ALT_BACKUP_REPOSITORY_LABEL:$snap"),
         finished_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$id'" >/dev/null
}

# ---- file storage (§19.3: nightly incremental, weekly full) -----------------------------------------------------
# Every restic snapshot is a complete restore point; "incremental" means only changed data is uploaded. The weekly
# full run adds --force, which re-reads every file instead of trusting the change cache.
restic_dir_summary() { jq -r 'select(.message_type=="summary") | "\(.snapshot_id)\t\(.data_added)\t\(.total_bytes_processed)"'; }

backup_files() {   # trigger full(0|1)
    local trigger="$1" full="$2" out snap added total
    [[ -d "$ALT_BACKUP_FILES_DIR" ]] || fail "file storage directory is not mounted"
    run_start files "$trigger" "" ""
    local args=(--tag kind:files --tag "trigger:$trigger" --tag "mode:$([[ $full == 1 ]] && echo full || echo incremental)")
    [[ "$full" == 1 ]] && args+=(--force)
    out="$(cd "$ALT_BACKUP_FILES_DIR" && restic backup --json --quiet --host "$ALT_BACKUP_SNAPSHOT_HOST" "${args[@]}" --exclude monitoring --exclude platform-exports . | restic_dir_summary)"
    IFS=$'\t' read -r snap added total <<<"$out"
    [[ "${snap:-}" =~ ^[0-9a-f]{64}$ ]] || fail "restic did not report a file snapshot"
    run_finish "size_bytes=$total" "stored_bytes=$added" "snapshot_id=$(sq "$snap")"
    log "backed up file storage ($([[ $full == 1 ]] && echo full || echo incremental), snapshot ${snap:0:8})"
}

# One school's files only (export with include_files): the tenant key is the first path segment (ADR 0006).
backup_files_path() {   # trigger tenant_id tenant_key -> sets LAST_RUN_ID
    local trigger="$1" tenant="$2" key="$3" out snap added total run
    run_start files "$trigger" "$tenant" ""
    run="$CURRENT_RUN"
    if [[ ! -d "$ALT_BACKUP_FILES_DIR/private/$key" ]]; then
        run_finish "size_bytes=0" "stored_bytes=0"; LAST_RUN_ID="$run"; return 0
    fi
    out="$(cd "$ALT_BACKUP_FILES_DIR/private" && restic backup --json --quiet --host "$ALT_BACKUP_SNAPSHOT_HOST" \
        --tag kind:tenant-files --tag "tenant:$tenant" --tag "trigger:$trigger" "$key" | restic_dir_summary)"
    IFS=$'\t' read -r snap added total <<<"$out"
    [[ "${snap:-}" =~ ^[0-9a-f]{64}$ ]] || fail "restic did not report a school file snapshot"
    run_finish "size_bytes=$total" "stored_bytes=$added" "snapshot_id=$(sq "$snap")"
    LAST_RUN_ID="$run"
}

# ---- retention (§19.3: daily 14, weekly 8, monthly 12) ----------------------------------------------------------
# The retention decision only (no data removed yet): tests/backup/run.sh drives this exact function against a
# repository with a simulated calendar of snapshots. Applied per database and kind (grouping by tags). Only scheduled
# and pre-deployment backups are pruned; pre-deletion and manual exports follow §9.10 / their own expiry (Prompt 13).
forget_by_policy() {
    local policy=(--keep-daily "$ALT_BACKUP_KEEP_DAILY" --keep-weekly "$ALT_BACKUP_KEEP_WEEKLY" --keep-monthly "$ALT_BACKUP_KEEP_MONTHLY")
    local trigger
    for trigger in scheduled pre_deployment; do
        restic forget --quiet --group-by host,tags --tag "trigger:$trigger" "${policy[@]}" >/dev/null
    done
    restic forget --quiet --group-by host,tags --tag kind:binlog --keep-within "$ALT_BACKUP_BINLOG_KEEP_WITHIN" --keep-last 1 >/dev/null
}

prune() {
    forget_by_policy
    # Removing the data is the slow part and holds restic's exclusive lock, which binlog shipments then wait for
    # (review nit): it runs once a week; the forget decision and the expiry records are daily.
    if [[ "$(date -u +%u)" == "${ALT_BACKUP_PRUNE_WEEKDAY:-7}" || "${ALT_BACKUP_PRUNE_NOW:-}" == 1 ]]; then restic prune --quiet >/dev/null; fi
    mark_expired
    log "retention applied (daily $ALT_BACKUP_KEEP_DAILY, weekly $ALT_BACKUP_KEEP_WEEKLY, monthly $ALT_BACKUP_KEEP_MONTHLY, binlogs $ALT_BACKUP_BINLOG_KEEP_WITHIN)"
}

# Snapshots that restic removed are marked expired in backup_runs and export_jobs (§19.1 "the deletion is recorded in
# the export history"). Review B1: a failed or empty listing never expires anything.
mark_expired() {
    local live list recorded
    live="$(restic snapshots --json | jq -r '.[].id')"
    list="$(grep -E '^[0-9a-f]{64}$' <<<"$live" | sed "s/.*/'&'/" | paste -sd, - || true)"
    recorded="$(q "SELECT COUNT(*) FROM backup_runs WHERE status='succeeded' AND snapshot_id IS NOT NULL")"
    if [[ -z "$list" ]]; then
        ((recorded == 0)) || fail "the repository lists no snapshot while $recorded backups are recorded: nothing marked expired"
        return 0
    fi
    q "UPDATE backup_runs SET status='expired', expired_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6)
         WHERE status='succeeded' AND snapshot_id IS NOT NULL AND snapshot_id NOT IN ($list);
       UPDATE export_jobs e JOIN backup_runs r ON r.id = e.backup_run_id
         SET e.status='expired', e.expired_at=UTC_TIMESTAMP(6), e.updated_at=UTC_TIMESTAMP(6)
         WHERE e.status='succeeded' AND r.status='expired'" >/dev/null
}
