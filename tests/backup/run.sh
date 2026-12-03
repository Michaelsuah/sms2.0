#!/usr/bin/env bash
# Backup agent and restore test suite + single-school restore drill (Prompt 11 §12, AC1, AC2; BAK-01, BAK-02,
# EXP-01, SEC-01). Runs on the host and drives the ephemeral Docker test stack (make backup-test):
#   1. encrypted artefact per database + a backup_runs record; one school per artefact; nothing readable off-server
#   2. tenant export pipeline (pre-deletion trigger, with that school's files only)
#   3. point-in-time restore into an isolated database reproduces the expected checksums; other schools unchanged
#   4. "latest" restore recovers binlog-only writes; the unshipped write is the measured data-loss window
#   5. the backup and restore accounts cannot change live data
#   6. a failed backup is recorded and exported as a failure metric
#   7. pre-deployment central backup gate; retention with a simulated calendar
# Output: docs/evidence/latest/backup/ (results.txt, restore reports, drill timings).
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT" || exit 1
T=(docker compose -f compose.yaml -f compose.test.yaml)
OUT="docs/evidence/latest/backup"
rm -rf "$OUT"; mkdir -p "$OUT"
LOG="$OUT/results.txt"; : > "$LOG"
PASS=0; FAIL=0
PASSWORD='restore drill only passphrase'   # RestoreDrillSeeder::PASSWORD, a published test value

