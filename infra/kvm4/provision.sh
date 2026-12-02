#!/usr/bin/env bash
# AfroLandTech SMS 2.0 — Hostinger KVM 4 provisioning (Prompt 11 task 7; ADR 0016; INF-01, INF-02, D-05, D-54).
#
#   sudo infra/kvm4/provision.sh --env=/etc/sms20/provision.env --authorization=<record in the deployments folder>
#   infra/kvm4/provision.sh --plan --env=infra/kvm4/provision.env.example     # renders into a scratch dir, changes nothing
#
# A real run REFUSES without a committed AfroLandTech authorization record (docs/decisions, deployments folder) that
# names infra/kvm4/provision.sh and the target host (CLAUDE.md rule 8, EV-20, EV-21); the Claude Code hook also blocks
# remote access. Idempotent: running it again changes only what differs. Live audio/video never runs on this host
# (D-54): the script stops if it finds a live media package. It deploys no application code and runs no migration:
# that is the deployment runbook (Prompt 43).
set -Eeuo pipefail
# shellcheck source=lib/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/common.sh"
for s in "$KVM4_ROOT"/steps/*.sh; do
    # shellcheck disable=SC1090
    source "$s"
done

ENV_FILE=""; AUTH=""; ONLY=""
for arg in "$@"; do
    case "$arg" in
        --plan) PLAN=1 ;;
        --env=*) ENV_FILE="${arg#*=}" ;;
        --authorization=*) AUTH="${arg#*=}" ;;
        --only=*) ONLY="${arg#*=}" ;;
        *) die "unknown argument $arg" ;;
    esac
done
[[ -r "$ENV_FILE" ]] || die "provisioning environment file not readable (--env=)"
load_env "$ENV_FILE"
: "${APP_USER:=sms20}" "${APP_DIR:=/srv/sms20/app}" "${STORAGE_ROOT:=/srv/sms20}" "${PHP_VERSION:=8.4}" "${BACKUP_NIGHTLY_AT:=01:30}"
: "${QUEUE_WORKERS_NOTIFICATIONS:=1}" "${QUEUE_WORKERS_SYNC:=1}" "${QUEUE_WORKERS_BILLING:=1}"
: "${QUEUE_WORKERS_AGGREGATION:=1}" "${QUEUE_WORKERS_REPORTS:=1}" "${QUEUE_WORKERS_DEFAULT:=1}"

require_vars TARGET_HOSTNAME ADMIN_USER ADMIN_SSH_PUBKEY_FILE APP_DOMAIN CERTBOT_EMAIL MYSQL_INNODB_BUFFER_POOL_SIZE \
    MYSQL_MAX_CONNECTIONS REDIS_MAXMEMORY RESTIC_REPOSITORY ALERT_EMAIL_TO ALERT_SMTP_SMARTHOST ALERT_SMTP_FROM
# Measured sizes are never guessed (§19.2.2, §19.2.4): the example's MEASURE-ME markers stop a real run.
if [[ "$PLAN" != 1 ]] && grep -q 'MEASURE-ME' <<<"$MYSQL_INNODB_BUFFER_POOL_SIZE $MYSQL_MAX_CONNECTIONS $REDIS_MAXMEMORY"; then
    die "MYSQL_INNODB_BUFFER_POOL_SIZE, MYSQL_MAX_CONNECTIONS and REDIS_MAXMEMORY must be measured values"
fi
if [[ "$PLAN" == 1 ]]; then
    RENDER_ROOT="${RENDER_ROOT:-$(mktemp -d)}"
    # S11-8: plan mode must never write the real system (RENDER_ROOT=/ or an existing tree).
    mkdir -p "$RENDER_ROOT"
    [[ "$(realpath "$RENDER_ROOT")" != / && -z "$(ls -A "$RENDER_ROOT")" ]] || die "RENDER_ROOT must be a new or empty directory, never /"
    log "PLAN mode: rendering into $RENDER_ROOT; nothing on this machine is changed"
elif [[ -n "$RENDER_ROOT" ]]; then
    die "RENDER_ROOT is only for --plan"
fi
require_root
require_authorization "infra/kvm4/provision.sh" "$AUTH"
refuse_live_media

for step in hardening packages storage services backup monitoring; do
    [[ -z "$ONLY" || ",$ONLY," == *",$step,"* ]] || continue
    log "== step $step"
    "step_$step"
done
log "done. Next: the verification checklist in docs/runbooks/kvm4-provisioning.md."
