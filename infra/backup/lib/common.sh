# shellcheck shell=bash
# Backup agent: configuration, MySQL access, run records, locks, helpers (Prompt 11, ADR 0014).
# Every value below is operational configuration (§19 "never hard-coded into application logic"); the defaults are the
# §19.3 initial targets. Secrets are only ever read from files (Docker secrets or root-only files on the host).
#
# Error handling (review B1): every agent operation runs as its OWN alt-backup process with errexit active at its top
# level, never as a function called from an `||`/`if` context (where bash silently ignores set -e). A failing step ends
# its process; the EXIT handler records the failure on the run, export or restore it owned and refreshes the metrics.

: "${ALT_BACKUP_DB_HOST:=mysql}"
: "${ALT_BACKUP_DB_PORT:=3306}"
: "${ALT_BACKUP_CENTRAL_DB:=alt_central}"
: "${ALT_BACKUP_USER:=alt_backup}"
: "${ALT_BACKUP_PASSWORD_FILE:=/run/secrets/mysql_backup_password}"
: "${ALT_RESTORE_USER:=alt_restore}"
: "${ALT_RESTORE_PASSWORD_FILE:=/run/secrets/mysql_restore_password}"
: "${ALT_BACKUP_REPOSITORY_LABEL:=offsite}"
: "${ALT_BACKUP_STATE_DIR:=/var/lib/alt-backup}"
: "${ALT_BACKUP_FILES_DIR:=/data/storage-app}"
: "${ALT_BACKUP_METRICS_DIR:=/var/lib/alt-metrics}"
: "${ALT_BACKUP_NIGHTLY_AT:=01:30}"              # UTC = Africa/Monrovia
: "${ALT_BACKUP_BINLOG_INTERVAL_MINUTES:=15}"    # §19.3
: "${ALT_BACKUP_FILES_FULL_WEEKDAY:=7}"          # ISO weekday of the weekly full file backup (7 = Sunday)
: "${ALT_BACKUP_KEEP_DAILY:=14}"                 # §19.3 retention
: "${ALT_BACKUP_KEEP_WEEKLY:=8}"
: "${ALT_BACKUP_KEEP_MONTHLY:=12}"
: "${ALT_BACKUP_BINLOG_KEEP_WITHIN:=14d}"        # point-in-time recovery window = daily retention
: "${ALT_BACKUP_BINLOG_LOCAL_DAYS:=2}"           # local staging copies are a short-term convenience (§19.2.2)
: "${ALT_BACKUP_RESTORE_KEEP_HOURS:=24}"         # a kept or failed isolated copy is dropped after this (§18 minimisation)
: "${ALT_BACKUP_SCHEDULE_ENABLED:=true}"
: "${ALT_BACKUP_BINLOG_STREAM:=true}"
: "${ALT_BACKUP_SERVER_ID:=4711}"                # replication client ID of the binlog streamer (unique per server)
: "${ALT_BACKUP_SNAPSHOT_HOST:=sms20}"           # restic host label, stable across container restarts
: "${RESTIC_PASSWORD_FILE:=/run/secrets/restic_password}"
export RESTIC_PASSWORD_FILE TZ=UTC
shopt -s inherit_errexit

STATE="$ALT_BACKUP_STATE_DIR"
STAGING="$STATE/staging"
BINLOG_DIR="$STATE/binlog"
RUN_DIR="$STATE/run"
LAST_ERR=""
CURRENT_RUN=""
EXIT_HOOKS=()

log() { printf '%s alt-backup %s\n' "$(date -u +%FT%TZ)" "$*" >&2; }
die() { log "ERROR: $*"; exit 1; }
# A step failed with a known reason: remember it for the EXIT handler and end this process.
fail() { LAST_ERR="$*"; log "FAILED: $*"; exit 1; }

# restic waits for a repository lock held by another operation (prune, a concurrent backup) instead of failing.
restic() { command restic --retry-lock 30m "$@"; }

# Identifiers that reach SQL or file names are checked against a strict pattern; nothing else is ever interpolated.
valid_db() { [[ "$1" =~ ^[a-z0-9_]{1,64}$ ]]; }
valid_ulid() { [[ "$1" =~ ^[0-9a-hjkmnp-tv-z]{26}$ ]]; }   # Laravel HasUlids stores lower case
valid_trigger() { [[ "$1" =~ ^(scheduled|pre_deployment|pre_deletion|manual)$ ]]; }
# MySQL prints SQL NULL as the text NULL in batch mode.
nn() { [[ "$1" == NULL ]] && printf '' || printf '%s' "$1"; }

