#!/usr/bin/env bash
# PreToolUse(Edit|Write|MultiEdit|NotebookEdit) guard for AfroLandTech SMS 2.0.
# Fails closed: any internal error exits 2, which blocks the tool call. settings.json also sets onFailure=block.
# Tests: tests/hooks/run.sh (run by `make test`). Add a fixture with every change.
set -uo pipefail
fail_closed() { echo "guard-files: $1 - edit blocked (fail-closed)." >&2; exit 2; }
trap 'fail_closed "internal error on line $LINENO"' ERR
command -v jq >/dev/null 2>&1 || fail_closed "jq is not installed (sudo apt-get install -y jq)"

INPUT="$(cat)"
FILE="$(jq -r '.tool_input.file_path // .tool_input.notebook_path // ""' <<<"$INPUT")" || fail_closed "unreadable hook input"
CONTENT="$(jq -r '[.tool_input.content, .tool_input.new_string, .tool_input.new_source, (.tool_input.edits // [] | map(.new_string) | join("\n"))] | map(select(. != null)) | join("\n")' <<<"$INPUT")" \
  || fail_closed "unreadable hook input"
decide() { jq -n --arg d "$1" --arg r "$2" '{hookSpecificOutput:{hookEventName:"PreToolUse",permissionDecision:$d,permissionDecisionReason:$r}}'; exit 0; }
c() { grep -Eq -- "$1" <<<"$CONTENT"; }
# Normalise ./ and ../ so a path like docs/./architecture/x cannot slip past the patterns.
[[ -n "$FILE" ]] && FILE="$(realpath -m -- "$FILE")"
BASE="${FILE##*/}"

if [[ "$BASE" == .env || ( "$BASE" == .env.* && "$BASE" != .env.example ) ]]; then
  decide deny "Do not write real .env files; edit .env.example instead."
fi
case "$FILE" in
  *docs/architecture/*) decide deny "The v1.4 architecture document folder is authoritative and read-only." ;;
  */docker/secrets/*) decide deny "Secrets files are created manually by AfroLandTech, never by the agent." ;;
  *docs/decisions/deployments/*) decide deny "Deployment authorization records are written by AfroLandTech, never by the agent." ;;
esac

# Secret patterns in written content are checked before any 'ask', so they are always denied.
if c '-----BEGIN ([A-Z0-9]+ )*PRIVATE KEY-----|AKIA[0-9A-Z]{16}|ghp_[A-Za-z0-9]{36}|github_pat_[A-Za-z0-9_]{40,}|xox[baprs]-[A-Za-z0-9-]{10,}|sk_live_[A-Za-z0-9]{16,}|sk-ant-[A-Za-z0-9_-]{20,}|APP_KEY=base64:[A-Za-z0-9+/]{40,}'; then
  decide deny "Content looks like a real secret/private key. Use environment variables or secret files."
fi
# D-54: no Jitsi images in any container definition of this repository.
if c '(image:[[:space:]]*["'"'"']?|FROM[[:space:]]+(--[^[:space:]]+[[:space:]]+)*)[^[:space:]"'"'"']*jitsi/'; then
  decide deny "Live media (Jitsi) must never run in this repository's containers or on the main VPS (D-54)."
fi

case "$FILE" in
  *.claude/hooks/*|*.claude/settings.json|*.claude/settings.local.json|*/.mcp.json|*/config/boost.php)
    decide ask "Changing hooks, settings or MCP servers alters safety controls. Confirm with the human." ;;
  */CLAUDE.md|*.claude/rules/*|*.claude/agents/*|*.claude/skills/*|*.claude/commands/*|*/tests/hooks/*)
    decide ask "This changes the governance framework (CLAUDE.md, rules, agents, skills, commands or hook tests). Agents and skills are generated from planning/agent-design. Confirm with the human." ;;
  */tests/Acceptance/*) decide ask "Acceptance tests are mandatory gates. Confirm this change does not weaken or skip a test." ;;
esac
# Skipping or isolating tests anywhere under tests/
if [[ "$FILE" == *tests/* ]] && c '->[[:space:]]*skip(If|Unless|OnCi|Locally|OnWindows|OnMac|OnLinux|OnPhp)?\(|markTestSkipped|markTestIncomplete|->todo\(|->only\(|(test|it|describe)(\.describe)?\.(skip|fixme|only)\(|\bx(it|describe|test)\('; then
  decide ask "Content skips or isolates tests. Mandatory tests must not be bypassed - confirm intent."
fi
exit 0
