# shellcheck shell=bash
# Downloads of tenant database exports and the expiry of manual exports (Prompt 13, D13-1, D-45; §19.1 "Protection
# and Access", "Retention"; ADR 0018). Each function runs at the top level of its own alt-backup process (common.sh).
#
# Staging (D13-1): the platform user's request (tenant_export_downloads, status requested) is claimed, the export's
# artefacts are read back from the encrypted repository, checked against the recorded checksum, and encrypted to
# AfroLandTech's export PUBLIC key before anything is written where the application can read it:
#
#   bundle.tar = key.bin      RSA-OAEP (SHA-256) envelope: "<passphrase hex>\n<sha256 of payload.tar>\n"
#                payload.enc  AES-256-CBC, PBKDF2-SHA256 (600000 iterations, random salt) of payload.tar
#                README.txt   how to decrypt and verify with openssl (no AfroLandTech software needed)
#
#   payload.tar = <database>.sql (+ files.tar when the export included files) + manifest.json (checksums)
#
# The private key is never on the server, so neither the agent, the application nor anyone holding the staging copy
# can read it. The SHA-256 inside the envelope lets the holder of the private key verify the decrypted payload; the
# SHA-256 of the bundle (staged_sha256) is checked by the application before it serves the single-use link.

: "${ALT_EXPORT_PUBLIC_KEY_FILE:=/etc/alt-backup/keys/export-public-key.pem}"
: "${ALT_EXPORT_STAGING_DIR:=/data/export-staging}"
: "${ALT_EXPORT_STAGED_HOURS:=24}"            # a staged bundle not fetched in time is deleted (application: exports:expire)
: "${ALT_EXPORT_MIN_RSA_BITS:=3072}"

DOWNLOAD_ID=""
record_download_failure() {   # rc
    if (($1 != 0)) && [[ -n "$DOWNLOAD_ID" ]]; then
        rm -f "$ALT_EXPORT_STAGING_DIR/$DOWNLOAD_ID.tar.part" 2>/dev/null || true
        q "UPDATE tenant_export_downloads SET status='failed', error=$(sq "$(printf '%s' "${LAST_ERR:-staging failed}" | sanitize)"),
             updated_at=UTC_TIMESTAMP(6) WHERE id='$DOWNLOAD_ID' AND status='staging'" >/dev/null
    fi
}

# The recipient key: RSA, at least ALT_EXPORT_MIN_RSA_BITS bits. Sets EXPORT_KEY_FP to the SHA-256 of its DER form (the
# fingerprint recorded on the download, so AfroLandTech knows which private key opens it). Called directly, never in a
# command substitution, so a refusal keeps its message for the EXIT handler.
EXPORT_KEY_FP=""
export_key_fingerprint() {
    local text bits
    [[ -r "$ALT_EXPORT_PUBLIC_KEY_FILE" ]] || fail "the AfroLandTech export public key is not installed ($ALT_EXPORT_PUBLIC_KEY_FILE; docs/runbooks/offboard-a-school.md)"
    text="$(openssl pkey -pubin -in "$ALT_EXPORT_PUBLIC_KEY_FILE" -noout -text 2>/dev/null)" || fail "the export public key cannot be read"
    [[ "$text" =~ Public-Key:\ \(([0-9]+)\ bit\) && "$text" == *Modulus:* ]] || fail "the export public key is not an RSA key"
    bits="${BASH_REMATCH[1]}"
    ((bits >= ALT_EXPORT_MIN_RSA_BITS)) || fail "the export public key has $bits bits; at least $ALT_EXPORT_MIN_RSA_BITS are required"
    EXPORT_KEY_FP="$(openssl pkey -pubin -in "$ALT_EXPORT_PUBLIC_KEY_FILE" -outform DER 2>/dev/null | sha256sum | cut -d' ' -f1)"
    [[ "$EXPORT_KEY_FP" =~ ^[0-9a-f]{64}$ ]] || fail "the export public key fingerprint could not be computed"
}

