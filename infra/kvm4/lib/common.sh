# shellcheck shell=bash
# KVM 4 provisioning: shared helpers (Prompt 11 task 7, ADR 0016; INF-01, D-05, D-54; CLAUDE.md rule 8).
#
# Every step is idempotent: it writes a file only when the content differs, adds a package only when missing and
# restarts a service only when its configuration changed. Values that only AfroLandTech can supply (domains, contacts,
# off-server provider, measured memory sizes) are REQUIRED inputs in /etc/sms20/provision.env; nothing is invented.

KVM4_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO_ROOT="$(cd "$KVM4_ROOT/../.." && pwd)"
PLAN="${PLAN:-0}"            # 1 = render into $RENDER_ROOT and print actions; change nothing on this machine
RENDER_ROOT="${RENDER_ROOT:-}"
CHANGED=()

log() { printf '[kvm4] %s\n' "$*"; }
die() { printf '[kvm4] REFUSED: %s\n' "$*" >&2; exit 1; }

# A file path on the target, or under RENDER_ROOT in plan mode.
target() { if [[ "$PLAN" == 1 ]]; then printf '%s%s' "$RENDER_ROOT" "$1"; else printf '%s' "$1"; fi; }

run() {   # a command that changes the machine: printed in plan mode, executed otherwise
    if [[ "$PLAN" == 1 ]]; then printf '[plan] %s\n' "$*"; else "$@"; fi
}

require_root() { [[ "$PLAN" == 1 || "$(id -u)" == 0 ]] || die "run as root (sudo)"; }

