#!/usr/bin/env bash
# Self-test for tests/hooks/run.sh: the suite must FAIL (exit 1) when its fixtures are missing, malformed, empty
# or lack the required set, so that `make test` can never pass with the hook tests silently gone.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
printf '{"cases": [' > "$TMP/malformed.json"
printf '{"cases": []}' > "$TMP/empty.json"
jq '.cases |= map(select(.required != true))' "$ROOT/tests/hooks/fixtures.json" > "$TMP/no-required.json"
fails=0
for f in "$TMP/missing.json" "$TMP/malformed.json" "$TMP/empty.json" "$TMP/no-required.json"; do
  if FIXTURES="$f" "$ROOT/tests/hooks/run.sh" >/dev/null 2>&1; then
    echo "FAIL  run.sh passed with $(basename "$f") - the hook gate would pass vacuously"; fails=$((fails + 1))
  else
    echo "PASS  run.sh fails with $(basename "$f")"
  fi
done
[[ $fails -eq 0 ]]
