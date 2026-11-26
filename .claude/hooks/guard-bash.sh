#!/usr/bin/env bash
# PreToolUse(Bash) guard for AfroLandTech SMS 2.0.
# deny = never allowed; ask = requires explicit human confirmation in Claude Code.
# Fails closed: any internal error exits 2, which blocks the tool call. settings.json also sets onFailure=block.
# Regex guards cannot be complete (indirect paths, interpreters, variables); they are one layer next to
# permissions.deny/ask and the human. Known limits: docs/engineering/claude-code-framework.md §6.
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
# Command segments (split on ; && || | and newlines). Exemptions are decided per segment so they cannot leak.
mapfile -t SEGS < <(sed -E 's/(\&\&|\|\||;|\|)/\n/g' <<<"$CMD")
seg_m() { local s; for s in "${SEGS[@]}"; do grep -Eqi -- "$1" <<<"$s" && return 0; done; return 1; }
# seg_hit <pattern> <exempt-pattern>: some segment matches the pattern and is not exempt.
seg_hit() { local s; for s in "${SEGS[@]}"; do grep -Eqi -- "$1" <<<"$s" && ! grep -Eqi -- "$2" <<<"$s" && return 0; done; return 1; }
# Whitespace/quote/operator-separated tokens of the whole command.
mapfile -t TOKS < <(tr -s '[:space:];&|<>()"'"'"'`=' '\n' <<<"$CMD" | grep -v '^$' || true)

# git with optional global options before the subcommand (git -C <dir> push, git -c k=v push, git --no-pager push).
# Known limit: a quoted option value containing spaces (git -C "/a b" push) is not parsed.
GIT='git([[:space:]]+(-C|-c|--git-dir|--work-tree|--namespace)([[:space:]]+|=)[^[:space:]]+|[[:space:]]+--?[a-z][a-z-]*)*[[:space:]]+'
# Shell forms that write, move or delete files.
WRITES='(^|[^0-9&])>{1,2}[[:space:]]*[^&[:space:]]|(^|[[:space:];&|])(tee|touch|cp|mv|ln|install|rm|rmdir|truncate|dd|patch|unzip|tar)([[:space:]]|$)|sed[[:space:]]+(-[a-zA-Z]*[[:space:]]+)*-[a-zA-Z]*i|perl[[:space:]]+-[a-zA-Z]*i|'"$GIT"'(checkout|restore|add|mv|rm|apply|am|commit)([[:space:]]|$)'
PROJ_RE="$(sed 's/[.[\*^$()+?{|]/\\&/g' <<<"$PROJECT")"
# Start of a command: line start, after ; & | ( or a quote (bash -c "..."), optionally behind common wrappers.
# Wrappers may carry options (sudo -u root, env -i, xargs -I{}, timeout -k 5 10), and the tool may be named by path
# (/usr/bin/ssh). Known false positive: a quoted string that starts with a tool name ("ssh …") counts as a command.
CMDPOS='(^|[;&|("'"'"'`])[[:space:]]*((sudo|nohup|exec|command|xargs|time|timeout|env|nice|ionice|stdbuf|setsid|doas)(([[:space:]]+-[^[:space:]]+)([[:space:]]+[^-[:space:]][^[:space:]]*)?)*([[:space:]]+[0-9.]+[smh]?)?[[:space:]]+|[A-Za-z_][A-Za-z0-9_]*=[^[:space:]]*[[:space:]]+)*([^[:space:];&|]*/)?'

# --- never allowed ---------------------------------------------------------
RM_FLAGS='(-[a-zA-Z]*[rRf][a-zA-Z]*|--recursive|--force|--no-preserve-root)'
RM_TARGET='("|'"'"')?(/|/\*|/[A-Za-z0-9_.-]+/?\*?|/var/lib/[A-Za-z0-9_.-]+/?\*?|~|~/|~/\*|\$HOME|\$\{HOME\}|\$HOME/\*?|\$\{HOME\}/\*?|\$\{?CLAUDE_PROJECT_DIR\}?/?\*?|\$\{?PWD\}?/?\*?|\.|\./|\./\*|\*|\.\.|\.\./?|\.\./\*|\.git/?|'"$PROJ_RE"'/?|'"$PROJ_RE"'/\*|'"$PROJ_RE"'/\.git/?)("|'"'"')?([[:space:]]|$)'
for s in "${SEGS[@]}"; do   # the dangerous target may be any operand of rm, not only the first
  grep -Eq -- '(^|[[:space:]/])rm[[:space:]]' <<<"$s" || continue
  r="$(sed -E 's/^.*(^|[[:space:]/])rm[[:space:]]/ /' <<<"$s")"   # only the text after the (last) rm
  if grep -Eq -- "[[:space:]]$RM_FLAGS([[:space:]]|$)" <<<"$r" && grep -Eq -- "[[:space:]]$RM_TARGET" <<<"$r"; then
    decide deny "Recursive delete of root, a top-level directory, home, the project or .git is blocked."
  fi