require_vars() {
    local v missing=()
    for v in "$@"; do [[ -n "${!v:-}" ]] || missing+=("$v"); done
    ((${#missing[@]} == 0)) || die "missing required values in the provisioning environment: ${missing[*]} (see docs/runbooks/kvm4-provisioning.md)"
}

# Renders ${NAME} placeholders of an allow-listed set of variables; any placeholder left over is an error.
render() {   # template -> stdout
    local text v
    text="$(<"$1")"
    for v in TARGET_HOSTNAME ADMIN_USER APP_DOMAIN CERTBOT_EMAIL APP_DIR APP_USER STORAGE_ROOT MYSQL_INNODB_BUFFER_POOL_SIZE \
             MYSQL_MAX_CONNECTIONS REDIS_MAXMEMORY RESTIC_REPOSITORY ALERT_EMAIL_TO ALERT_SMTP_SMARTHOST ALERT_SMTP_FROM \
             PHP_VERSION QUEUE_WORKERS_NOTIFICATIONS QUEUE_WORKERS_SYNC QUEUE_WORKERS_BILLING QUEUE_WORKERS_AGGREGATION \
             QUEUE_WORKERS_REPORTS QUEUE_WORKERS_DEFAULT BACKUP_NIGHTLY_AT; do
        text="${text//\$\{$v\}/${!v:-}}"
    done
    if grep -qE '\$\{[A-Z_]+\}' <<<"$text"; then die "unresolved placeholder in $1: $(grep -oE '\$\{[A-Z_]+\}' <<<"$text" | sort -u | tr '\n' ' ')"; fi
    printf '%s\n' "$text"
}

# Installs content at a path when it differs; records the change so the caller restarts only what changed.
install_content() {   # dest mode content
    local dest; dest="$(target "$1")"
    if [[ -f "$dest" ]] && [[ "$(<"$dest")" == "$3" ]]; then return 0; fi
    mkdir -p "$(dirname "$dest")"
    printf '%s\n' "$3" > "$dest.tmp.$$" && chmod "$2" "$dest.tmp.$$" && mv -f "$dest.tmp.$$" "$dest"
    CHANGED+=("$1")
    log "wrote $1"
}
install_template() { install_content "$1" "$2" "$(render "$KVM4_ROOT/files/$3")"; }
changed() { local f; for f in "${CHANGED[@]}"; do [[ "$f" == "$1"* ]] && return 0; done; return 1; }

apt_install() {
    local missing=() p
    for p in "$@"; do dpkg -s "$p" >/dev/null 2>&1 || missing+=("$p"); done
    ((${#missing[@]} == 0)) || run env DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends "${missing[@]}"
}

# ---- authorization gate (CLAUDE.md rule 8, governance rule 7, EV-21) -----------------------------------------------
# A real run needs an AfroLandTech authorization record (security review S11-8 hardening):
#   - in docs/decisions/deployments/, "AUTHORIZED" in the file name, committed, the folder without local changes;
#   - the commit that added it is on a remote-tracking branch (pushed for review, not only committed locally);
#   - the provisioning scripts themselves are unmodified (infra/ has no local changes);
#   - exact lines "Authorizes: <script>", "Host: <target host>" and "Valid until: YYYY-MM-DD" (not expired);
#   - this machine's host name is exactly the target host.
# Plan mode needs none: it changes nothing on this machine. Prompt 43 may tighten the record format further.
require_authorization() {   # script-name record-path
    local script="$1" record="$2" folder file commit until
    [[ "$PLAN" == 1 ]] && { log "plan mode: no authorization needed (nothing is changed)"; return 0; }
    [[ -n "$record" ]] || die "no authorization record given (--authorization=docs/decisions/deployments/<record>.md)"
    folder="$(realpath "$REPO_ROOT/docs/decisions/deployments")"
    file="$(realpath -e "$REPO_ROOT/$record" 2>/dev/null || realpath -e "$record" 2>/dev/null)" || die "authorization record not found: $record"
    [[ "$file" == "$folder"/* ]] || die "the authorization record must be inside docs/decisions/deployments/"
    [[ "$(basename "$file")" == *AUTHORIZED* ]] || die "the authorization record file name must contain AUTHORIZED"
    git -C "$REPO_ROOT" ls-files --error-unmatch -- "$file" >/dev/null 2>&1 || die "the authorization record is not committed"
    [[ -z "$(git -C "$REPO_ROOT" status --porcelain --untracked-files=all -- "$folder")" ]] || die "docs/decisions/deployments has uncommitted changes"
    commit="$(git -C "$REPO_ROOT" log -1 --format=%H -- "$file")"
    [[ -n "$(git -C "$REPO_ROOT" branch -r --contains "$commit" 2>/dev/null)" ]] || die "the authorization record is not on any remote branch (push it for review first)"
    [[ -z "$(git -C "$REPO_ROOT" status --porcelain --untracked-files=all -- infra)" ]] || die "the provisioning scripts have local changes (infra/ must match the repository)"
    grep -qxF "Authorizes: $script" "$file" || die "the authorization record does not name $script (line \"Authorizes: $script\")"
    grep -qxF "Host: ${TARGET_HOSTNAME:?}" "$file" || die "the authorization record does not name the target host ${TARGET_HOSTNAME} (line \"Host: ...\")"
    until="$(sed -nE 's/^Valid until: ([0-9]{4}-[0-9]{2}-[0-9]{2})$/\1/p' "$file" | head -n 1)"
    [[ -n "$until" ]] || die "the authorization record has no \"Valid until: YYYY-MM-DD\" line"
    [[ ! "$(date -u +%F)" > "$until" ]] || die "the authorization record expired on $until"
    [[ "$(hostname)" == "$TARGET_HOSTNAME" ]] || die "this machine is $(hostname), not the authorized target ${TARGET_HOSTNAME}"
    log "authorized by $(basename "$file") (valid until $until)"
}

# Reads the provisioning environment file as DATA (security review S11-8): KEY=VALUE lines for allow-listed keys only.
# Nothing in it is executed, and it cannot set PLAN, RENDER_ROOT or anything else the gate relies on.
ENV_KEYS=(TARGET_HOSTNAME ADMIN_USER ADMIN_SSH_PUBKEY_FILE APP_DOMAIN CERTBOT_EMAIL MYSQL_INNODB_BUFFER_POOL_SIZE MYSQL_MAX_CONNECTIONS
    REDIS_MAXMEMORY RESTIC_REPOSITORY ALERT_EMAIL_TO ALERT_SMTP_SMARTHOST ALERT_SMTP_FROM APP_USER APP_DIR STORAGE_ROOT PHP_VERSION
    BACKUP_NIGHTLY_AT QUEUE_WORKERS_NOTIFICATIONS QUEUE_WORKERS_SYNC QUEUE_WORKERS_BILLING QUEUE_WORKERS_AGGREGATION
    QUEUE_WORKERS_REPORTS QUEUE_WORKERS_DEFAULT MAP_TILES_ENABLED)
load_env() {   # file
    local line key value n=0
    while IFS= read -r line || [[ -n "$line" ]]; do
        n=$((n + 1))
        if [[ "$line" =~ ^[[:space:]]*(#|$) ]]; then continue; fi
        [[ "$line" =~ ^([A-Z_][A-Z0-9_]*)=(.*)$ ]] || die "line $n of the environment file is not KEY=VALUE"
        key="${BASH_REMATCH[1]}"; value="${BASH_REMATCH[2]}"
        [[ " ${ENV_KEYS[*]} " == *" $key "* ]] || die "line $n: $key is not a provisioning setting"
        if [[ "$value" =~ ^\"(.*)\"$ ]]; then value="${BASH_REMATCH[1]}"; fi
        [[ "$value" != *[\$\`]* ]] || die "line $n: $key must be a plain value (no \$ or backquote)"
        printf -v "$key" '%s' "$value"
    done < "$1"
}

# ---- D-54: live media never runs on this host ----------------------------------------------------------------------
refuse_live_media() {
    if [[ "$PLAN" == 1 ]]; then return 0; fi
    if dpkg -l 2>/dev/null | grep -qiE '^ii +(jitsi|jicofo|jitsi-videobridge|coturn|janus|mediasoup)'; then
        die "a live media package is installed. Live audio/video never runs on the main VPS (D-54, §19.2.2)."
    fi
}
