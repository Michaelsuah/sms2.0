#!/usr/bin/env bash
# PostToolUse(Edit|Write|MultiEdit): format an edited PHP file with Laravel Pint inside the running dev app container.
# Never blocks: every path exits 0. Problems are reported on stderr only.
# Tests: tests/hooks/run.sh (run by `make test`).
APP_CONTAINER="${SMS20_APP_CONTAINER:-sms20-app-1}"
INPUT="$(cat)"
command -v jq >/dev/null 2>&1 || { echo "format-php: jq missing, skipped" >&2; exit 0; }
FILE="$(jq -r '.tool_input.file_path // ""' <<<"$INPUT" 2>/dev/null)" || exit 0
PROJECT="${CLAUDE_PROJECT_DIR:-$(jq -r '.cwd // "."' <<<"$INPUT" 2>/dev/null)}"
[[ "$FILE" == *.php ]] || exit 0
FILE="$(realpath -m -- "$FILE" 2>/dev/null)" || exit 0
PROJECT="$(realpath -m -- "$PROJECT" 2>/dev/null)" || exit 0
[[ "$FILE" == "$PROJECT"/* ]] || exit 0          # only files inside the project bind mount
REL="${FILE#"$PROJECT"/}"
[[ "$REL" == vendor/* ]] && exit 0
command -v docker >/dev/null 2>&1 || { echo "format-php: docker not found; $REL not formatted (non-blocking)" >&2; exit 0; }
STATE="$(timeout 10 docker inspect -f '{{.State.Running}}|{{index .Config.Labels "com.docker.compose.project.working_dir"}}' "$APP_CONTAINER" 2>/dev/null)"
if [[ "${STATE%%|*}" != "true" ]]; then
  echo "format-php: $APP_CONTAINER is not running; $REL not formatted (non-blocking). Run 'make up'." >&2; exit 0
fi
# The container name is fixed by the compose project name, so another checkout (git worktree, second clone)
# would share it. Only format when the container's bind mount is this checkout.
if [[ "$(realpath -m -- "${STATE#*|}" 2>/dev/null)" != "$PROJECT" ]]; then
  echo "format-php: $APP_CONTAINER belongs to another checkout (${STATE#*|}); $REL not formatted (non-blocking)." >&2; exit 0
fi
if ! timeout 45 docker exec -i "$APP_CONTAINER" test -f "$REL" </dev/null >/dev/null 2>&1; then
  echo "format-php: $REL is not visible in $APP_CONTAINER - the bind mount may be stale; run 'make down && make up' (non-blocking)." >&2; exit 0
fi
timeout 45 docker exec -i "$APP_CONTAINER" vendor/bin/pint --quiet -- "$REL" </dev/null >/dev/null 2>&1 \
  || echo "format-php: pint failed on $REL (non-blocking)" >&2
exit 0