say() { printf '%s\n' "$*" | tee -a "$LOG"; }
ok() { PASS=$((PASS + 1)); say "PASS  $1"; }
ko() { FAIL=$((FAIL + 1)); say "FAIL  $1${2:+ — $2}"; }
check() { local name="$1"; shift; if "$@" >>"$LOG" 2>&1; then ok "$name"; else ko "$name"; fi; }
agent() { "${T[@]}" exec -T backup "$@"; }
sql() { agent bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q "$1"' _ "$1"; }
sql_restore() { agent bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q_restore -e "$1"' _ "$1"; }
artisan() { "${T[@]}" run --rm --no-deps -T "$@"; }
now() { date -u '+%F %T'; }

cleanup() {
    "${T[@]}" down -v --remove-orphans >/dev/null 2>&1; rm -rf "$ROOT/storage/app/private/drill-b"
    rm -f "$ROOT"/docker/backup/keys/*.pem "$ROOT"/docker/backup/keys/*.off "$ROOT"/storage/app/platform-exports/*.tar
}
trap cleanup EXIT
cleanup

say "== Backup test suite $(now) UTC"
"${T[@]}" build -q app backup >/dev/null || { say "image build failed"; exit 1; }
"${T[@]}" up -d --wait mysql redis offsite >/dev/null 2>&1 || { say "stack did not start"; exit 1; }
artisan app sh -c 'php artisan migrate --force --quiet && php artisan db:seed --class=RestoreDrillSeeder --force --quiet' >>"$LOG" 2>&1 \
    || { say "migrate/seed failed"; exit 1; }
"${T[@]}" exec -T mysql bash /docker-entrypoint-initdb.d/06-backup-users.sh >>"$LOG" 2>&1
"${T[@]}" up -d --no-deps --wait backup >/dev/null 2>&1 || { say "backup agent did not start"; exit 1; }
agent alt-backup init-repo >>"$LOG" 2>&1
# The streamer runs detached for the whole suite (the test stack disables the daemon's own streamer and schedule).
"${T[@]}" exec -d -T backup alt-backup binlog-stream
sleep 2

# ---- 1. nightly: encrypted artefact per database + record -------------------------------------------------------
T_NIGHTLY_START="$(now)"
check "nightly backup run exits 0" agent alt-backup nightly
T_NIGHTLY_END="$(now)"
DBS="$(sql "SELECT \`database\` FROM tenant_databases WHERE status='ready' ORDER BY \`database\`")"
for db in alt_central_testing $DBS; do
    row="$(sql "SELECT status, checksum_sha256, snapshot_id, size_bytes FROM backup_runs WHERE database_name='$db' AND kind IN ('central','tenant') ORDER BY started_at DESC LIMIT 1")"
    read -r st sum snap size <<<"$row"
    if [[ "$st" == succeeded && "$sum" =~ ^[0-9a-f]{64}$ && "$snap" =~ ^[0-9a-f]{64}$ && "$size" -gt 0 ]]; then ok "backup_runs record for $db (snapshot ${snap:0:8}, $size bytes)"; else ko "backup_runs record for $db" "$row"; fi
    files="$(agent restic ls --json "$snap" | grep -c '"type":"file"')"
    [[ "$files" == 1 ]] && ok "snapshot of $db holds exactly one artefact" || ko "snapshot of $db holds exactly one artefact" "$files files"
    readback="$(agent bash -c "restic dump $snap /$db.sql | sha256sum | cut -d' ' -f1")"
    [[ "$readback" == "$sum" ]] && ok "off-server copy of $db reads back with the recorded SHA-256" || ko "readback checksum $db"
done
A_SNAP="$(sql "SELECT snapshot_id FROM backup_runs WHERE database_name='alt_tenant_drill_a' AND kind='tenant' ORDER BY started_at DESC LIMIT 1")"
check "drill-a dump contains drill-a data (positive control)" agent bash -c "restic dump $A_SNAP /alt_tenant_drill_a.sql | grep -q 'Restore Drill Staff drill-a'"
check "drill-a dump contains no other school's data" agent bash -c "! restic dump $A_SNAP /alt_tenant_drill_a.sql | grep -q 'Restore Drill Staff drill-b'"
check "drill-a dump has no CREATE DATABASE or USE (one school, any restore target)" agent bash -c "! restic dump $A_SNAP /alt_tenant_drill_a.sql | grep -Eq '^(CREATE DATABASE|USE )'"
C_SNAP="$(sql "SELECT snapshot_id FROM backup_runs WHERE kind='central' ORDER BY started_at DESC LIMIT 1")"
check "central dump ends with the Q-023 issuance hold (a restore pauses code issuance)" agent bash -c "restic dump $C_SNAP /alt_central_testing.sql | tail -n 1 | grep -q '^INSERT IGNORE INTO issuance_holds'"
check "off-server repository holds no readable school data (encrypted before leaving the host)" \
    "${T[@]}" exec -T offsite sh -c "! grep -rqa 'Restore Drill Staff' /data"
check "off-server repository holds no readable SQL (encrypted before leaving the host)" \
    "${T[@]}" exec -T offsite sh -c "! grep -rqa 'CREATE TABLE' /data"
check "wrong repository key cannot open the backups" agent bash -c "head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n' > /tmp/wrongkey; ! RESTIC_PASSWORD_FILE=/tmp/wrongkey restic snapshots"
check "file storage backup recorded" bash -c "[[ \"\$(${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"SELECT status FROM backup_runs WHERE kind=\\\"files\\\" ORDER BY started_at DESC LIMIT 1\"')\" == succeeded ]]"
check "every school has a succeeded scheduled export job (§19.1 history)" bash -c "[[ \"\$(${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"SELECT COUNT(*) FROM export_jobs WHERE \\\`trigger\\\`=\\\"scheduled\\\" AND status=\\\"succeeded\\\"\"')\" == $(wc -w <<<"$DBS") ]]"
check "metrics textfile reports the backups" agent grep -q 'alt_backup_last_run_success{kind="tenant",database="alt_tenant_drill_a"} 1' /var/lib/alt-metrics/alt_backup.prom

# ---- 2. tenant export pipeline: pre-deletion trigger with files -------------------------------------------------
mkdir -p storage/app/private/drill-b/test storage/app/private/drill-c/test
echo "drill-b file" > storage/app/private/drill-b/test/one.txt
echo "drill-c file" > storage/app/private/drill-c/test/one.txt
B_ID="$(sql "SELECT id FROM tenants WHERE \`key\`='drill-b'")"
sql "INSERT INTO export_jobs (id, tenant_id, \`trigger\`, include_files, status, created_at, updated_at) VALUES ('01kexpprdeexp0000000000000', '$B_ID', 'pre_deletion', 1, 'queued', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >>"$LOG" 2>&1
check "queued export is executed by the agent" agent alt-backup exports
row="$(sql "SELECT e.status, e.storage_ref IS NOT NULL, f.snapshot_id FROM export_jobs e LEFT JOIN backup_runs f ON f.id = e.files_backup_run_id WHERE e.id='01kexpprdeexp0000000000000'")"
read -r est eref fsnap <<<"$row"
[[ "$est" == succeeded && "$eref" == 1 ]] && ok "pre-deletion export succeeded with a storage reference" || ko "pre-deletion export" "$row"
check "export file snapshot holds only that school's files" agent bash -c "restic ls $fsnap | grep -q '/drill-b/test/one.txt' && ! restic ls $fsnap | grep -q drill-c"
rm -rf storage/app/private/drill-c
# D-45 (S11-12): a manual export inserted without an approver is refused by the agent, whatever the application does.
sql "INSERT INTO export_jobs (id, tenant_id, \`trigger\`, include_files, status, created_at, updated_at) VALUES ('01kexpmana10000000000000xx', '$B_ID', 'manual', 0, 'queued', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >>"$LOG" 2>&1
check "the agent reports the refused manual export as a failure" bash -c "! ${T[*]} exec -T backup alt-backup exports"
row="$(sql "SELECT status, error FROM export_jobs WHERE id='01kexpmana10000000000000xx'")"
[[ "$row" == failed*"D-45"* ]] && ok "a manual export without a D-45 approval is refused and recorded" || ko "manual export refused" "$row"

# ---- 2b. Prompt 13 (D13-1, D-45): encrypted single-school download bundle; manual-export expiry -------------------
# A throwaway RSA-3072 test key pair (the private key exists only for this suite and is removed by cleanup).
KEYS=docker/backup/keys
artisan app sh -c "openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out $KEYS/test-private-key.pem 2>/dev/null && openssl pkey -in $KEYS/test-private-key.pem -pubout -out $KEYS/export-public-key.pem" >>"$LOG" 2>&1
tinker() { artisan app php artisan tinker --execute="$1" 2>>"$LOG" | tail -n 1 | tr -d '\r'; }
U1="$(tinker 'echo App\Modules\Identity\Models\CentralUser::factory()->create()->id;')"
U2="$(tinker 'echo App\Modules\Identity\Models\CentralUser::factory()->create()->id;')"
download() {   # export_job_id -> new download id (status requested)
    tinker "\$id = (string) Illuminate\Support\Str::ulid(); Illuminate\Support\Facades\DB::connection('central')->table('tenant_export_downloads')->insert(['id' => strtolower(\$id), 'export_job_id' => '$1', 'requested_by' => '$U1', 'requested_at' => now('UTC'), 'status' => 'requested', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]); echo strtolower(\$id);"
}
# Security review S13-1: a pre-deletion (non-manual) backup is never staged for download.
D0="$(download 01kexpprdeexp0000000000000)"
check "the agent refuses to stage a download of a pre-deletion backup" bash -c "! ${T[*]} exec -T backup alt-backup downloads"
row="$(sql "SELECT status, error FROM tenant_export_downloads WHERE id='$D0'")"
[[ "$row" == failed*"approved manual export"* ]] && ok "the non-manual refusal is recorded on the download" || ko "non-manual download refusal" "$row"
check "no bundle was staged for the pre-deletion backup" test ! -e "storage/app/platform-exports/$D0.tar"
# An approved manual export (D-45: requested by U1, approved by U2) of school B with its files.
sql "INSERT INTO export_jobs (id, tenant_id, \`trigger\`, include_files, requested_by, approved_by, reason, status, created_at, updated_at) VALUES ('01kexpmandwn00000000000000', '$B_ID', 'manual', 1, '$U1', '$U2', 'Prompt 13 download test', 'queued', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >>"$LOG" 2>&1
check "the approved manual export with files runs" agent alt-backup exports
D1="$(download 01kexpmandwn00000000000000)"
check "the agent stages the requested download" agent alt-backup downloads
row="$(sql "SELECT status, staged_name, staged_sha256, LENGTH(recipient_key_fingerprint) FROM tenant_export_downloads WHERE id='$D1'")"
read -r dst dname dsum dfp <<<"$row"
[[ "$dst" == ready && "$dname" == "$D1.tar" && "$dfp" == 64 ]] && ok "download ready with its bundle name and recipient key fingerprint" || ko "download staged" "$row"
check "the staged bundle matches its recorded SHA-256" test "$(sha256sum "storage/app/platform-exports/$D1.tar" | cut -d' ' -f1)" == "$dsum"
check "the staged bundle holds no readable school data (encrypted to the public key)" bash -c "! tar -xOf storage/app/platform-exports/$D1.tar | grep -aq 'Restore Drill Staff drill-b'"
check "the private key opens the bundle: one school's dump and files, checksums verified" agent bash -c "
    set -e; d=\$(mktemp -d); cd \$d; tar -xf /data/export-staging/$D1.tar
    openssl pkeyutl -decrypt -inkey /etc/alt-backup/keys/test-private-key.pem -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 -in key.bin -out env.txt
    head -n 1 env.txt | tr -d '\n' > pass.txt
    openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -pass file:pass.txt -in payload.enc -out payload.tar
    [[ \$(sha256sum payload.tar | cut -d' ' -f1) == \$(sed -n 2p env.txt) ]]
    mkdir p; tar -C p -xf payload.tar; grep -q 'Restore Drill Staff drill-b' p/alt_tenant_drill_b.sql; ! grep -q 'Restore Drill Staff drill-a' p/alt_tenant_drill_b.sql
    tar -tf p/files.tar | grep -q 'drill-b/test/one.txt'; ! tar -tf p/files.tar | grep -q drill-c
    jq -e '.files | length >= 2' p/manifest.json >/dev/null"
mv "$KEYS/export-public-key.pem" "$KEYS/export-public-key.pem.off"
D2="$(download 01kexpmandwn00000000000000)"
check "without the export public key the agent refuses to stage (fail closed)" bash -c "! ${T[*]} exec -T backup alt-backup downloads"
row="$(sql "SELECT status, error FROM tenant_export_downloads WHERE id='$D2'")"
[[ "$row" == failed*"public key"* ]] && ok "the refusal is recorded on the download" || ko "missing key refusal" "$row"
check "no bundle was staged without the key" test ! -e "storage/app/platform-exports/$D2.tar"
mv "$KEYS/export-public-key.pem.off" "$KEYS/export-public-key.pem"
# D-45 expiry: an approved manual export past its expiry is removed from the repository and recorded as expired.
sql "INSERT INTO export_jobs (id, tenant_id, \`trigger\`, include_files, requested_by, approved_by, reason, status, expires_at, created_at, updated_at) VALUES ('01kexpmanqk000000000000000', '$B_ID', 'manual', 0, '$U1', '$U2', 'Prompt 13 expiry test', 'queued', UTC_TIMESTAMP(6) + INTERVAL 1 DAY, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >>"$LOG" 2>&1
check "an approved manual export runs" agent alt-backup exports
MSNAP="$(sql "SELECT r.snapshot_id FROM export_jobs e JOIN backup_runs r ON r.id = e.backup_run_id WHERE e.id='01kexpmanqk000000000000000' AND e.status='succeeded'")"
check "a manual export before its expiry is kept" bash -c "${T[*]} exec -T backup alt-backup expire-exports && [[ \"\$(${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"SELECT status FROM export_jobs WHERE id=\\\"01kexpmanqk000000000000000\\\"\"')\" == succeeded ]]"
sql "UPDATE export_jobs SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 MINUTE WHERE id='01kexpmanqk000000000000000'" >>"$LOG" 2>&1
check "expire-exports runs" agent alt-backup expire-exports
check "the expired manual export is recorded as expired" test "$(sql "SELECT status FROM export_jobs WHERE id='01kexpmanqk000000000000000'")" == expired
check "its snapshot is gone from the repository" bash -c "[[ -n '$MSNAP' ]] && ! ${T[*]} exec -T backup restic cat snapshot '$MSNAP' >/dev/null 2>&1"
check "the pre-deletion export is not touched by manual expiry" test "$(sql "SELECT status FROM export_jobs WHERE id='01kexpprdeexp0000000000000'")" == succeeded

# ---- 3./4. point-in-time and latest restores -------------------------------------------------------------------
artisan -e DRILL_STEP=after-backup app php artisan db:seed --class=RestoreDrillSeeder --force --quiet >>"$LOG" 2>&1
sleep 2
agent alt-backup checksum alt_tenant_drill_a > "$OUT/expected-drill-a.json"
PIT="$(now)"
sleep 2
artisan -e DRILL_STEP=after-target app php artisan db:seed --class=RestoreDrillSeeder --force --quiet >>"$LOG" 2>&1
check "binlogs shipped off-server" agent alt-backup binlog-ship
SHIPPED_EVENT="$(sql "SELECT DATE_FORMAT(MAX(last_event_at), '%Y-%m-%d %H:%i:%s') FROM backup_runs WHERE kind='binlog' AND status='succeeded'")"
sleep 2
artisan -e DRILL_STEP=unshipped app php artisan db:seed --class=RestoreDrillSeeder --force --quiet >>"$LOG" 2>&1
FAILURE_AT="$(now)"   # simulated loss of the server: everything after the last shipment is gone
say "-- nightly dump $T_NIGHTLY_START..$T_NIGHTLY_END; point in time $PIT; last shipped event $SHIPPED_EVENT; simulated failure $FAILURE_AT"

restore() {   # name extra-args...
    local name="$1"; shift
    local start end
    start=$(date +%s)
    artisan -e ALT_RESTORE_SMOKE_PASSWORD="$PASSWORD" app php artisan backup:restore-tenant drill-a "$@" --smoke-user=drill.staff \
        --verify-others --keep --reason="Prompt 11 restore drill ($name)" --report="docs/evidence/latest/backup/restore-$name.json" >>"$LOG" 2>&1
    local rc=$?
    end=$(date +%s)
    say "-- restore $name: exit $rc, wall clock $((end - start)) s"
    return $rc
}
users_in() { sql_restore "SELECT GROUP_CONCAT(username ORDER BY username) FROM \`$1\`.users WHERE username LIKE 'drill.%'" | tail -n 1; }
jqr() { jq -r "$2" "$OUT/restore-$1.json"; }

check "point-in-time restore into an isolated database passes verification" restore pit "$PIT" --expect="docs/evidence/latest/backup/expected-drill-a.json"
check "restored copy reproduces the expected per-table checksums" test "$(jqr pit .checksums_match)" == true
check "other schools and the central database unchanged by the restore" test "$(jqr pit .others_unchanged)" == true
check "smoke login against the restored copy" test "$(jqr pit .smoke_login_ok)" == true
check "single-school restore within the 4-hour RTO" test "$(jqr pit .within_rto)" == true
PIT_DB="$(sql "SELECT target_database FROM restore_drills ORDER BY created_at DESC LIMIT 1")"
PIT_USERS="$(users_in "$PIT_DB")"
say "-- accounts in point-in-time copy: $PIT_USERS"
[[ "$PIT_USERS" == *drill.after-backup* ]] && ok "write made after the nightly dump recovered from binlogs" || ko "after-backup write recovered" "$PIT_USERS"
[[ "$PIT_USERS" != *drill.after-target* ]] && ok "write made after the point in time is excluded" || ko "after-target write excluded" "$PIT_USERS"
TRICKY="$(sql_restore "SELECT name FROM \`$PIT_DB\`.users WHERE username = 'drill.tricky'" | tail -n 1)"
[[ "$TRICKY" == 'Remark `x`@`y` DEFINER=`a`@`b` and `c`' ]] && ok "school text that looks like a DEFINER clause is restored byte for byte (S11-1)" || ko "tricky text restored" "$TRICKY"
[[ "$PIT_DB" == alt_restore_* ]] && ok "restore target is an alt_restore_ database ($PIT_DB)" || ko "restore target name" "$PIT_DB"

check "latest restore passes verification" restore latest
LATEST_DB="$(sql "SELECT target_database FROM restore_drills ORDER BY created_at DESC LIMIT 1")"
LATEST_USERS="$(users_in "$LATEST_DB")"
say "-- accounts in latest copy: $LATEST_USERS"
[[ "$LATEST_USERS" == *drill.after-target* ]] && ok "latest restore includes every shipped write" || ko "latest includes shipped" "$LATEST_USERS"
[[ "$LATEST_USERS" != *drill.unshipped* ]] && ok "write after the last shipment is the (expected) data-loss window" || ko "unshipped excluded" "$LATEST_USERS"
LOSS=$(( $(date -u -d "$FAILURE_AT" +%s) - $(date -u -d "$SHIPPED_EVENT" +%s) ))
say "-- measured data-loss window: $LOSS s (failure $FAILURE_AT minus newest shipped event $SHIPPED_EVENT); recorded rpo_window_seconds $(jqr latest .rpo_window_seconds)"
say "-- worst case with 15-minute shipping: 900 s + shipping time; D-36 RPO target 3600 s"
# A restore that fails after loading the dump (here: a point in time after the newest shipped event) drops its copy.
check "a point in time after the newest shipped binlog event is refused" bash -c "! ${T[*]} run --rm --no-deps -T app php artisan backup:restore-tenant drill-a '$(date -u '+%F %T')' --reason='Prompt 11 refusal test'"
FAILED_DB="$(sql "SELECT target_database FROM restore_drills WHERE status='failed' ORDER BY created_at DESC LIMIT 1")"
check "the failed restore left no isolated copy behind ($FAILED_DB)" test "$(sql_restore "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$FAILED_DB'" | tail -n 1)" == 0
check "latest restore within the 1-hour RPO" test "$(jqr latest .within_rpo)" == true
check "live drill-a database untouched by both restores" bash -c "[[ \"\$(${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"SELECT COUNT(*) FROM alt_tenant_drill_a.users WHERE username = \\\"drill.unshipped\\\"\"')\" == 1 ]]"

# ---- 5. account isolation ---------------------------------------------------------------------------------------
check "restore account cannot read a live school" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q_restore -e \"SELECT 1 FROM alt_tenant_drill_b.users LIMIT 1\"'"
check "restore account cannot write a live school" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q_restore -e \"CREATE TABLE alt_tenant_drill_b.x (i INT)\"'"
check "restore account cannot write the central database" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q_restore -e \"DELETE FROM alt_central_testing.backup_runs\"'"
check "backup account cannot change school data" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"UPDATE alt_tenant_drill_b.users SET name = name\"'"
check "backup account cannot change the tenant registry" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"UPDATE tenants SET status = status\"'"
check "backup account cannot delete backup history" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"DELETE FROM backup_runs\"'"

# Replay path (S11-5, review should-fix 6): with its REPLICATION_APPLIER right, the restore account replays a row event
# aimed at a LIVE school: refused, nothing written; the same event aimed at a copy it owns is applied (control).
B_BEFORE="$(agent alt-backup checksum alt_tenant_drill_b)"
check "a binlog row event aimed at a live school is refused for the restore account (control applied)" bash -c "${T[*]} exec -T backup bash -s alt_tenant_drill_b < tests/backup/binlog-replay-isolation.sh | tee -a $LOG | grep -q 'REPLAY ISOLATION OK'"
check "the live school is unchanged by the refused replay" test "$(agent alt-backup checksum alt_tenant_drill_b)" == "$B_BEFORE"

# ---- 6. failure is recorded and alerted -------------------------------------------------------------------------
# A destination that does not exist fails at once (a network destination that is down is retried by restic for a while,
# which is right in production but too slow for a test).
check "unavailable off-server repository makes the backup fail" bash -c "! ${T[*]} exec -T -e RESTIC_REPOSITORY=/nonexistent/offsite-repo backup alt-backup central"
row="$(sql "SELECT status, error IS NOT NULL FROM backup_runs WHERE kind='central' ORDER BY started_at DESC LIMIT 1")"
[[ "$row" == $'failed\t1' ]] && ok "failed backup recorded with a sanitized error" || ko "failed backup recorded" "$row"
check "failure metric exported (alt_backup_last_run_success 0)" agent grep -q 'alt_backup_last_run_success{kind="central",database="alt_central_testing"} 0' /var/lib/alt-metrics/alt_backup.prom
check "the error text holds no credential" bash -c "! ${T[*]} exec -T backup bash -c 'source /opt/alt-backup/lib/common.sh; init_credentials; q \"SELECT error FROM backup_runs WHERE status=\\\"failed\\\"\"' | grep -Eiq 'password=[^*]'"

# ---- 7. pre-deployment gate and retention -----------------------------------------------------------------------
check "pre-deployment gate refuses without a recent pre-deployment backup" bash -c "! ${T[*]} run --rm --no-deps -T app php artisan backup:assert-recent"
check "pre-deployment central backup" agent alt-backup central pre_deployment
check "pre-deployment gate passes after it" artisan app php artisan backup:assert-recent
check "retention keeps exactly the 14 daily / 8 weekly / 12 monthly set (simulated calendar)" bash -c "${T[*]} exec -T backup bash -s < tests/backup/retention.sh | tee -a $LOG | grep -q 'RETENTION OK'"
# Retention bookkeeping (review B1/should-fix 5): a recorded snapshot that is no longer in the repository becomes
# "expired"; real ones stay "succeeded"; a failed repository listing expires nothing.
sql "INSERT INTO backup_runs (id, kind, \`trigger\`, database_name, status, started_at, finished_at, snapshot_id, created_at, updated_at)
     VALUES ('01kgzne0000000000000000000', 'central', 'scheduled', 'alt_central_testing', 'succeeded', UTC_TIMESTAMP(6) - INTERVAL 40 DAY,
             UTC_TIMESTAMP(6) - INTERVAL 40 DAY, REPEAT('a', 64), UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))" >>"$LOG" 2>&1
SUCC_BEFORE="$(sql "SELECT COUNT(*) FROM backup_runs WHERE status='succeeded'")"
check "retention refuses to mark anything expired when the repository cannot be listed" bash -c "! ${T[*]} exec -T -e RESTIC_REPOSITORY=/nonexistent/offsite-repo backup alt-backup prune"
# A valid but EMPTY repository (wrong destination configured) reaches the expiry step itself, which must refuse.
check "retention refuses to expire every backup when the repository lists no snapshot" agent bash -c '
    export RESTIC_REPOSITORY=/tmp/empty-repo; restic init --quiet >/dev/null
    out="$(alt-backup prune 2>&1)"; rc=$?; echo "$out"; [[ $rc != 0 && "$out" == *"lists no snapshot"* ]]'
check "nothing was marked expired by the failed listing" test "$(sql "SELECT COUNT(*) FROM backup_runs WHERE status='succeeded'")" == "$SUCC_BEFORE"
check "retention run succeeds" agent alt-backup prune
check "a snapshot missing from the repository is marked expired" test "$(sql "SELECT status FROM backup_runs WHERE id='01kgzne0000000000000000000'")" == expired
check "every real snapshot is still succeeded" test "$(sql "SELECT COUNT(*) FROM backup_runs WHERE status='succeeded'")" == "$((SUCC_BEFORE - 1))"
check "key rotation drill: new key opens every snapshot, the old key no longer does (SEC-02)" bash -c "docker run --rm -i --entrypoint bash --tmpfs /tmp sms20-backup:dev -s < tests/backup/key-rotation-drill.sh | tee $OUT/key-rotation-drill.txt | grep -q 'KEY ROTATION DRILL OK'"

sql "SELECT id, status, point_in_time, restore_seconds, total_seconds, rpo_window_seconds, checksums_match, others_unchanged, smoke_login_ok FROM restore_drills ORDER BY created_at" > "$OUT/restore_drills.tsv" 2>/dev/null
sql "SELECT kind, \`trigger\`, database_name, status, duration_ms, size_bytes, stored_bytes, LEFT(checksum_sha256, 12), LEFT(snapshot_id, 8), binlog_file, last_event_at FROM backup_runs ORDER BY started_at" > "$OUT/backup_runs.tsv" 2>/dev/null
say "== $PASS passed, $FAIL failed"
((FAIL == 0))
