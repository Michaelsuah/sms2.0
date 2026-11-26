#!/usr/bin/env bash
# PreToolUse(Bash) guard for AfroLandTech SMS 2.0.
# deny = never allowed; ask = requires explicit human confirmation in Claude Code.
# Fails closed: any internal error exits 2, which blocks the tool call. settings.json also sets onFailure=block.
# Regex guards cannot be complete; they are one layer next to permissions.deny/ask and the human.
# Tests: tests/hooks/run.sh (run by `make test`). Add a fixture with every change.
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
# Here-strings, not pipes: with pipefail, `printf | grep -q` can report SIGPIPE (141) on long input and miss a match.
m() { grep -Eqi -- "$1" <<<"$CMD"; }
# Command segments (split on ; && || | and newlines), for rules whose exemptions must not leak across segments.
mapfile -t SEGS < <(sed -E 's/(\&\&|\|\||;|\|)/\n/g' <<<"$CMD")
seg_m() { local s; for s in "${SEGS[@]}"; do grep -Eqi -- "$1" <<<"$s" && return 0; done; return 1; }

# git with optional global options before the subcommand (git -C <dir> push, git -c k=v push, git --no-pager push).
GIT='git([[:space:]]+(-C|-c|--git-dir|--work-tree|--namespace)([[:space:]]+|=)[^[:space:]]+|[[:space:]]+--?[a-z][a-z-]*)*[[:space:]]+'
# Shell forms that write, move or delete files.
WRITES='(^|[^0-9&])>{1,2}[[:space:]]*[^&[:space:]]|(^|[[:space:];&|])(tee|touch|cp|mv|ln|install|rm|rmdir|truncate|dd|patch|unzip|tar)([[:space:]]|$)|sed[[:space:]]+(-[a-zA-Z]*[[:space:]]+)*-[a-zA-Z]*i|perl[[:space:]]+-[a-zA-Z]*i|'"$GIT"'(checkout|restore|add|mv|rm|apply|am|commit)([[:space:]]|$)'
PROJ_RE="$(sed 's/[.[\*^$()+?{|]/\\&/g' <<<"$PROJECT")"

# --- never allowed ---------------------------------------------------------
RM_FLAGS='(-[a-zA-Z]*[rRf][a-zA-Z]*|--recursive|--force|--no-preserve-root)'
RM_TARGET='("|'"'"')?(/|/\*|~|~/|~/\*|\$HOME|\$\{HOME\}|\$HOME/\*?|\$\{HOME\}/\*?|\.|\./|\./\*|\*|\.\.|\.\./?|\.git/?|'"$PROJ_RE"'/?|'"$PROJ_RE"'/\*|'"$PROJ_RE"'/\.git/?)("|'"'"')?([[:space:]]|;|&|\||$)'
if m "rm([[:space:]]+-[^[:space:]]*)*[[:space:]]+$RM_FLAGS([[:space:]]+-[^[:space:]]*)*[[:space:]]+(-[^[:space:]]*[[:space:]]+)*$RM_TARGET|--no-preserve-root" \
   || m 'find[[:space:]]+("|'"'"')?(/|~|\$HOME|\$\{HOME\}|\.)("|'"'"')?[[:space:]][^|;&]*-delete'; then
  decide deny "Recursive delete of root, home, the project or .git is blocked."
fi
m 'docker[[:space:]]+(system|volume)[[:space:]]+prune|docker[[:space:]]+volume[[:space:]]+rm|compose[^|;&]*[[:space:]]down[^|;&]*[[:space:]](-v|--volumes)([[:space:]]|$|=)' \
  && decide deny "Deleting Docker volumes destroys local databases; do it manually if truly intended."
m 'drop[[:space:]]+(database|schema)|mysqladmin[^|;&]*[[:space:]]drop' && ! m "^[[:space:]]*${GIT}(log|show|grep)" \
  && decide deny "DROP DATABASE is blocked. Tenant deletion must go through the D-21 two-person workflow."
m "${GIT}push[^|;&]*([[:space:]]--force|[[:space:]]-f([[:space:]]|$)|--force-with-lease|--mirror|--delete|[[:space:]]-d([[:space:]]|$)|[[:space:]]\+[^[:space:]]+|[[:space:]]:[^[:space:]]+)" \
  && decide deny "Force-push, mirror-push and remote branch deletion are blocked."
m "${GIT}(filter-branch|filter-repo)|${GIT}reflog[[:space:]]+expire|${GIT}update-ref[[:space:]]+-d" && decide deny "History rewriting is blocked."
# Deployment authorization records are written by AfroLandTech only (CLAUDE.md non-negotiable 8).
m 'docs/decisions/deployments' && m "$WRITES" \
  && decide deny "Deployment authorization records are written by AfroLandTech, never by the agent."
# The authoritative architecture document is read-only.
m 'docs/architecture' && m "$WRITES" && decide deny "The v1.4 architecture document folder is authoritative and read-only."
# .env files (but not .env.example) and local secret files
if m '(^|[^[:alnum:]_.-])\.env(\.(production|staging|prod|local|testing|backup|bak))?([^[:alnum:]_.-]|$)' \
   && m '(^|[^[:alnum:]_-])(cat|less|more|head|tail|bat|grep|egrep|fgrep|rg|sed|awk|cp|mv|scp|base64|xxd|od|hexdump|strings|tac|nl|cut|sort|uniq|diff|source|vi|vim|nano|tee|dd|php|python|python3|node|perl|ruby|jq|wc)([[:space:]]|$)|<[[:space:]]*[^[:space:]]*\.env|(^|[;&|[:space:]])\.[[:space:]]+[^[:space:]]*\.env'; then
  decide deny "Reading .env files is blocked; use .env.example."
