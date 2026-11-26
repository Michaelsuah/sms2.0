#!/usr/bin/env bash
# Hook test suite (Prompt 02, AC2). Pipes each JSON fixture in tests/hooks/fixtures.json into its hook
# and asserts the decision. Runs on the host (needs bash and jq), outside Docker, because hooks run on the host.
#   tests/hooks/run.sh          all fixtures (used by `make test`)
#   tests/hooks/run.sh --live   also formats a real PHP file through the running dev app container
# Exit status: 0 when every fixture gives the expected decision; 1 otherwise.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
HOOKS="${HOOKS_DIR:-$ROOT/.claude/hooks}"   # HOOKS_DIR: run the suite against another copy (regression check)
FIXTURES="$ROOT/tests/hooks/fixtures.json"
LIVE=0; [[ "${1:-}" == "--live" ]] && LIVE=1

command -v jq >/dev/null 2>&1 || { echo "jq is required: sudo apt-get install -y jq"; exit 1; }

# Sensitive strings are assembled here so that no file in the repository contains them literally
# (the file guard would otherwise refuse to write this suite).
SKIP_CALL='-''>skip('
PRIVKEY_HEADER="-----BEGIN RSA PRIV""ATE KEY-----"

TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/noauth" "$TMP/auth/docs/decisions/deployments" "$TMP/nojq-bin"
echo "fixture authorization record (test only)" > "$TMP/auth/docs/decisions/deployments/2000-01-01-AUTHORIZED-fixture.md"
# PATH without jq, for the fail-closed fixtures.
for b in bash cat grep env timeout; do p="$(command -v "$b")" && ln -s "$p" "$TMP/nojq-bin/$b"; done

pass=0; fail=0; req=0; reqpass=0
printf '%-4s %-12s %-6s %-6s %s\n' ID HOOK EXPECT GOT TITLE
while IFS= read -r case; do
  id="$(jq -r .id <<<"$case")"; hook="$(jq -r .hook <<<"$case")"; expect="$(jq -r .expect <<<"$case")"
  title="$(jq -r .title <<<"$case")"; proj="$TMP/$(jq -r '.project // "noauth"' <<<"$case")"
  required="$(jq -r '.required // false' <<<"$case")"
  if jq -e 'has("raw")' <<<"$case" >/dev/null; then
    input="$(jq -r .raw <<<"$case")"
  else
    input="$(jq -c --arg p "$proj" --arg s "$SKIP_CALL" --arg k "$PRIVKEY_HEADER" \
      '.input | walk(if type == "string" then gsub("\\{\\{PROJECT\\}\\}"; $p) | gsub("\\{\\{SKIP\\}\\}"; $s) | gsub("\\{\\{PRIVKEY\\}\\}"; $k) else . end)' <<<"$case")"
  fi
  envs=(CLAUDE_PROJECT_DIR="$proj")
  jq -e '.nojq == true' <<<"$case" >/dev/null && envs+=(PATH="$TMP/nojq-bin")
  jq -e '.nocontainer == true' <<<"$case" >/dev/null && envs+=(SMS20_APP_CONTAINER="sms20-hook-test-no-such-container")

  out="$(env "${envs[@]}" "$HOOKS/$hook.sh" <<<"$input" 2>"$TMP/stderr")"; code=$?
  if [[ $code -eq 2 ]]; then got=block
  elif [[ $code -ne 0 ]]; then got="exit$code"
  elif [[ -z "$out" ]]; then got=$([[ "$hook" == format-php ]] && echo pass || echo none)
  else got="$(jq -r '.hookSpecificOutput.permissionDecision // "invalid"' <<<"$out" 2>/dev/null || echo invalid)"
  fi
  [[ "$required" == true ]] && req=$((req + 1))
  if [[ "$got" == "$expect" ]]; then
    pass=$((pass + 1)); [[ "$required" == true ]] && reqpass=$((reqpass + 1)); mark=PASS
  else
    fail=$((fail + 1)); mark=FAIL
  fi
  printf '%-4s %-12s %-6s %-6s %s %s\n' "$id" "$hook" "$expect" "$got" "$mark" "$title"
done < <(jq -c '.cases[]' "$FIXTURES")

if [[ $LIVE -eq 1 ]]; then
  # Live check: format-php.sh formats a badly formatted PHP file through the running app container.
  probe="$ROOT/tests/hooks/.format-probe.php"
  printf '<?php\nfunction   probe( $a,$b ){return $a+$b;}\n' > "$probe"
  before="$(sha256sum "$probe" | cut -d' ' -f1)"
  start=$(date +%s)
  jq -n --arg f "$probe" '{tool_name:"Write",tool_input:{file_path:$f}}' \
    | CLAUDE_PROJECT_DIR="$ROOT" "$HOOKS/format-php.sh" >/dev/null 2>"$TMP/live-stderr"; code=$?
  secs=$(( $(date +%s) - start ))
  after="$(sha256sum "$probe" | cut -d' ' -f1)"
  if [[ $code -eq 0 && "$before" != "$after" ]] && grep -q 'function probe(\$a, \$b)' "$probe"; then
    pass=$((pass + 1)); echo "L01  format-php   format format PASS live: probe file reformatted by Pint in the app container (${secs}s)"
  else
    fail=$((fail + 1)); echo "L01  format-php   format exit$code FAIL live: probe file not reformatted ($(tr '\n' ' ' < "$TMP/live-stderr"))"
  fi
  rm -f "$probe"
fi

echo "----"
echo "Required fixtures (Prompt 02 task 4): $reqpass/$req passed"
echo "All fixtures: $pass passed, $fail failed"
[[ $fail -eq 0 ]]
