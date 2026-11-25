#!/usr/bin/env bash
# PreToolUse(Edit|Write|MultiEdit|NotebookEdit) guard.
set -euo pipefail
INPUT="$(cat)"
FILE="$(printf '%s' "$INPUT" | jq -r '.tool_input.file_path // .tool_input.notebook_path // ""')"
CONTENT="$(printf '%s' "$INPUT" | jq -r '[.tool_input.content, .tool_input.new_string, (.tool_input.edits // [] | map(.new_string) | join("\n"))] | map(select(. != null)) | join("\n")')"
decide() { jq -n --arg d "$1" --arg r "$2" '{hookSpecificOutput:{hookEventName:"PreToolUse",permissionDecision:$d,permissionDecisionReason:$r}}'; exit 0; }

case "$FILE" in
  *docs/architecture/*) decide deny "The v1.4 architecture document folder is authoritative and read-only." ;;
  *.env|*.env.production|*.env.staging|*.env.local|*.env.prod) decide deny "Do not write real .env files; edit .env.example instead." ;;
  */docker/secrets/*.txt) decide deny "Secrets files are created manually by AfroLandTech, never by the agent." ;;
  *.claude/hooks/*|*.claude/settings.json) decide ask "Changing hooks/settings alters safety controls. Confirm with the human." ;;
  */tests/Acceptance/*) decide ask "Acceptance tests are mandatory gates. Confirm this change does not weaken or skip a test." ;;
esac

# secret patterns in written content
if printf '%s' "$CONTENT" | grep -Eq -- '-----BEGIN ([A-Z]+ )?PRIVATE KEY-----|AKIA[0-9A-Z]{16}|ghp_[A-Za-z0-9]{36}|xox[baprs]-[A-Za-z0-9-]{10,}|sk_live_[A-Za-z0-9]{16,}'; then
  decide deny "Content looks like a real secret/private key. Use environment variables or secret files."
fi
# skipping acceptance tests
if [[ "$FILE" == *tests/* ]] && printf '%s' "$CONTENT" | grep -Eq -- '->skip\(|markTestSkipped|test\.skip\(|\.only\('; then
  decide ask "Content skips or isolates tests. Mandatory tests must not be bypassed - confirm intent."
fi
exit 0
