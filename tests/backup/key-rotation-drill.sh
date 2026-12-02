#!/usr/bin/env bash
# Backup key rotation drill (Prompt 11; SEC-02 "key rotation runbook drill"; docs/runbooks/backup-key-management.md).
# Runs INSIDE a throw-away backup-agent container (piped to `bash -s`) against a local repository, following the
# runbook's rotation steps 1-4: add a new key, switch to it, remove the old key, prove the old key no longer opens the
# repository while every snapshot is still readable with the new one.
set -euo pipefail
export RESTIC_REPOSITORY=/tmp/rotation-repo
umask 077
new_key() { head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$1"; }
new_key /tmp/old.key; new_key /tmp/new.key
export RESTIC_PASSWORD_FILE=/tmp/old.key
restic init --quiet >/dev/null
echo "school backup before rotation" > /tmp/data.sql
before="$(restic backup --json --quiet --stdin --stdin-filename data.sql < /tmp/data.sql | jq -r 'select(.message_type=="summary") | .snapshot_id')"
echo "step 0: repository with one snapshot (${before:0:8}) under the old key"

restic key add --quiet --new-password-file /tmp/new.key
echo "step 1: new key added ($(restic key list --json | jq length) keys)"

export RESTIC_PASSWORD_FILE=/tmp/new.key
restic snapshots --quiet >/dev/null
old_id="$(restic key list --json | jq -r '.[] | select(.current == false) | .id')"
echo "step 2: switched to the new key; snapshots readable"

restic key remove --quiet "$old_id"
echo "step 3: old key ${old_id:0:8} removed ($(restic key list --json | jq length) key left)"

if RESTIC_PASSWORD_FILE=/tmp/old.key restic snapshots >/dev/null 2>&1; then echo "FAIL: the old key still opens the repository"; exit 1; fi
echo "step 4: the old key no longer opens the repository"
[[ "$(restic dump --quiet "$before" /data.sql)" == "school backup before rotation" ]] || { echo "FAIL: snapshot unreadable"; exit 1; }
echo "step 4: the snapshot taken before the rotation is readable with the new key (no re-encryption needed)"
rm -rf "$RESTIC_REPOSITORY" /tmp/old.key /tmp/new.key /tmp/data.sql
echo "KEY ROTATION DRILL OK"
