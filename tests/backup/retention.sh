#!/usr/bin/env bash
# Retention pruning with a simulated calendar (Prompt 11 §12; BAK-01 "retention 14/8/12", §19.3).
# Runs INSIDE the backup container (piped to `bash -s`): it sources the agent's own library and calls the production
# forget_by_policy function against a throw-away local repository holding scheduled snapshots over 400 days: one per
# day for the newest 70 days, then one every 4th day (enough to cover every week and month bucket, and much faster). The expected survivors are computed independently here from the §19.3 rule (newest snapshot of each of the
# 14 newest days, 8 newest ISO weeks and 12 newest months) and compared with what restic kept.
set -euo pipefail
# shellcheck source=/dev/null
source /opt/alt-backup/lib/common.sh
# shellcheck source=/dev/null
source /opt/alt-backup/lib/dump.sh
export RESTIC_REPOSITORY=/tmp/retention-repo RESTIC_PASSWORD_FILE=/tmp/retention-pass
umask 077
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$RESTIC_PASSWORD_FILE"
rm -rf "$RESTIC_REPOSITORY"; restic init --quiet >/dev/null
echo "simulated backup" > /tmp/retention.sql

days=400; base="2026-12-02"; offsets=()
for ((i = 0; i < days; i++)); do ((i < 70 || i % 4 == 0)) && offsets+=("$i"); done
for ((k = ${#offsets[@]} - 1; k >= 0; k--)); do
    RESTIC_TIME="$(date -u -d "$base - ${offsets[$k]} days" '+%F 01:30:00')" restic_store_file /tmp/retention.sql x.sql kind:tenant db:alt_tenant_sim trigger:scheduled >/dev/null
done
# A pre-deletion backup must never be removed by the automatic policy (§9.10, Prompt 13).
RESTIC_TIME="$(date -u -d "$base - 300 days" '+%F 02:00:00')" restic_store_file /tmp/retention.sql x.sql kind:tenant db:alt_tenant_sim trigger:pre_deletion >/dev/null

forget_by_policy
kept="$(restic snapshots --json --tag trigger:scheduled | jq -r '.[].time[0:10]' | sort -u)"
predeletion="$(restic snapshots --json --tag trigger:pre_deletion | jq 'length')"

# Independent expectation, newest first.
declare -A day week month; nd=0; nw=0; nm=0; expected=()
for i in "${offsets[@]}"; do
    d="$(date -u -d "$base - $i days" +%F)"; w="$(date -u -d "$d" +%G-%V)"; m="${d:0:7}"; keep=0
    if ((nd < ALT_BACKUP_KEEP_DAILY)) && [[ -z "${day[$d]:-}" ]]; then day[$d]=1; nd=$((nd + 1)); keep=1; fi
    if ((nw < ALT_BACKUP_KEEP_WEEKLY)) && [[ -z "${week[$w]:-}" ]]; then week[$w]=1; nw=$((nw + 1)); keep=1; fi
    if ((nm < ALT_BACKUP_KEEP_MONTHLY)) && [[ -z "${month[$m]:-}" ]]; then month[$m]=1; nm=$((nm + 1)); keep=1; fi
    ((keep)) && expected+=("$d")
done
expected_sorted="$(printf '%s\n' "${expected[@]}" | sort -u)"

echo "policy: daily $ALT_BACKUP_KEEP_DAILY, weekly $ALT_BACKUP_KEEP_WEEKLY, monthly $ALT_BACKUP_KEEP_MONTHLY; ${#offsets[@]} snapshots over $days simulated days"
echo "kept $(wc -l <<<"$kept") scheduled snapshots; expected $(wc -l <<<"$expected_sorted"); pre-deletion kept: $predeletion"
echo "oldest kept: $(head -n 1 <<<"$kept"); newest kept: $(tail -n 1 <<<"$kept")"
rm -rf "$RESTIC_REPOSITORY" "$RESTIC_PASSWORD_FILE" /tmp/retention.sql
if [[ "$kept" == "$expected_sorted" && "$predeletion" == 1 ]]; then echo "RETENTION OK"; else
    echo "RETENTION MISMATCH"; diff <(echo "$expected_sorted") <(echo "$kept") || true; exit 1
fi