# SQL string literal: escapes backslash and single quote. Used only for agent-produced text (errors, labels).
sq() { local s=${1//\\/\\\\}; s=${s//\'/\\\'}; printf "'%s'" "$s"; }
# Backquoted identifier (table names come from information_schema, i.e. from whoever created the table).
qi() { printf '`%s`' "${1//\`/\`\`}"; }

# Error text that reaches the central database (security review S11-7): one line, 400 characters; credentials in
# key=value form and inside URLs removed; quoted values (which can hold school data, e.g. "Duplicate entry '…'")
# replaced, so no personal data is copied into central records.
sanitize() {
    tr '\n\r' '  ' | sed -E \
        -e 's#([a-z][a-z0-9+.-]*://)[^/@ ]*@#\1***@#Ig' \
        -e 's/(password|passwd|pwd|secret|key|token)[=:][^ ]*/\1=***/Ig' \
        -e "s/'[^']*'/'…'/g" \
        | cut -c1-400
}

ulid() {
    local alphabet=0123456789abcdefghjkmnpqrstvwxyz ms out='' i
    ms=$(date +%s%3N)
    for ((i = 0; i < 10; i++)); do out="${alphabet:$((ms % 32)):1}$out"; ms=$((ms / 32)); done
    for ((i = 0; i < 16; i++)); do out+="${alphabet:$((0x$(od -An -N1 -tx1 /dev/urandom | tr -d ' ') % 32)):1}"; done
    printf '%s' "$out"
}

prepare_dirs() {
    umask 077
    mkdir -p "$STAGING" "$BINLOG_DIR" "$RUN_DIR"
    chmod 700 "$STATE" "$STAGING" "$BINLOG_DIR" "$RUN_DIR" 2>/dev/null || true
    # Left behind by a killed process (review: credential files, plain dumps): option files of processes that no longer
    # exist, and staging directories older than a day.
    local f pid
    for f in "$RUN_DIR"/*.cnf; do
        [[ -e "$f" ]] || continue
        pid="${f%.cnf}"; pid="${pid##*.}"
        if [[ "$pid" =~ ^[0-9]+$ ]] && ! kill -0 "$pid" 2>/dev/null; then rm -f "$f"; fi
    done
    find "$STAGING" -mindepth 1 -maxdepth 1 -mmin +1440 -exec rm -rf {} + 2>/dev/null || true
}

# MySQL option files are written once per process into the private run directory. Passwords never appear on a
# command line or in the environment of child processes.
write_cnf() {   # name user password_file
    local file="$RUN_DIR/$1.$$.cnf" password
    [[ -r "$3" ]] || die "secret file for $2 is not readable"
    password="$(<"$3")"
    [[ "$password" =~ ^[A-Za-z0-9._-]+$ ]] || die "the $2 password may contain only letters, digits, dot, underscore and hyphen"
    printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' "$2" "$password" "$ALT_BACKUP_DB_HOST" "$ALT_BACKUP_DB_PORT" > "$file"
    chmod 600 "$file"
    printf '%s' "$file"
}

# The single EXIT handler: owners register hooks (record a failure, drop a half-restored copy); then option files are
# removed and the metrics refreshed, so a failure is visible at once whatever the outcome.
on_exit() {
    local rc=$? hook
    set +e
    for hook in "${EXIT_HOOKS[@]}"; do "$hook" "$rc"; done
    [[ -n "${BACKUP_CNF:-}" ]] && write_metrics 2>/dev/null
    rm -f "$RUN_DIR"/*."$$".cnf
    exit "$rc"
}
record_run_failure() {   # rc
    if (($1 != 0)) && [[ -n "$CURRENT_RUN" ]]; then run_fail "$CURRENT_RUN" "${LAST_ERR:-stopped unexpectedly (exit $1)}"; fi
}

init_credentials() {
    prepare_dirs
    BACKUP_CNF="$(write_cnf backup "$ALT_BACKUP_USER" "$ALT_BACKUP_PASSWORD_FILE")"
    if [[ -r "$ALT_RESTORE_PASSWORD_FILE" ]]; then RESTORE_CNF="$(write_cnf restore "$ALT_RESTORE_USER" "$ALT_RESTORE_PASSWORD_FILE")"; fi
    EXIT_HOOKS+=(record_run_failure)
    trap on_exit EXIT
    trap 'exit 143' TERM INT
    trap 'LAST_ERR="${LAST_ERR:-line ${LINENO}: ${BASH_COMMAND:0:160}}"' ERR
}

# Named locks (review B2): "main" for dumps, exports, restores, files and retention; "binlog" for shipping, so a long
# nightly never delays the 15-minute binlog shipment. A child started by an operation that already holds the lock
# (ALT_BACKUP_LOCKS) does not wait for it again.
with_lock() {   # name command...
    local name="$1"; shift
    if [[ " ${ALT_BACKUP_LOCKS:-} " == *" $name "* ]]; then "$@"; return; fi
    local fd; exec {fd}>"$STATE/$name.lock"
    flock -w 3600 "$fd" || fail "another $name operation holds the lock for more than an hour"
    export ALT_BACKUP_LOCKS="${ALT_BACKUP_LOCKS:-} $name"
    "$@"
}

# Central queries as the backup account. -N -B: tab-separated values without headers.
q() { mysql --defaults-extra-file="$BACKUP_CNF" -N -B --init-command="SET time_zone='+00:00'" "$ALT_BACKUP_CENTRAL_DB" -e "$1"; }
q_restore() { mysql --defaults-extra-file="$RESTORE_CNF" -N -B --init-command="SET time_zone='+00:00', sql_log_bin=0" "$@"; }

# ---- run records (central backup_runs) -------------------------------------------------------------------------
run_start() {   # kind trigger tenant_id|"" database|""  -> sets CURRENT_RUN
    local id tenant=NULL db=NULL
    id="$(ulid)"
    [[ -n "$3" ]] && tenant="$(sq "$3")"
    [[ -n "$4" ]] && db="$(sq "$4")"
    q "INSERT INTO backup_runs (id, kind, \`trigger\`, tenant_id, database_name, status, started_at, repository, host, created_at, updated_at)
       VALUES ('$id', $(sq "$1"), $(sq "$2"), $tenant, $db, 'running', UTC_TIMESTAMP(6), $(sq "$ALT_BACKUP_REPOSITORY_LABEL"), $(sq "${HOSTNAME:-$(uname -n)}"), UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >/dev/null
    CURRENT_RUN="$id"
}

run_finish() {   # assignments...  (for CURRENT_RUN)
    local sets; sets="$(IFS=,; printf '%s' "$*")"
    q "UPDATE backup_runs SET $sets, status='succeeded', finished_at=UTC_TIMESTAMP(6),
         duration_ms=TIMESTAMPDIFF(MICROSECOND, started_at, UTC_TIMESTAMP(6)) DIV 1000, updated_at=UTC_TIMESTAMP(6) WHERE id='$CURRENT_RUN'" >/dev/null
    CURRENT_RUN=""
}

run_fail() {   # id message
    q "UPDATE backup_runs SET status='failed', error=$(sq "$(printf '%s' "$2" | sanitize)"), finished_at=UTC_TIMESTAMP(6),
         duration_ms=TIMESTAMPDIFF(MICROSECOND, started_at, UTC_TIMESTAMP(6)) DIV 1000, updated_at=UTC_TIMESTAMP(6)
       WHERE id='$1' AND status='running'" >/dev/null || true
}

# ---- restic -----------------------------------------------------------------------------------------------------
init_repo() {
    if restic cat config >/dev/null 2>&1; then log "repository ready ($ALT_BACKUP_REPOSITORY_LABEL)"; return 0; fi
    restic init >/dev/null
    log "repository initialised ($ALT_BACKUP_REPOSITORY_LABEL)"
}

# ---- per-database checksums (row counts + CHECKSUM TABLE) ------------------------------------------------------
checksum_db() {   # database [cnf]  -> JSON {"table":{"rows":n,"checksum":"c"}}
    local db="$1" cnf="${2:-$BACKUP_CNF}" tables t list='' sums rows=''
    valid_db "$db" || fail "invalid database name"
    tables="$(mysql --defaults-extra-file="$cnf" -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$db' AND table_type='BASE TABLE' ORDER BY table_name")"
    if [[ -z "$tables" ]]; then printf '{}'; return 0; fi
    while IFS= read -r t; do list+="${list:+,}$(qi "$db").$(qi "$t")"; done <<<"$tables"
    sums="$(mysql --defaults-extra-file="$cnf" -N -B -e "CHECKSUM TABLE $list")"
    while IFS= read -r t; do
        rows+="$t"$'\t'"$(mysql --defaults-extra-file="$cnf" -N -B -e "SELECT COUNT(*) FROM $(qi "$db").$(qi "$t")")"$'\n'
    done <<<"$tables"
    # CHECKSUM TABLE prints "db.table<TAB>checksum"; the names are matched in order with the row counts.
    paste <(printf '%s\n' "$tables") <(cut -f2 <<<"$sums") <(printf '%s' "$rows" | cut -f2) \
        | jq -R -s -c 'split("\n") | map(select(length > 0) | split("\t")) | map({key: .[0], value: {checksum: .[1], rows: (.[2] | tonumber)}}) | from_entries'
}

db_size() { q "SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema='$1'"; }