done
m 'find[[:space:]]+("|'"'"')?(/|~|\$HOME|\$\{HOME\})("|'"'"')?[[:space:]][^|;&]*(-delete|-exec[[:space:]]+([^[:space:]]*/)?rm[[:space:]])' \
  && decide deny "find -delete / -exec rm on root or home is blocked."
m 'docker[[:space:]]+(system|volume)[[:space:]]+prune|docker[[:space:]]+volume[[:space:]]+rm|compose[^|;&]*[[:space:]]down[^|;&]*[[:space:]](-v|--volumes)([[:space:]]|$|=)' \
  && decide deny "Deleting Docker volumes destroys local databases; do it manually if truly intended."
seg_hit 'drop[[:space:]]+(database|schema)|mysqladmin[^|;&]*[[:space:]]drop' "^[[:space:]]*${GIT}(log|show|grep)" \
  && decide deny "DROP DATABASE is blocked. Tenant deletion must go through the D-21 two-person workflow."
m "${GIT}push[^|;&]*([[:space:]]--force|[[:space:]]-f([[:space:]]|$)|--force-with-lease|--mirror|--delete|[[:space:]]-d([[:space:]]|$)|[[:space:]]\+[^[:space:]]+|[[:space:]]:[^[:space:]]+)" \
  && decide deny "Force-push, mirror-push and remote branch deletion are blocked."
m "${GIT}(filter-branch|filter-repo)|${GIT}reflog[[:space:]]+expire|${GIT}update-ref[[:space:]]+-d" && decide deny "History rewriting is blocked."
# Deployment authorization records are written by AfroLandTech only (CLAUDE.md non-negotiable 8).
m 'docs/decisions/deployments|decisions/deployments|deployments/[^[:space:]]*AUTHORIZED' \
  && { m "$WRITES" || m '(^|[^[:alnum:]_-])(python|python3|php|node|perl|ruby|awk)([[:space:]]|$)'; } \
  && decide deny "Deployment authorization records are written by AfroLandTech, never by the agent."
# An indirect write (cd + relative path, an interpreter) is not caught above, so never stage or commit while
# that folder has uncommitted changes.
if m "${GIT}(add|commit|stash)([[:space:]]|$)" \
   && [[ -n "$(git -C "$PROJECT" status --porcelain --untracked-files=all -- docs/decisions/deployments 2>/dev/null || true)" ]]; then
  decide deny "docs/decisions/deployments has uncommitted changes. Only AfroLandTech commits authorization records."
fi
# The authoritative architecture document is read-only.
m 'docs/architecture' && m "$WRITES" && decide deny "The v1.4 architecture document folder is authoritative and read-only (writes into it, or a command that names it next to a write, are blocked; see the guide for known false positives)."
# .env files (any variant except .env.example) and local secret files
ENV_FILES="$(printf '%s\n' "${TOKS[@]}" | grep -E '(^|/)\.env(\.[A-Za-z0-9_-]+)*$' | grep -vE '(^|/)\.env\.example$' || true)"
if [[ -n "$ENV_FILES" ]] \
   && m '(^|[^[:alnum:]_-])(cat|less|more|head|tail|bat|grep|egrep|fgrep|rg|sed|awk|cp|mv|scp|base64|xxd|od|hexdump|strings|tac|nl|cut|sort|uniq|diff|cmp|source|vi|vim|nano|tee|dd|php|python|python3|node|perl|ruby|jq|wc|xargs|paste|join|comm|column|fold|iconv|look|pr|split|csplit|zip|tar|gzip)([[:space:]]|$)|<[[:space:]]*[^[:space:]]*\.env|(^|[;&|[:space:]])\.[[:space:]]+[^[:space:]]*\.env'; then
  decide deny "Reading .env files is blocked; use .env.example."
fi
for s in "${SEGS[@]}"; do
  if grep -Eq -- 'docker/secrets([/[:space:]"'"'"']|$)|/run/secrets' <<<"$s" && ! grep -Eq -- '^[[:space:]]*(ls|test|\[)[[:space:]]' <<<"$s"; then
    decide deny "Secret files are never read or written by the agent."
  fi
done
m "${CMDPOS}(printenv|env|export)[[:space:]]*(\$|[;&|])|${CMDPOS}(set|export[[:space:]]+-p|declare[[:space:]]+-x|compgen[[:space:]]+-e)[[:space:]]*(\$|[;&|])|/proc/[^[:space:]]*/environ" \
  && decide deny "Dumping the environment can expose secrets."
