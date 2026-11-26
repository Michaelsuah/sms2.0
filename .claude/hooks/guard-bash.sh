#!/usr/bin/env bash
# PreToolUse(Bash) guard for AfroLandTech SMS 2.0.
# deny = never allowed; ask = requires explicit human confirmation in Claude Code.
# Fails closed: any internal error exits 2, which blocks the tool call. settings.json also sets onFailure=block.
# Tests: tests/hooks/run.sh (run by `make test`).
set -uo pipefail
fail_closed() { echo "guard-bash: $1 - command blocked (fail-closed)." >&2; exit 2; }
trap 'fail_closed "internal error on line $LINENO"' ERR
command -v jq >/dev/null 2>&1 || fail_closed "jq is not installed (sudo apt-get install -y jq)"

INPUT="$(cat)"
CMD="$(jq -r '.tool_input.command // ""' <<<"$INPUT")" || fail_closed "unreadable hook input"
PROJECT="${CLAUDE_PROJECT_DIR:-$(jq -r '.cwd // "."' <<<"$INPUT")}"

decide() { # $1=deny|ask  $2=reason
  jq -n --arg d "$1" --arg r "$2" '{hookSpecificOutput:{hookEventName:"PreToolUse",permissionDecision:$d,permissionDecisionReason:$r}}'
  exit 0
}
# Here-string, not a pipe: with pipefail, `printf | grep -q` can report SIGPIPE (141) on long input and miss a match.
m() { grep -Eqi -- "$1" <<<"$CMD"; }

# --- never allowed ---------------------------------------------------------
if m 'rm[[:space:]]+(-[a-zA-Z-]*[[:space:]]+)*-[a-zA-Z]*[rRf][a-zA-Z]*[[:space:]]+(-[a-zA-Z-]*[[:space:]]+)*("|'"'"')?(/|/\*|~|~/|~/\*|\$HOME|\$HOME/|\$HOME/\*|\.|\./|\./\*|\*|\.\.|\.\./?)("|'"'"')?([[:space:]]|;|&|\||$)|--no-preserve-root'; then
  decide deny "Recursive delete of root, home or project directory is blocked."
fi
m 'docker[[:space:]]+(system|volume)[[:space:]]+prune|docker[[:space:]]+volume[[:space:]]+rm|compose[^|;&]*[[:space:]]down[^|;&]*[[:space:]](-v|--volumes)([[:space:]]|$|=)' \
  && decide deny "Deleting Docker volumes destroys local databases; do it manually if truly intended."
m 'drop[[:space:]]+(database|schema)|mysqladmin[^|;&]*[[:space:]]drop' \
  && decide deny "DROP DATABASE is blocked. Tenant deletion must go through the D-21 two-person workflow."
m 'git[[:space:]]+push[^|;&]*([[:space:]]--force|[[:space:]]-f([[:space:]]|$)|--force-with-lease|[[:space:]]\+[^[:space:]]+)' \
  && decide deny "Force-push is blocked."
m 'git[[:space:]]+(filter-branch|filter-repo)' && decide deny "History rewriting is blocked."
# .env files (but not .env.example / .env.testing.example) and local secret files
if m '(^|[^[:alnum:]_.-])\.env(\.(production|staging|prod|local|backup|bak))?([^[:alnum:]_.-]|$)' \
   && m '(^|[^[:alnum:]_-])(cat|less|more|head|tail|bat|grep|egrep|fgrep|rg|sed|awk|cp|mv|scp|base64|xxd|od|hexdump|strings|tac|nl|cut|sort|uniq|diff|source|vi|vim|nano|tee|dd)([[:space:]]|$)|<[[:space:]]*[^[:space:]]*\.env|(^|[;&|[:space:]])\.[[:space:]]+[^[:space:]]*\.env'; then
  decide deny "Reading .env files is blocked; use .env.example."
fi
m 'docker/secrets/[^[:space:]]*\.txt' && ! m '^[[:space:]]*(ls|test|\[)[[:space:]]' \
  && decide deny "Local secret files are never read or written by the agent."
m '(^|[;&|[:space:]])(printenv|env)[[:space:]]*($|[;&|])|(^|[;&|[:space:]])(set|export[[:space:]]+-p|declare[[:space:]]+-x)[[:space:]]*($|[;&|])' \
  && decide deny "Dumping the environment can expose secrets."
m '(curl|wget)[^|;&]*\|[[:space:]]*(sudo[[:space:]]+)?(ba|z|da)?sh' && decide deny "Piping remote scripts into a shell is blocked."
# D-54. Narrowing this (Q-092) needs AfroLandTech approval.
m 'jitsi' && m 'compose|docker[[:space:]]+run' \
  && decide deny "Live media (Jitsi) must never run in this repository's containers or on the main VPS (D-54)."

# --- production deployment / remote access --------------------------------
if m '(^|[;&|[:space:]/])(ssh|scp|rsync|sftp)[[:space:]]|deploy(-|_)?prod|envoy[[:space:]]+run|php[[:space:]]+artisan[^|;&]*--env=production|ansible-playbook[^|;&]*prod'; then
  AUTH_DIR="$PROJECT/docs/decisions/deployments"
  if compgen -G "$AUTH_DIR/*AUTHORIZED*.md" >/dev/null; then
    decide ask "Remote/production command detected. An authorization record exists in docs/decisions/deployments/ - confirm it covers this exact action."
  fi
  decide deny "Production deployment/remote access requires an AfroLandTech authorization record in docs/decisions/deployments/ (file name containing AUTHORIZED). None found."
fi

# --- destructive but sometimes legitimate (ask) ---------------------------
m 'migrate:(fresh|reset|refresh)|db:wipe|tenants?:(delete|purge)' && ! m '--env=testing|compose\.test\.yaml' \
  && decide ask "Destructive database command outside the test stack. Confirm the target is a disposable local database."
m 'git[[:space:]]+reset[[:space:]]+--hard|git[[:space:]]+clean[[:space:]]+-[a-z]*f|git[[:space:]]+branch[[:space:]]+-D' \
  && decide ask "This discards work. Confirm."
m 'git[[:space:]]+push' && decide ask "Confirm push target and branch (never main directly)."
exit 0