process_downloads() {
    local id failed=0
    while id="$(q "SELECT id FROM tenant_export_downloads WHERE status='requested' ORDER BY requested_at, id LIMIT 1")" && [[ -n "$id" ]]; do
        valid_ulid "$id" || fail "unexpected download id"
        local claimed
        claimed="$(q "UPDATE tenant_export_downloads SET status='staging', updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='requested'; SELECT ROW_COUNT()")" \
            || fail "could not claim download $id"
        [[ "$claimed" == 1 ]] || continue
        if ! "$SELF" stage-one "$id"; then
            failed=$((failed + 1))
            q "UPDATE tenant_export_downloads SET status='failed', error=COALESCE(error, 'staging stopped unexpectedly (see the agent log)'),
                 updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='staging'" >/dev/null
        fi
    done
    ((failed == 0)) || fail "$failed download(s) could not be staged"
}

stage_download() {   # download_id   (top level of its own process)
    local id="$1" row job status expired db_snap db_name db_sum files_snap fp dir payload pass sum bundle size
    valid_ulid "$id" || fail "invalid download id"
    DOWNLOAD_ID="$id"; EXIT_HOOKS+=(record_download_failure)
    [[ -d "$ALT_EXPORT_STAGING_DIR" && -w "$ALT_EXPORT_STAGING_DIR" ]] || fail "the export staging directory is not mounted writable"
    export_key_fingerprint; fp="$EXPORT_KEY_FP"

    # Security review S13-1 (defence in depth, the application checks the same): only an approved MANUAL export,
    # requested by the person asking for the download, approved by someone else, of a school that is not Deleted.
    row="$(q "SELECT e.id, e.status, (e.expired_at IS NOT NULL OR (e.expires_at IS NOT NULL AND e.expires_at <= UTC_TIMESTAMP(6))),
                     r.snapshot_id, r.database_name, r.checksum_sha256, COALESCE(f.snapshot_id, '-'),
                     (e.\`trigger\` = 'manual' AND e.requested_by IS NOT NULL AND e.approved_by IS NOT NULL
                      AND e.approved_by <> e.requested_by AND e.requested_by = d.requested_by AND t.status <> 'deleted')
              FROM tenant_export_downloads d JOIN export_jobs e ON e.id = d.export_job_id JOIN tenants t ON t.id = e.tenant_id
              JOIN backup_runs r ON r.id = e.backup_run_id LEFT JOIN backup_runs f ON f.id = e.files_backup_run_id
              WHERE d.id='$id'")"
    IFS=$'\t' read -r job status expired db_snap db_name db_sum files_snap allowed <<<"$row"
    valid_ulid "${job:-}" || fail "the export of this download was not found"
    [[ "${allowed:-0}" == 1 ]] || fail "only the requester of an approved manual export can download it (D-45)"
    [[ "$status" == succeeded && "$expired" == 0 ]] || fail "only a finished, unexpired export can be downloaded"
    [[ "$db_snap" =~ ^[0-9a-f]{64}$ && "$db_sum" =~ ^[0-9a-f]{64}$ ]] && valid_db "$db_name" || fail "the export has no usable snapshot"

    dir="$STAGING/download-$id"; payload="$dir/payload"
    EXIT_HOOKS+=(drop_staging_dir)
    # shellcheck disable=SC2034 # read by drop_staging_dir (lib/dump.sh), sourced with this file by alt-backup
    STAGING_TO_DROP="$dir"
    umask 077; mkdir -p "$payload"

    # The database dump, checked against the checksum recorded when it was taken (end-to-end integrity).
    restic dump "$db_snap" "/$db_name.sql" > "$payload/$db_name.sql"
    [[ "$(sha256sum "$payload/$db_name.sql" | cut -d' ' -f1)" == "$db_sum" ]] || fail "the dump read back does not match its recorded checksum"
    local files_entry=''
    if [[ "$files_snap" =~ ^[0-9a-f]{64}$ ]]; then
        restic dump --archive tar "$files_snap" / > "$payload/files.tar"
        files_entry=", {\"file\": \"files.tar\", \"sha256\": \"$(sha256sum "$payload/files.tar" | cut -d' ' -f1)\"}"
    fi
    printf '{"export_job": "%s", "database": "%s", "files": [{"file": "%s.sql", "sha256": "%s"}%s]}\n' \
        "$job" "$db_name" "$db_name" "$db_sum" "$files_entry" > "$payload/manifest.json"
    tar -C "$payload" -cf "$dir/payload.tar" .
    rm -rf "${payload:?}"

    # Encrypt to the public key. The passphrase exists only in this process's private staging directory.
    sum="$(sha256sum "$dir/payload.tar" | cut -d' ' -f1)"
    pass="$(openssl rand -hex 32)"
    printf '%s' "$pass" > "$dir/pass"
    printf '%s\n%s\n' "$pass" "$sum" | openssl pkeyutl -encrypt -pubin -inkey "$ALT_EXPORT_PUBLIC_KEY_FILE" \
        -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 -out "$dir/key.bin"
    openssl enc -aes-256-cbc -salt -pbkdf2 -iter 600000 -md sha256 -pass "file:$dir/pass" -in "$dir/payload.tar" -out "$dir/payload.enc"
    rm -f "$dir/pass" "$dir/payload.tar"
    unset pass
    cat > "$dir/README.txt" <<EOF
AfroLandTech tenant database export (export job $job, download $id).
Encrypted to the AfroLandTech export key with SHA-256 fingerprint $fp (DER public key).

1. openssl pkeyutl -decrypt -inkey export-private-key.pem -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 -in key.bin -out envelope.txt
2. head -n 1 envelope.txt | tr -d '\n' > pass.txt
3. openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -pass file:pass.txt -in payload.enc -out payload.tar
4. sha256sum payload.tar must equal the second line of envelope.txt
5. tar -xf payload.tar; check every file against manifest.json; then shred pass.txt and envelope.txt.
EOF
    bundle="$ALT_EXPORT_STAGING_DIR/$id.tar"
    tar -C "$dir" -cf "$bundle.part" key.bin payload.enc README.txt
    chmod 640 "$bundle.part"
    mv -f "$bundle.part" "$bundle"
    size="$(stat -c %s "$bundle")"
    q "UPDATE tenant_export_downloads SET status='ready', staged_name='$id.tar', staged_bytes=$size,
         staged_sha256='$(sha256sum "$bundle" | cut -d' ' -f1)', recipient_key_fingerprint='$fp', ready_at=UTC_TIMESTAMP(6),
         staged_expires_at=DATE_ADD(UTC_TIMESTAMP(6), INTERVAL $((ALT_EXPORT_STAGED_HOURS)) HOUR), error=NULL, updated_at=UTC_TIMESTAMP(6)
       WHERE id='$id' AND status='staging'" >/dev/null
    rm -rf "${dir:?}"
    log "staged encrypted download $id ($size bytes, key ${fp:0:12})"
}

# Manual exports have their own, shorter expiry (§19.1 Retention, D-45): when it passes, their snapshots are removed
# from the repository and the expiry is recorded in the export history. Scheduled and pre-deletion exports follow the
# retention policy (prune) and §9.10 respectively, never this.
expire_manual_exports() {
    local rows id snap fsnap n=0
    rows="$(q "SELECT e.id, COALESCE(r.snapshot_id, '-'), COALESCE(f.snapshot_id, '-') FROM export_jobs e
               LEFT JOIN backup_runs r ON r.id = e.backup_run_id LEFT JOIN backup_runs f ON f.id = e.files_backup_run_id
               WHERE e.trigger = 'manual' AND e.status = 'succeeded' AND e.expires_at IS NOT NULL AND e.expires_at <= UTC_TIMESTAMP(6)
               ORDER BY e.expires_at, e.id")"
    while IFS=$'\t' read -r id snap fsnap; do
        [[ -n "${id:-}" ]] || continue
        valid_ulid "$id" || fail "unexpected export job id"
        local forget=()
        [[ "$snap" =~ ^[0-9a-f]{64}$ ]] && forget+=("$snap")
        [[ "$fsnap" =~ ^[0-9a-f]{64}$ ]] && forget+=("$fsnap")
        if ((${#forget[@]} > 0)); then restic forget --quiet "${forget[@]}" >/dev/null; fi
        q "UPDATE backup_runs r JOIN export_jobs e ON r.id IN (e.backup_run_id, e.files_backup_run_id)
             SET r.status='expired', r.expired_at=UTC_TIMESTAMP(6), r.updated_at=UTC_TIMESTAMP(6) WHERE e.id='$id' AND r.status='succeeded';
           UPDATE export_jobs SET status='expired', expired_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id='$id' AND status='succeeded'" >/dev/null
        n=$((n + 1))
    done <<<"$rows"
    log "expired $n manual export(s)"
}
