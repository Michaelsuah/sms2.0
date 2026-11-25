#!/usr/bin/env bash
# PostToolUse(Edit|Write): format edited PHP with Laravel Pint inside the app container when available. Never blocks.
INPUT="$(cat)"
FILE="$(printf '%s' "$INPUT" | jq -r '.tool_input.file_path // ""')"
PROJECT="${CLAUDE_PROJECT_DIR:-.}"
[[ "$FILE" == *.php ]] || exit 0
REL="${FILE#"$PROJECT"/}"
cd "$PROJECT" 2>/dev/null || exit 0
if [ -f compose.yaml ] && docker compose ps --status running app >/dev/null 2>&1 && docker compose ps --status running app | grep -q app; then
  docker compose exec -T app vendor/bin/pint --quiet "$REL" >/dev/null 2>&1 || echo "pint failed on $REL (non-blocking)" >&2
elif [ -x vendor/bin/pint ] && command -v php >/dev/null; then
  vendor/bin/pint --quiet "$REL" >/dev/null 2>&1 || true
fi
exit 0
