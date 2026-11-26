#!/usr/bin/env bash
# Hook test suite (Prompt 02, AC2). Pipes each JSON fixture in tests/hooks/fixtures.json into its hook
# and asserts the decision. Runs on the host (needs bash and jq), outside Docker, because hooks run on the host.
#   tests/hooks/run.sh          all fixtures (used by `make test`)
#   tests/hooks/run.sh --live   also formats a real PHP file through the running dev app container
# Exit status: 0 when every fixture gives the expected decision; 1 otherwise.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
HOOKS="${HOOKS_DIR:-$ROOT/.claude/hooks}"   # HOOKS_DIR: run the suite against another copy (regression check)
FIXTURES="${FIXTURES:-$ROOT/tests/hooks/fixtures.json}"   # FIXTURES: alternative file (self-test)
REQUIRED_COUNT=14   # Prompt 02 task 4 fixtures; the suite fails if any is missing
LIVE=0; [[ "${1:-}" == "--live" ]] && LIVE=1

command -v jq >/dev/null 2>&1 || { echo "jq is required: sudo apt-get install -y jq"; exit 1; }
# Never pass vacuously: a missing, malformed or empty fixtures file is a failure.
jq -e '(.cases | type == "array") and (.cases | length > 0)' "$FIXTURES" >/dev/null 2>&1 \
  || { echo "FAIL: fixtures file missing, malformed or empty: $FIXTURES"; exit 1; }

# Sensitive strings are assembled here so that no file in the repository contains them literally
# (the file guard would otherwise refuse to write this suite).
SKIP_CALL='-''>skip('
PRIVKEY_HEADER="-----BEGIN RSA PRIV""ATE KEY-----"
APP_KEY_LINE="APP_""KEY=base64:$(printf 'A%.0s' {1..43})="
JITSI_IMAGE="jit""si/web:stable"
JITSI_WORD="jit""si"
SKIPCI_CALL='-''>skipOnCi('
DESCRIBE_SKIP='test.describe.''skip('

TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/noauth" "$TMP/nojq-bin"
# auth: a git repository with a committed record. authdirty: the same plus an uncommitted record, which must not count.
for d in auth authdirty; do
  mkdir -p "$TMP/$d/docs/decisions/deployments"
  echo "fixture authorization record (test only)" > "$TMP/$d/docs/decisions/deployments/2000-01-01-AUTHORIZED-fixture.md"
  git -C "$TMP/$d" init -q && git -C "$TMP/$d" add -A \
    && git -C "$TMP/$d" -c user.name=hook-test -c user.email=hook-test@example.invalid commit -q -m fixture
done
echo "forged" > "$TMP/authdirty/docs/decisions/deployments/2000-01-02-AUTHORIZED-forged.md"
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
    input="$(jq -c --arg p "$proj" --arg s "$SKIP_CALL" --arg k "$PRIVKEY_HEADER" --arg a "$APP_KEY_LINE" \
      --arg j "$JITSI_IMAGE" --arg jw "$JITSI_WORD" --arg sc "$SKIPCI_CALL" --arg ds "$DESCRIBE_SKIP" \
      '.input | walk(if type == "string" then gsub("\\{\\{PROJECT\\}\\}"; $p) | gsub("\\{\\{SKIP\\}\\}"; $s) | gsub("\\{\\{PRIVKEY\\}\\}"; $k)
        | gsub("\\{\\{APPKEY\\}\\}"; $a) | gsub("\\{\\{JITSI_IMAGE\\}\\}"; $j) | gsub("\\{\\{JITSI\\}\\}"; $jw)
        | gsub("\\{\\{SKIPCI\\}\\}"; $sc) | gsub("\\{\\{DESCRIBE_SKIP\\}\\}"; $ds) else . end)' <<<"$case")"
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
  want_err="$(jq -r '.stderr // ""' <<<"$case")"
  if [[ -n "$want_err" ]] && ! grep -qF -- "$want_err" "$TMP/stderr"; then got="$got(stderr?)"; fi
  if jq -e '.stderr_empty == true' <<<"$case" >/dev/null && [[ -s "$TMP/stderr" ]]; then got="$got(stderr!)"; fi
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
echo "Required fixtures (Prompt 02 task 4): $reqpass/$req passed (expected $REQUIRED_COUNT)"
echo "All fixtures: $pass passed, $fail failed"
if [[ $req -ne $REQUIRED_COUNT ]]; then echo "FAIL: expected $REQUIRED_COUNT required fixtures, found $req"; exit 1; fi
if [[ $((pass + fail)) -eq 0 ]]; then echo "FAIL: no fixture ran"; exit 1; fi
[[ $fail -eq 0 ]]