fi
for s in "${SEGS[@]}"; do
  if grep -Eq -- 'docker/secrets/|/run/secrets' <<<"$s" && ! grep -Eq -- '^[[:space:]]*(ls|test|\[)[[:space:]]' <<<"$s"; then
    decide deny "Secret files are never read or written by the agent."
  fi
done
m '(^|[;&|[:space:]])(printenv|env|export)[[:space:]]*($|[;&|])|(^|[;&|[:space:]])(set|export[[:space:]]+-p|declare[[:space:]]+-x|compgen[[:space:]]+-e)[[:space:]]*($|[;&|])|/proc/[^[:space:]]*/environ' \
  && decide deny "Dumping the environment can expose secrets."
m '(curl|wget)[^|;&]*\|[[:space:]]*(sudo[[:space:]]+)?(ba|z|da)?sh' && decide deny "Piping remote scripts into a shell is blocked."
# D-54. Narrowed per Q-092 (approved by AfroLandTech 2026-11-26): deny when one command segment both refers to
# Jitsi and starts or pulls a container. Backed by the guard-files content rule (no Jitsi image in any file) and
# tests/Unit/Infrastructure/NoLiveMediaContainersTest.php.
m '(docker|podman|nerdctl)([[:space:]]+[^|;&[:space:]]+)*[[:space:]]+(run|create|pull|start)[[:space:]][^|;&]*jitsi|compose[^|;&]*jitsi[^|;&]*[[:space:]](up|run|create|start|pull)([[:space:]]|$)|compose[^|;&]*[[:space:]](up|run|create|start|pull)[[:space:]][^|;&]*jitsi' \
  && decide deny "Live media (Jitsi) must never run in this repository's containers or on the main VPS (D-54)."

# --- production deployment / remote access --------------------------------
if m '(^|[;&|[:space:]/])(ssh|scp|sftp|mosh|kubectl|helm)[[:space:]]|rsync[^|;&]*[[:space:]][^[:space:]]*[^[:space:]:]:[^[:space:]]*|deploy(-|_)?prod|envoy[[:space:]]+run|--env([[:space:]]+|=)("|'"'"')?prod|APP_ENV=("|'"'"')?prod|ansible(-playbook)?[^|;&]*prod|DOCKER_HOST=[^[:space:]]*(ssh|tcp)://|docker[[:space:]]+(-H|--host)[[:space:]=]|docker[[:space:]]+context[[:space:]]+(use|create)|gh[[:space:]]+workflow[[:space:]]+run'; then
  # Only records that are tracked AND committed unchanged in git count; a file the agent just created does not.
  RECORDS="$(git -C "$PROJECT" ls-files -- 'docs/decisions/deployments/*AUTHORIZED*.md' 2>/dev/null || true)"
  if [[ -n "$RECORDS" ]] && git -C "$PROJECT" diff --quiet HEAD -- docs/decisions/deployments 2>/dev/null \
     && [[ -z "$(git -C "$PROJECT" ls-files --others -- docs/decisions/deployments 2>/dev/null)" ]]; then
    decide ask "Remote/production command detected. Committed authorization record(s): $(tr '\n' ' ' <<<"$RECORDS")- confirm one of them covers this exact action."
  fi
  decide deny "Production deployment/remote access requires a committed AfroLandTech authorization record in docs/decisions/deployments/ (file name containing AUTHORIZED). None found, or the folder has uncommitted changes."
fi

# --- destructive but sometimes legitimate (ask) ---------------------------
# Exempt only a segment that itself runs in the test stack (compose.test.yaml); there is no .env.testing, so
# --env=testing in the dev container would still hit the development databases.
for s in "${SEGS[@]}"; do
  if grep -Eqi -- 'migrate:(fresh|reset|refresh|rollback)|db:wipe|tenants?:[a-z:-]*(delete|purge|wipe|fresh|rollback)' <<<"$s" \
     && ! grep -Eqi -- '^[[:space:]]*(env[[:space:]]+[^[:space:]]+[[:space:]]+)*docker[[:space:]]+compose[[:space:]][^#]*-f[[:space:]]+compose\.test\.yaml[^#]*[[:space:]](run|exec)[[:space:]]' <<<"$s"; then
    decide ask "Destructive database command outside the test stack. Confirm the target is a disposable local database."
  fi
done
m 'artisan[^|;&]*[[:space:]](tinker|config:show|env:decrypt|db[[:space:]]|db$)' \
  && decide ask "This can run arbitrary code or print configuration secrets. Confirm."
m "${GIT}reset[[:space:]]+(--hard|--merge|--keep)|${GIT}clean[[:space:]]+-[a-z]*f|${GIT}branch[[:space:]]+(-D|--delete[[:space:]]+--force)|${GIT}(checkout|restore)[^|;&]*[[:space:]](--[[:space:]]+)?\.([[:space:]]|$)|${GIT}stash[[:space:]]+(drop|clear)" \
  && decide ask "This discards work. Confirm."
m "${GIT}push" && decide ask "Confirm push target and branch (never main directly)."
# Acceptance tests: shell edits get the same confirmation as editor edits.
m 'tests/Acceptance' && m "$WRITES" && decide ask "Acceptance tests are mandatory gates. Confirm this change does not weaken or skip a test."
exit 0
