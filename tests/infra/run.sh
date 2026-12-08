#!/usr/bin/env bash
# KVM 4 provisioning script tests (Prompt 11 AC4; ADR 0016; INF-01, CLAUDE.md rule 8). Runs on the host with Docker.
#   1. ShellCheck on every provisioning and backup-agent script.
#   2. Plan mode renders every file with no unresolved placeholder, and the rendered files keep the security
#      properties the runbook promises (localhost-only services, SSH keys only, measured sizes, six queues).
#   3. The rendered Prometheus and Alertmanager files pass promtool / amtool.
#   4. The authorization gate: as root inside a throw-away Ubuntu container, a real run is REFUSED without a record,
#      with an uncommitted record, with a record that does not name the script or the host, on the wrong host and with
#      measurement markers; it passes the gate only with a committed record naming both (and then runs no step).
#   5. D-54: a live media package on the host stops the run.
# Output: docs/evidence/latest/infra/infra-tests.txt
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT" || exit 1
OUT=docs/evidence/latest/infra; mkdir -p "$OUT"; LOG="$OUT/infra-tests.txt"; : > "$LOG"
PASS=0; FAIL=0
ok() { PASS=$((PASS + 1)); echo "PASS  $1" | tee -a "$LOG"; }
ko() { FAIL=$((FAIL + 1)); echo "FAIL  $1" | tee -a "$LOG"; }
check() { local n="$1"; shift; if "$@" >>"$LOG" 2>&1; then ok "$n"; else ko "$n"; fi; }
refused() { local n="$1" want="$2"; shift 2; local out; out="$("$@" 2>&1)"; echo "$out" >>"$LOG"
    if grep -q "REFUSED: .*$want" <<<"$out"; then ok "$n"; else ko "$n (wanted refusal: $want)"; fi; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
SHELLCHECK=koalaman/shellcheck:stable
UBUNTU=ubuntu:24.04
PROM=prom/prometheus:v3.16.0@sha256:e04987641b57704f408e31f6373ba4138ecf27cb4a165d24aabb6c38fddd0f06
AM=prom/alertmanager:v0.35.1@sha256:4e3d029e69c7f61dd53a2b31a3dc427a2b81736cffca185c0854075e07969e36

# ---- 1. ShellCheck ---------------------------------------------------------------------------------------------
mapfile -t scripts < <(ls infra/kvm4/provision.sh infra/kvm4/lib/*.sh infra/kvm4/steps/*.sh infra/backup/bin/alt-backup infra/backup/lib/*.sh tests/backup/*.sh tests/monitoring/*.sh tests/infra/run.sh tests/infra/tiles.sh)
check "ShellCheck: ${#scripts[@]} scripts" docker run --rm -v "$ROOT:/src:ro" -w /src "$SHELLCHECK" -S warning -x -P infra/backup/lib:infra/kvm4/lib "${scripts[@]}"

# ---- 2. plan mode rendering ------------------------------------------------------------------------------------
R="$WORK/render"; mkdir -p "$R"
check "plan mode runs every step without changing this machine" env RENDER_ROOT="$R" infra/kvm4/provision.sh --plan --env=infra/kvm4/provision.env.example
check "no unresolved placeholder in any rendered file" bash -c "! grep -rE '\\\$\\{[A-Z_]+\\}' '$R/etc'"
check "MySQL listens on localhost only, binlog on" bash -c "grep -q '^bind-address = 127.0.0.1' '$R/etc/mysql/mysql.conf.d/zz-sms20.cnf' && grep -q '^log_bin' '$R/etc/mysql/mysql.conf.d/zz-sms20.cnf'"
check "MySQL buffer pool comes from the measured input, not a default" grep -q '^innodb_buffer_pool_size = MEASURE-ME' "$R/etc/mysql/mysql.conf.d/zz-sms20.cnf"
check "Redis bound to localhost, no eviction of queues" bash -c "grep -q '^bind 127.0.0.1' '$R/etc/redis/conf.d/sms20.conf' && grep -q 'noeviction' '$R/etc/redis/conf.d/sms20.conf'"
check "SSH: keys only, no root login" bash -c "grep -q '^PasswordAuthentication no' '$R/etc/ssh/sshd_config.d/10-sms20.conf' && grep -q '^PermitRootLogin no' '$R/etc/ssh/sshd_config.d/10-sms20.conf'"
check "UFW opens only 22, 80 and 443" bash -c "env RENDER_ROOT='$WORK/r2' infra/kvm4/provision.sh --plan --env=infra/kvm4/provision.env.example --only=hardening | grep -E 'ufw (allow|limit)' | sort | tr '\n' ' ' | grep -qx '\[plan\] ufw allow 443/tcp \[plan\] ufw allow 80/tcp \[plan\] ufw limit 22/tcp '"
check "Supervisor runs the six queues (§19.2.2)" bash -c "[[ \$(grep -c '^\[program:sms20-' '$R/etc/supervisor/conf.d/sms20-queues.conf') == 6 ]]"
check "every monitoring component listens on 127.0.0.1 only" bash -c "for f in prometheus prometheus-alertmanager prometheus-node-exporter prometheus-blackbox-exporter prometheus-mysqld-exporter prometheus-redis-exporter; do grep -q 'listen-address=127.0.0.1:' '$R/etc/default/'\$f || exit 1; done"
check "PHP-FPM pool clears the environment (D5-2: no provisioning/restore secrets in PHP-FPM)" grep -q '^clear_env = yes' "$R/etc/php/8.4/fpm/pool.d/sms20.conf"
check "backup timers: nightly, 15-minute binlog shipping, work queue" bash -c "grep -q 'OnCalendar=\*-\*-\* 01:30:00 UTC' '$R/etc/systemd/system/alt-backup-nightly.timer' && grep -q 'OnCalendar=\*:0/15' '$R/etc/systemd/system/alt-backup-binlog.timer' && test -f '$R/etc/systemd/system/alt-backup-work.timer'"
check "no production artefact shares the host PID namespace (security re-review R-4)" bash -c "! grep -rqE '^\\s*pid: *host' compose.yaml infra/"
check "nginx site proxies no monitoring endpoint" bash -c "! grep -Eq '9090|9093|9100|9104|9115|9121' '$R/etc/nginx/sites-available/sms20.conf'"
chmod -R a+rX "$R"

# ---- 3. rendered monitoring configuration ----------------------------------------------------------------------
check "rendered Prometheus configuration and rules are valid" docker run --rm -v "$R/etc/prometheus:/etc/prometheus:ro" --entrypoint promtool "$PROM" check config /etc/prometheus/prometheus.yml
check "rendered Alertmanager configuration is valid" docker run --rm -v "$R/etc/prometheus:/c:ro" --entrypoint amtool "$AM" check-config /c/alertmanager.yml

# ---- 4./5. authorization gate (as root, in a throw-away container and git repository) --------------------------
# The fixture repository has a bare "origin": a record must be committed AND pushed (on a remote-tracking branch).
G="$WORK/gate"; O="$WORK/origin.git"; mkdir -p "$G/infra" "$G/docs/decisions/deployments"
cp -r infra/kvm4 infra/backup infra/monitoring "$G/infra/"
sed -e 's/MEASURE-ME/8G/' infra/kvm4/provision.env.example > "$G/real.env"
sed -e 's/MEASURE-ME/8G/; s/^TARGET_HOSTNAME=.*/TARGET_HOSTNAME=sms20-gate-test/' infra/kvm4/provision.env.example > "$G/gate.env"
sed -e 's/MEASURE-ME/8G/; s/^TARGET_HOSTNAME=.*/TARGET_HOSTNAME=sms20-gate/' infra/kvm4/provision.env.example > "$G/prefix.env"
{ cat "$G/gate.env"; echo "PLAN=1"; } > "$G/extra.env"
gate() {   # hostname env-file args...
    local host="$1" env="$2"; shift 2
    docker run --rm --hostname "$host" -v "$G:/repo" -v "$O:/origin.git" -w /repo "$UBUNTU" bash -c \
        'apt-get -qq update >/dev/null 2>&1; apt-get -qq install -y git >/dev/null 2>&1; git config --global --add safe.directory "*"; infra/kvm4/provision.sh "$@"' _ --env="$env" "$@"
}
commit() { git -C "$G" add -A && git -C "$G" -c user.name=t -c user.email=t@example.invalid commit -q -m "$1"; }
record() {   # path authorizes host valid-until
    printf 'Authorization record (test fixture only)\nAuthorizes: %s\nHost: %s\nValid until: %s\n' "$2" "$3" "$4" > "$G/$1"
}
git init -q --bare "$O"
git -C "$G" init -q && git -C "$G" remote add origin /origin.git && commit init
refused "real run without an authorization record is refused" "no authorization record" gate sms20-gate-test /repo/gate.env --only=none
refused "real run with measurement markers is refused" "must be measured" gate sms20-gate-test /repo/infra/kvm4/provision.env.example --only=none
refused "an environment file cannot set anything but provisioning settings (PLAN=1)" "is not a provisioning setting" gate sms20-gate-test /repo/extra.env --only=none
refused "plan mode never renders into /" "never /" env RENDER_ROOT=/ infra/kvm4/provision.sh --plan --env=infra/kvm4/provision.env.example
REC="docs/decisions/deployments/2026-12-02-AUTHORIZED-gate-test.md"
record "$REC" infra/kvm4/provision.sh sms20-gate-test 2099-12-31
refused "an uncommitted record is refused" "not committed" gate sms20-gate-test /repo/gate.env --authorization="$REC" --only=none
commit record
refused "a committed record that was never pushed is refused" "not on any remote branch" gate sms20-gate-test /repo/gate.env --authorization="$REC" --only=none
git -C "$G" push -q origin HEAD:main 2>/dev/null || git -C "$G" -c protocol.file.allow=always push -q "$O" HEAD:main
git -C "$G" fetch -q origin 2>/dev/null || git -C "$G" fetch -q "$O" "+refs/heads/*:refs/remotes/origin/*"
refused "a record for another host is refused (wrong machine)" "not the authorized target" gate other-host /repo/gate.env --authorization="$REC" --only=none
refused "a host name that only starts like the record's host is refused (exact match)" "does not name the target host" gate sms20-gate /repo/prefix.env --authorization="$REC" --only=none
OTHER="docs/decisions/deployments/2026-12-02-AUTHORIZED-other.md"
record "$OTHER" infra/kvm4/other.sh sms20-gate-test 2099-12-31
EXPIRED="docs/decisions/deployments/2026-01-01-AUTHORIZED-expired.md"
record "$EXPIRED" infra/kvm4/provision.sh sms20-gate-test 2026-01-31
NOAUTH="docs/decisions/deployments/2026-12-02-note.md"
record "$NOAUTH" infra/kvm4/provision.sh sms20-gate-test 2099-12-31
commit more && git -C "$G" push -q "$O" HEAD:main && git -C "$G" fetch -q "$O" "+refs/heads/*:refs/remotes/origin/*"
refused "a record that does not name the script is refused" "does not name infra/kvm4/provision.sh" gate sms20-gate-test /repo/gate.env --authorization="$OTHER" --only=none
refused "an expired record is refused" "expired on 2026-01-31" gate sms20-gate-test /repo/gate.env --authorization="$EXPIRED" --only=none
refused "a record without AUTHORIZED in its name is refused" "must contain AUTHORIZED" gate sms20-gate-test /repo/gate.env --authorization="$NOAUTH" --only=none
refused "a record outside the deployments folder is refused" "must be inside" gate sms20-gate-test /repo/gate.env --authorization=infra/kvm4/provision.env.example --only=none
echo "# local change" >> "$G/infra/kvm4/steps/10-hardening.sh"
refused "modified provisioning scripts are refused" "local changes" gate sms20-gate-test /repo/gate.env --authorization="$REC" --only=none
git -C "$G" checkout -q -- infra
out="$(gate sms20-gate-test /repo/gate.env --authorization="$REC" --only=none 2>&1)"; echo "$out" >>"$LOG"
if grep -q "authorized by 2026-12-02-AUTHORIZED-gate-test.md" <<<"$out" && grep -q "done." <<<"$out"; then ok "a pushed, valid record naming the script and the host passes the gate"; else ko "valid record passes the gate"; fi
out="$(docker run --rm --hostname sms20-gate-test -v "$G:/repo" -v "$O:/origin.git" -w /repo "$UBUNTU" bash -c \
    'apt-get -qq update >/dev/null 2>&1; apt-get -qq install -y git >/dev/null 2>&1; git config --global --add safe.directory "*"
     mkdir -p /stub; printf "#!/bin/sh\necho \"ii  jitsi-videobridge2 2.3 all\"\n" > /stub/dpkg; chmod +x /stub/dpkg
     PATH=/stub:$PATH infra/kvm4/provision.sh --env=/repo/gate.env --authorization='"$REC"' --only=none' 2>&1)"
echo "$out" >>"$LOG"
if grep -q "REFUSED: .*D-54" <<<"$out"; then ok "D-54: a live media package on the host stops the run"; else ko "D-54 live media refusal"; fi

echo "== $PASS passed, $FAIL failed" | tee -a "$LOG"
((FAIL == 0))