m '(curl|wget)[^|;&]*\|[[:space:]]*(sudo[[:space:]]+)?((ba|z|da|k)?sh|python3?|php|node|perl|ruby)([[:space:]]|$)' && decide deny "Piping remote scripts into an interpreter is blocked."
# D-54. Narrowed per Q-092 (approved by AfroLandTech 2026-11-26): deny when one command segment both refers to
# Jitsi and starts or pulls a container. Backed by the guard-files content rule (no Jitsi image in any file) and
# tests/Unit/Infrastructure/NoLiveMediaContainersTest.php.
m '(docker|podman|nerdctl)([[:space:]]+[^|;&[:space:]]+)*[[:space:]]+(run|create|pull|start)[[:space:]][^|;&]*jitsi|compose[^|;&]*jitsi[^|;&]*[[:space:]](up|run|create|start|pull)([[:space:]]|$)|compose[^|;&]*[[:space:]](up|run|create|start|pull)[[:space:]][^|;&]*jitsi' \
  && decide deny "Live media (Jitsi) must never run in this repository's containers or on the main VPS (D-54)."

# --- production deployment / remote access --------------------------------
# Remote tools only in command position (so a commit message that mentions them is not a remote command).
if m "${CMDPOS}(ssh|scp|sftp|mosh|kubectl|helm)([[:space:]]|\$)|${CMDPOS}rsync[^|;&]*[[:space:]][^[:space:]]*[^[:space:]:]:[^[:space:]]*|deploy(-|_)?prod|envoy[[:space:]]+run|--env([[:space:]]+|=)(\"|')?prod|APP_ENV=(\"|')?prod|ansible(-playbook)?[^|;&]*prod|DOCKER_HOST=[^[:space:]]*(ssh|tcp)://|docker[[:space:]]+(-H|--host)[[:space:]=]|docker[[:space:]]+context[[:space:]]+(use|create)|gh[[:space:]]+workflow[[:space:]]+run"; then
  # Only records that are tracked AND committed unchanged in git count; a file the agent just created does not.
  RECORDS="$(git -C "$PROJECT" ls-files -- 'docs/decisions/deployments/*AUTHORIZED*.md' 2>/dev/null || true)"
  if [[ -n "$RECORDS" ]] && [[ -z "$(git -C "$PROJECT" status --porcelain --untracked-files=all -- docs/decisions/deployments 2>/dev/null || echo dirty)" ]]; then
    decide ask "Remote/production command detected. Committed authorization record(s): $(tr '\n' ' ' <<<"$RECORDS")- check that AfroLandTech wrote the record and that it covers this exact action."
  fi
  decide deny "Production deployment/remote access requires a committed AfroLandTech authorization record in docs/decisions/deployments/ (file name containing AUTHORIZED). None found, or the folder has uncommitted changes."
fi

# --- destructive but sometimes legitimate (ask) ---------------------------
# Exempt only a segment that itself runs in the test stack and not the dev stack. There is no .env.testing, so
# --env=testing in the dev container would still hit the development databases.
seg_hit 'migrate:(fresh|reset|refresh|rollback)|db:wipe|tenants?:[a-z:-]*(delete|purge|wipe|fresh|rollback)' \
  '^[[:space:]]*(env[[:space:]]+[^[:space:]]+[[:space:]]+)*docker[[:space:]]+compose[[:space:]]+-f[[:space:]]+compose\.yaml[[:space:]]+-f[[:space:]]+compose\.test\.yaml[[:space:]]+(run|exec)[[:space:]][^#]*$' \
  && decide ask "Destructive database command outside the test stack. Confirm the target is a disposable local database."
m 'find[[:space:]]+("|'"'"')?\.("|'"'"')?[[:space:]][^|;&]*-delete' && decide ask "find -delete in the project. Confirm the pattern only matches disposable files."
m 'artisan[^|;&]*[[:space:]](tinker|config:show|env:decrypt|db[[:space:]]|db$)' \
  && decide ask "This can run arbitrary code or print configuration secrets. Confirm."
m "${GIT}reset[[:space:]]+(--hard|--merge|--keep)|${GIT}clean[[:space:]]+-[a-z]*f|${GIT}branch[[:space:]]+(-D|--delete[[:space:]]+--force)|${GIT}(checkout|restore)[^|;&]*[[:space:]](--[[:space:]]+)?\.([[:space:]]|$)|${GIT}stash[[:space:]]+(drop|clear)" \
  && decide ask "This discards work. Confirm."
m "${GIT}push" && decide ask "Confirm push target and branch (never main directly)."
# Shell edits get the same confirmation as editor edits (guard-files.sh), so switching tools cannot bypass it.
m 'tests/Acceptance' && m "$WRITES" && decide ask "Acceptance tests are mandatory gates. Confirm this change does not weaken or skip a test."
m '\.claude/(hooks|settings|rules|agents|skills|commands)|CLAUDE\.md|\.mcp\.json|config/boost\.php|tests/hooks' && m "$WRITES" \
  && decide ask "This changes the safety controls or the governance framework (hooks, settings, MCP, rules, agents, skills, commands, CLAUDE.md, hook tests). Confirm with the human."
exit 0
