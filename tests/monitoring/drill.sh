#!/usr/bin/env bash
# Live alert drill (Prompt 11 §12 "alert rules fire in a drill (scripted test)", AC3; ADR 0015).
# Runs against the development stack plus compose.monitoring.yaml and proves the WHOLE path, not just the rules:
# exporter/textfile -> Prometheus -> rule -> Alertmanager -> receiver (Mailpit e-mail). Three real alerts:
#   Watchdog                   always firing (pipeline heartbeat)
#   BackupFailed               a REAL central backup that fails (unavailable destination), reported by the agent
#   NotificationQueueWaitHigh  the queue worker is stopped and a job waits more than 5 minutes in "notifications"
# Every alert's rule logic is also unit-tested (make monitoring-test). The injected data is removed afterwards.
# Output: docs/evidence/latest/monitoring/alert-drill.txt
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT" || exit 1
DEV=(docker compose -f compose.yaml -f compose.dev.yaml)
MON=("${DEV[@]}" -f compose.monitoring.yaml)
OUT=docs/evidence/latest/monitoring; mkdir -p "$OUT"; LOG="$OUT/alert-drill.txt"; : > "$LOG"
say() { printf '%s %s\n' "$(date -u +%T)" "$*" | tee -a "$LOG"; }
PASS=0; FAIL=0; QUEUE_KEY=""

restore() {
    # A successful central backup replaces the failed one (BackupFailed resolves).
    "${DEV[@]}" exec -T backup alt-backup central >/dev/null 2>&1 || true
    "${DEV[@]}" exec -T redis redis-cli DEL "$QUEUE_KEY" >/dev/null 2>&1 || true
    "${DEV[@]}" start queue >/dev/null 2>&1 || true
}
trap restore EXIT

say "== Live alert drill"
"${DEV[@]}" up -d --wait mailpit redis mysql app scheduler queue web >/dev/null 2>&1 || { say "development stack did not start"; exit 1; }
"${MON[@]}" up -d --wait prometheus alertmanager node-exporter mysqld-exporter redis-exporter blackbox-exporter >/dev/null 2>&1 \
    || { say "monitoring stack did not start"; exit 1; }
"${DEV[@]}" exec -T mailpit wget -qO- --header 'Content-Type: application/json' --method=DELETE http://localhost:8025/api/v1/messages >/dev/null 2>&1 || true
PREFIX="$("${DEV[@]}" exec -T app php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo config("database.redis.options.prefix");')"
QUEUE_KEY="${PREFIX}queues:notifications"

# 1. A real failed backup: the central backup with an unavailable off-server destination.
"${DEV[@]}" exec -T -e RESTIC_REPOSITORY=/nonexistent/offsite-repo backup alt-backup central >/dev/null 2>&1
say "injected: a central backup failed for real (unavailable destination), recorded by the agent"
# 2. A notification job waiting 6 minutes while the worker is stopped.
"${DEV[@]}" stop queue >/dev/null 2>&1
"${DEV[@]}" exec -T redis redis-cli RPUSH "$QUEUE_KEY" "{\"uuid\":\"drill\",\"displayName\":\"AlertDrill\",\"job\":\"none\",\"data\":{},\"createdAt\":$(( $(date +%s) - 360 ))}" >/dev/null
"${DEV[@]}" exec -T scheduler php artisan monitoring:write-metrics >/dev/null
say "injected: notifications job created 6 minutes ago, queue worker stopped"

# ALERTS{alertname="X", alertstate="firing"} has a result only while the alert fires.
# The query result is captured first, then searched: grep -q in a pipe can end the pipe early (SC2337).
firing() { local result
    result="$("${MON[@]}" exec -T prometheus wget -qO- "http://localhost:9090/api/v1/query?query=ALERTS%7Balertname%3D%22$1%22%2Calertstate%3D%22firing%22%7D" 2>/dev/null)"
    grep -q '"result":\[{' <<<"$result" && echo firing; }
mailed() { "${DEV[@]}" exec -T mailpit wget -qO- "http://localhost:8025/api/v1/search?query=$1" 2>/dev/null | grep -o '"messages_count":[0-9]*' | cut -d: -f2; }

for alert in Watchdog BackupFailed NotificationQueueWaitHigh; do
    start=$(date +%s); state=""
    while (( $(date +%s) - start < 420 )); do
        "${DEV[@]}" exec -T scheduler php artisan monitoring:write-metrics >/dev/null 2>&1   # keep the queue age current
        [[ -n "$(firing "$alert")" ]] && { state=firing; break; }
        sleep 10
    done
    if [[ "$state" == firing ]]; then say "Prometheus: $alert firing after $(( $(date +%s) - start )) s"; else say "Prometheus: $alert NOT firing"; fi
    start=$(date +%s); n=0
    while (( $(date +%s) - start < 180 )); do
        n="$(mailed "$alert")"; [[ "${n:-0}" -gt 0 ]] && break; sleep 5
    done
    if [[ "$state" == firing && "${n:-0}" -gt 0 ]]; then PASS=$((PASS + 1)); say "PASS  $alert delivered by Alertmanager to the receiver ($n e-mail)"
    else FAIL=$((FAIL + 1)); say "FAIL  $alert (state ${state:-none}, e-mails ${n:-0})"; fi
done

restore; trap - EXIT
"${DEV[@]}" exec -T scheduler php artisan monitoring:write-metrics >/dev/null 2>&1
say "injected data removed, queue worker restarted"
say "== $PASS passed, $FAIL failed"
((FAIL == 0))
