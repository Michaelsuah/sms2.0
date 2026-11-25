#!/usr/bin/env bash
# PreToolUse(Bash) guard for AfroLandTech SMS 2.0.
# deny  = never allowed;  ask = requires explicit human confirmation in Claude Code.
set -euo pipefail
INPUT="$(cat)"
CMD="$(printf '%s' "$INPUT" | jq -r '.tool_input.command // ""')"
PROJECT="${CLAUDE_PROJECT_DIR:-$(printf '%s' "$INPUT" | jq -r '.cwd // "."')}"

decide() { # $1=deny|ask  $2=reason
  jq -n --arg d "$1" --arg r "$2" '{hookSpecificOutput:{hookEventName:"PreToolUse",permissionDecision:$d,permissionDecisionReason:$r}}'
  exit 0
}
m() { printf '%s' "$CMD" | grep -Eqi -- "$1"; }

# --- never allowed ---------------------------------------------------------
m 'rm[[:space:]]+(-[a-zA-Z]*[rf][a-zA-Z]*[[:space:]]+)+(/|~|\$HOME|\.|\*)([[:space:]]|$)' && decide deny "Recursive delete of root, home or project directory is blocked."
m 'docker[[:space:]]+(system|volume)[[:space:]]+prune|docker[[:space:]]+volume[[:space:]]+rm|compose[^|;&]*down[^|;&]*(-v|--volumes)' && decide deny "Deleting Docker volumes destroys local databases; do it manually if truly intended."
m 'drop[[:space:]]+(database|schema)' && decide deny "DROP DATABASE is blocked. Tenant deletion must go through the D-21 two-person workflow."
m 'git[[:space:]]+push[^|;&]*(--force|-f([[:space:]]|$)|--force-with-lease)' && decide deny "Force-push is blocked."
m 'git[[:space:]]+(filter-branch|filter-repo)' && decide deny "History rewriting is blocked."
m '(cat|less|more|head|tail|bat|grep|sed|awk)[^|;&]*[[:space:]]\.env([[:space:]]|$|\.(production|staging|prod))' && decide deny "Reading .env files is blocked; use .env.example."
m '(^|[;&|[:space:]])(printenv|env)[[:space:]]*$' && decide deny "Dumping the environment can expose secrets."
m '(curl|wget)[^|;&]*\|[[:space:]]*(ba)?sh' && decide deny "Piping remote scripts into a shell is blocked."
m 'jitsi' && m 'compose|docker[[:space:]]+run' && decide deny "Live media (Jitsi) must never run in this repository's containers or on the main VPS (D-54)."

# --- production deployment / remote access --------------------------------
if m '(^|[[:space:]/])(ssh|scp|rsync)[[:space:]]|deploy(-|_)?prod|envoy[[:space:]]+run|php[[:space:]]+artisan[^|;&]*--env=production|ansible-playbook[^|;&]*prod'; then
  AUTH_DIR="$PROJECT/docs/decisions/deployments"
  if ls "$AUTH_DIR"/*AUTHORIZED*.md >/dev/null 2>&1; then
    decide ask "Remote/production command detected. An authorization record exists in docs/decisions/deployments/ - confirm it covers this exact action."
  fi
  decide deny "Production deployment/remote access requires an AfroLandTech authorization record in docs/decisions/deployments/ (file name containing AUTHORIZED). None found."
fi

# --- destructive but sometimes legitimate (ask) ---------------------------
m 'migrate:(fresh|reset|refresh)|db:wipe|tenants?:(delete|purge)' && ! m '--env=testing|compose\.test\.yaml' && decide ask "Destructive database command outside the test stack. Confirm the target is a disposable local database."
m 'git[[:space:]]+reset[[:space:]]+--hard|git[[:space:]]+clean[[:space:]]+-[a-z]*f' && decide ask "This discards uncommitted work. Confirm."
m 'git[[:space:]]+push' && decide ask "Confirm push target and branch (never main directly)."
exit 0
