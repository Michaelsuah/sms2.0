# Prompt 02: independent code review (Claude Code framework)

- **Reviewer:** code-reviewer (independent quality gate, governance rule 9). Read-only: no file other than this report was changed.
- **Reviewed:** `git diff main...HEAD` on `prompt/02-claude-code-framework`, HEAD `e8d2e98` (commits `e8e9d38`, `e8d2e98`). All `file:line` references are to `e8d2e98`.
- **Date:** 2026-11-26
- **Requirements / sections:** OPS-05 (§33.2, §33.3: foundations unchanged without a written decision), SEC-01 (§18.5: no secret exposure), LIV-01 / INF-01 (D-54: live media only on a separate server), D-21 (tenant deletion two-person workflow), D-05 (production target), CLAUDE.md non-negotiable 8 (deployment authorization record). Prompt 02 §4 tasks 4–9, §10 (security requirements), §12 (automated tests), §14 AC1–AC5.
- **Checklist:** `code-review-checklist`; §33.2 foundations via `alt-architecture-compliance`.

## Verdict: **APPROVE WITH CHANGES**

The framework is well built and most of it is verified. The hooks fail closed (exit 2 plus `onFailure: "block"`; I confirmed that `onFailure`, with values `block`/`continue`, exists in the hook schema of the installed Claude Code 2.1.332). Decisions use the documented `hookSpecificOutput` shape. Here-strings avoid the SIGPIPE/pipefail miss. Secret-content checks run before any `ask`. Boost is dev-only and off by default, with its two write-capable tools excluded. `make test` is green. The two security Blocking items and the DevOps Blocking item are fixed.

Three new **Blocking** items remain. All three are small. One is a deny-rule regression introduced by this branch. One makes the AC2 gate pass vacuously. One is a safety claim in the delivered docs that the code does not meet (governance rule 4). Fix them, add fixtures, and this can merge. A fourth item (W-1) concerns **uncommitted** work that appeared in the working tree during this review; it must not be committed as is.

## Evidence (run by this reviewer)

| Check | Result |
|---|---|
| `tests/hooks/run.sh` at HEAD | 107 passed, 0 failed; required 14/14 |
| `make test` (hooks, Pint, PHPStan, Pest in the test stack) | EXIT 0: Pint 36 files pass, PHPStan no errors, Pest 50 passed (69 assertions) |
| Own probes of the HEAD hooks (copied out with `git show HEAD:...`) | about 70 Bash inputs and 10 file-tool inputs; results quoted below |
| Vacuity check of `run.sh` (malformed, empty and missing `fixtures.json`) | all three exit 0 with "0 passed, 0 failed" |
| `docs/evidence/PROMPT_02/mcp-tools-list.json` | 8 tools, all `readOnlyHint: true`; `tinker` and `record-rule` absent. Matches ADR 0002 |
| Search for TODO/FIXME/placeholder in the delivered paths | none |

## Prior Blocking items

| Item | Status | Verification |
|---|---|---|
| Security B-1 (git global options bypass git rules) | **Fixed** | Shared `GIT` prefix (`guard-bash.sh:27`) used at `:41,43,45,92,94` and in `WRITES` (`:29`). Fixtures R01–R05 pass. My probes: `git -C <dir> push --force`, `--no-pager -c k=v push -f`, `push --force-with-lease`, `push origin +main`, `push origin :old` and `push origin --delete old` are denied; `branch --delete --force` asks. Residual: Nit N-2 |
| Security B-2 (agent forges a deployment record) | **Fixed for the reported forms; the residual is real** | Literal-path shell writes are denied (`:47-48`, R06/R07). The gate needs a tracked record and a clean folder (`:73-78`, R08 with an untracked record). Residual: see Blocking B-3 |
| DevOps B1 (`config/boost.php` failed `pint --test`) | **Fixed** | Pint passes in `make test`; `use` imports at `config/boost.php:4-5`. Evidence `docs/evidence/PROMPT_02/make-test.txt` is green |

Deferred items in `docs/decisions/2026-11-26-prompt-02-decisions.md` (P02-F1…F7) correctly cover DevOps S2 and S4, security N-2, N-4 and N-6, plus CI (§12) and the Prompt 04 re-run (task 3). Fixed in code: DevOps S1 (worktree check, `format-php.sh:21-25`), S3 (`BOOST_ENABLED: "false"` in `compose.test.yaml`), S5 (decision 2) and N1–N4; security S-6, S-7, N-3 and N-5; and Q-092, recorded as answered in `open-questions.md`. Items that are **neither fixed nor carried** are listed under Should-fix S-7.

## Blocking

### B-1 The DROP DATABASE deny is bypassed by any command that starts with `git log`, `show` or `grep` (regression from this branch)
- **Where:** `.claude/hooks/guard-bash.sh:41`. The N-1 false-positive fix exempts the **whole command** when it begins with `git log|show|grep`. `seg_m()` (`:24`) was written for exactly this case but is never called.
- **Verified (HEAD and the current working tree):** `git log -1 && docker compose exec mysql mysql -e "DROP DATABASE alt_central"` gives **none**. So does `git show HEAD:x; mysql -e "DROP DATABASE alt_tenant_demo"`. Without the prefix, both are denied.
- **Why blocking:** this is one of the five Prompt 02 §4 task 4 deny controls (fixture B05) and backs D-21. The code comment at `:22` states the design rule ("exemptions must not leak across segments"), and this rule breaks it. Agents chain `git log` with other commands routinely.
- **Fix:** evaluate per segment. Deny if any segment matches the DROP pattern and that same segment does not start with `git log|show|grep`. Add fixtures for both compound forms (expect deny) and keep R38 (expect none).

### B-2 The hook suite passes vacuously when `fixtures.json` is malformed, empty or missing
- **Where:** `tests/hooks/run.sh:72` (`done < <(jq -c '.cases[]' "$FIXTURES")`) and `:95` (`[[ $fail -eq 0 ]]`). A jq error yields zero iterations, so `pass=0 fail=0` and the exit status is 0.
- **Verified:** with `{"cases": [` (a typical hand-edit error), with `{"cases": []}` and with the file deleted, `run.sh` prints "0 passed, 0 failed" and exits **0**. `make test` would stay green with every hook test gone.
- **Why blocking:** AC2 and §12 make this suite the gate, and governance rule 6 forbids a weakened gate. Adding a fixture by hand is the documented workflow ("Add a fixture with every hook change"), so one JSON typo silently disables all 107 checks.
- **Fix:** validate the file first (`jq -e '.cases | length > 0'`, exit 1 on failure). Fail when `req` is not 14 (or is below a minimum declared in the file), and when `pass + fail` is 0. Add a self-test, for example run the suite once against a broken copy through a `FIXTURES` override and expect exit 1.

### B-3 The delivered docs say the agent cannot write a deployment record "with any tool"; the code does not deliver that
- **Where:** `docs/engineering/claude-code-framework.md:118` ("The agent cannot write there with any tool") and `:130` ("The agent can never write in that folder"). `CHANGELOG.md`, Prompt 02 entry ("no tool can write them"). The control is `guard-bash.sh:47`, which matches only the literal path string.
- **Verified at HEAD:** each of these gives **none**: `cd docs/decisions && touch deployments/2026-AUTHORIZED-x.md`; `cd docs && echo ok > decisions/deployments/AUTHORIZED.md`; `python3 -c "open('<folder>/A-AUTHORIZED.md','w').write('x')"`; `php -r "file_put_contents('<folder>/AUTHORIZED.md','x');"` (with the full literal folder path). A following `git add -A && git commit -m wip` is also allowed. After that the record is tracked and committed, so the gate at `:73-78` turns a remote command from deny into ask. Its message then lists the forged file as a "committed authorization record". The human confirmation is the only remaining barrier. The security re-verification (uncommitted, see W-2) accepts the two-step chain as a Nit. Its statement that a `python3 open(...,'w')` compound is covered does not hold for the form above at HEAD.
- **Why blocking:** CLAUDE.md non-negotiable 8 and governance rules 4 and 7. AC5 (the guide) is the document AfroLandTech will rely on, and it overstates a production-deployment control. The code can stay as it is (regex guards cannot be complete, as `guard-bash.sh:5` says). The docs must say what is true.
- **Fix (docs, required):** reword guide `:118` and `:130` and the CHANGELOG line, for example: "Shell writes that name the folder are denied, and the editor tools are denied there. An indirect write (for example `cd` plus a relative path, or an interpreter) is not caught by the regex. The gate counts only committed records, and every remote command still asks the human, who must check that the listed record was written by AfroLandTech." Record the residual as a carried item (P02-F8). **Fix (code, recommended, can be carried):** make the gate ignore a record whose last commit carries the agent's `Co-Authored-By` trailer or is not on `main`, or require a signed commit. Also treat `git add`/`commit` as a write to the folder when `git status --porcelain` shows changes under it.

## Pre-merge warning: uncommitted working-tree changes (not part of the reviewed diff)

During this review the working tree changed (`.claude/hooks/guard-bash.sh`, `.claude/settings.json`, `tests/hooks/fixtures.json`, the guide, `CHANGELOG.md`, evidence files and the security review). These changes are not reviewed here and need a re-review once committed. One defect is already visible:

- **W-1 (blocking for that commit): regression in the .env read guard.** The new `ENV_FILES` extraction uses `grep -o`, which consumes the separator character after `.env.example`. A second file name that follows it is then never matched, so the `.env.example` filter leaves an empty list. Verified with the working-tree hook: `diff .env.example .env` and `grep APP_KEY .env.example .env` give **none** (both are **deny** at HEAD). The `diff` form is a very common command, and it prints every secret. The working-tree suite reports 121 passed, so no fixture covers it. Fix: split the command on separators first and then extract each `.env(\.[A-Za-z0-9_-]+)?` token. Add both commands as deny fixtures.
- **W-2:** the security review's re-verification section is uncommitted, and the acceptance checklist already cites this review. Commit them together with the fixes so that the evidence matches the code.

## Should-fix

- **S-1 False positives against reading the architecture document (§33.2 workflow, `alt-architecture-compliance` step 2).** `guard-bash.sh:50` denies any command that names the architecture folder and contains any write form anywhere (`WRITES`, `:29`). Denied at HEAD: `unzip -p <folder>/…docx word/document.xml | head`, `cp <folder>/…docx /tmp/`, `python3 -I tools/docx2txt.py <folder>/…docx > /tmp/arch.txt` (the output goes to a scratch file), and `git commit -m "docs: cite <folder> section 33.2"`. The document is the source of truth that every agent must read, and converting it is the documented method. Match the write **target** only (redirection target, last `cp`/`mv` operand, `sed -i`/`tee`/`touch` operand, `git add|rm|mv|checkout|restore` path). At minimum, list these in the guide's "Known false positives".
- **S-2 `curl … | sha256sum` and `| shellcheck` are denied** (`guard-bash.sh:63`: `(ba|z|da)?sh` has no word boundary). Checking a download's checksum is normal and safe. Add `([[:space:]]|$)` after `sh`. Optionally add `python3?|php|node|perl` as interpreters.
- **S-3 `find . -name '*.orig' -delete` is denied** (`guard-bash.sh:36`, the `\.` target). The security review (S-4) recommended **ask** for `.` and the project root, not deny. Clean-ups like this are routine. Keep deny for `/`, `~` and `$HOME`; ask for `.`.
- **S-4 The rm target is checked only as the first operand** (`guard-bash.sh:35`). `rm -rf ./node_modules /` (the classic stray-space accident) and `rm -rf vendor $HOME` give none. Allow any number of operands before the dangerous target, for example `([[:space:]]+[^-[:space:]][^[:space:]]*)*[[:space:]]+$RM_TARGET`. (`/usr` and `$PWD` are already handled in the working tree.)
- **S-5 The format-php fixtures cannot fail** (`fixtures.json:110-114`). `format-php.sh` never writes stdout and always exits 0, so `expect: pass` holds for every input unless the script crashes. P02 does not prove the "container not running" path, and P05 does not prove that the `..` escape is skipped. Add `stderr` assertions (P02: `is not running`; P05: empty stderr, or a debug marker). The only meaningful formatter test (L01) runs only with `--live`, which `make test` does not use.
- **S-6 The AC1 evidence predates the fix.** `docs/evidence/PROMPT_02/load-check.txt` says the run printed "no warning after the fix", but its debug excerpt still lists a `Write(./…architecture/**)` rule and an `Edit(./…deployments/*AUTHORIZED*)` rule. Neither is in the committed `settings.json`. Re-capture the headless load check against the committed settings, so that AC1 is evidenced by the code being merged.
- **S-7 Close the loop on every review finding.** These are neither fixed at HEAD nor carried in `docs/decisions/2026-11-26-prompt-02-decisions.md`:
  - security S-1 residual: Read denies for the `.backup`, `.bak`, `.prod` and nested variants, and `docker/secrets` without a trailing slash
  - security S-2: command-position matching for the remote-shell rule; today it is only documented as a known false positive
  - security S-3 residual: the test-stack exemption at `guard-bash.sh:86` also accepts `-f compose.yaml -f compose.dev.yaml -f compose.test.yaml … run … migrate:fresh` (verified none), and `/var/lib/mysql` is not covered
  - security S-4 residual
  - security S-5 shell half: Bash edits of hooks, settings, rules, CLAUDE.md and `config/boost.php`
  - security N-1: `php artisan env` and `grep -rn "\.env" config/` are still denied
  - security N-8
  - the B-2 two-step residual (Blocking B-3 here)

  Some of these are being fixed in the working tree. Record each one as fixed (with a fixture) or as P02-F8 onwards before the prompt is closed.

## Nits

- **N-1** `guard-bash.sh:24`: `seg_m()` is dead code. Use it for B-1, or delete it.
- **N-2** `guard-bash.sh:27`: a quoted global-option value with spaces breaks the prefix. `git -C "/path with space" push --force` gives none. The project path has no spaces, so the risk is low. Note it as a known limit.
- **N-3** `format-php.sh:17,26,29`: the timeouts now add up to 100 s (10 + 45 + 45), above the 60 s hook timeout (`settings.json:68`). The script is non-blocking, so this is harmless, but DevOps N5's statement that they fit is no longer true. Use 10 + 10 + 35.
- **N-4** `guard-files.sh:17-22`: paths are not normalised. A path through `docs/./archi` + `tecture/x.md` gives none. The `Edit(...)` permission deny is the second layer. Apply `realpath -m` first, as `format-php.sh` does.
- **N-5** `guard-files.sh:41`: `->skip[A-Za-z]*\(` asks on ordinary collection and query calls in tests (`->skipUntil(`, `->skip(10)->take(5)`), and misses `-> skip(` (with a space). Tighten it to the Pest skip family (`->[[:space:]]*skip(If|Unless|OnCi|Locally|OnWindows|OnMac|OnLinux)?\(`) and keep the rest.
- **N-6** `guard-files.sh:29`: the D-54 content rule applies to every file, including docs. Verified: a runbook line that describes the separate media server's `image:` is denied. LIV-01 / D-54 require a separate server, and its runbook or configuration may later need a home. Raise an open question for the prompt that builds live classes about where that configuration lives (outside this repository, or an approved exempt path). Do not change the approved Q-092 rule silently.
- **N-7** `guard-files.sh:19`: `.env.dusk.local`, `.env.dev` and other variants can be written. Reading `.env.dusk.local` is also allowed at HEAD; the working tree fixes the read side.
- **N-8** `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`: there is no positive control. If the regex at `:29` were wrong, the test would still pass. Add a dataset case that asserts the pattern matches `image: jitsi/web:stable` and `FROM --platform=x jitsi/jvb`.
- **N-9** `docs/decisions/2026-11-26-prompt-02-decisions.md:3` records AfroLandTech approvals written by Claude Code. That is acceptable as a session record. AfroLandTech should confirm it at merge (PR approval or an initialled line), so that no approval is only agent-asserted (governance rule 5).
- **N-10** `docs/evidence/PROMPT_02/hook-tests-original-hooks.txt` is a useful regression baseline. Note in its header that the original hooks also passed 14/14 required fixtures, so the required set alone did not detect the gaps. That is why the extended fixtures should stay mandatory.

## §33.2 foundations (alt-architecture-compliance)

This diff changes no application, schema, tenancy, authorization or money code.
- **No live media on the main VPS (D-54):** strengthened, by the file-content guard and the Pest test. The Q-092 narrowing is approved and recorded.
- **No secrets exposed (§18.5):** strengthened, with the W-1 caveat.
- **Deployment authorization (non-negotiable 8):** strengthened, with the B-3 caveat.
- **Boost:** `database-query` reads all local `alt_tenant_*` databases without the tenant resolver. ADR 0002 records this as dev-only with synthetic data (AfroLandTech decision 2), labelled as an implementation recommendation, not a product decision.

**PASS** on data placement (no change) and on decisions (no D-xx changed).

## Checklist

- [x] Requirement IDs and § cited (OPS-05, SEC-01, LIV-01, INF-01, D-21, D-54; §18, §33.2)
- [x] No TODO/FIXME/placeholder in delivered paths
- [n/a] Authorization, tenant scoping, money, migrations (no application code)
- [ ] Tests assert the acceptance criteria and cannot pass vacuously: **B-2, S-5**
- [x] No secrets or debug calls (fixtures assemble sensitive strings at runtime)
- [ ] Docs match behaviour: **B-3, S-1, S-6**

## Closure tracking

| ID | Severity | Owner | Closure condition |
|---|---|---|---|
| B-1 | Blocking | devops-container-engineer | Per-segment DROP exemption, plus two deny fixtures |
| B-2 | Blocking | devops-container-engineer / qa-automation-engineer | `run.sh` fails on invalid, empty or short fixture sets, plus a self-test |
| B-3 | Blocking | documentation-engineer | Guide and CHANGELOG reworded; residual carried as P02-F8 |
| W-1 | Blocking for the pending commit | devops-container-engineer | `diff`/`grep` with the example file followed by the real file denied, with fixtures |
| S-1…S-7 | Should-fix | devops-container-engineer | Fixed with fixtures, or carried in the decisions record |
| N-1…N-10 | Nit | team | At the team's discretion |

---

## Re-verification 2026-11-26 (commit `5a1e102`)

**Scope (as requested):** B-1, B-2, B-3 and W-1, and whether every Should-fix and Nit item is fixed or carried. I re-ran all my earlier probe sets against the committed hooks at `5a1e102`, and added new probes for the code that changed. The working tree has the hooks unmodified, but **two files are still uncommitted**: `docs/evidence/PROMPT_02/load-check.txt` (the re-captured AC1 evidence) and one added line in `docs/engineering/claude-code-framework.md` §6. Both need committing.

**Evidence:**
- `tests/hooks/run.sh`: 143 passed, 0 failed; required 14/14 (expected 14).
- `tests/hooks/self-test.sh`: 4/4. `run.sh` fails with missing, malformed, empty and no-required fixture files.
- `make test`: EXIT 0. Hook suite and self-test pass, Pint 36 files, PHPStan no errors, Pest 55 passed (74 assertions).

### Original Blocking items

| ID | Status | Verification |
|---|---|---|
| B-1 | **Closed** | `seg_hit` (`guard-bash.sh:28`) applies the `git log/show/grep` exemption per segment (`:62`). Both of my compound probes are now denied (fixtures C01/C02), and R38 (`git log --grep=…`) is still none |
| B-2 | **Closed** | `run.sh:15-17` validates the file. `:100-101` fail on a required count other than 14 and on zero fixtures run. `self-test.sh` proves all four vacuous cases fail, and `make test` / `make test-hooks` run it |
| B-3 | **Closed** | Guide §6 now says "**This is not airtight**" and lists the known limits. §7 says "blocked … by every route the hooks recognise" and asks the human to check that the record is AfroLandTech's. CHANGELOG says "not airtight". All are accurate. The code also improved: my four indirect-write probes are now denied (C03–C05), and `git add`/`commit`/`stash` is denied while the folder is dirty (C06/C07). That closes the two-step chain I reported, unless the write uses a route that names no part of the path. The rest is carried as P02-F8 |
| W-1 | **Closed** | The token-based `ENV_FILES` (`:32`, `:72`) denies `diff .env.example .env` and `grep APP_KEY .env.example .env` (C08/C09). All four of my cases4 probes are denied |

### Should-fix / Nit disposition

Every item is either fixed with a fixture or carried:
- **Fixed:** S-2 (C10/C11), S-3 (C12), S-4 (C13/C14), S-5 (P02 asserts `is not running`; P05 asserts empty stderr), S-6 (re-captured, **but uncommitted**), S-7 (closure table in `docs/decisions/2026-11-26-prompt-02-decisions.md`), N-1, N-3 (10 + 10 + 35 s), N-4 (C20), N-5, N-7 (C21), N-8 (Pest positive and negative controls), N-10.
- **Carried:** S-1 → P02-F9 (also documented as a known false positive), N-2 → P02-F10, N-9 → P02-F11, B-3 code residual → P02-F8.
- **Raised:** N-6 → Q-094.

### New findings from the re-run probes

**R-1 (Blocking): regression in the remote/production deny (Prompt 02 §10 bullet 3; CLAUDE.md non-negotiable 8).** Matching remote tools only in command position (`CMDPOS`, `guard-bash.sh:38`, used at `:91`) fixed the commit-message false positive, but it dropped forms that `e8d2e98` denied. All of these now give **none** in a project with no authorization record:
- `/usr/bin/ssh deploy@203.0.113.10 uptime` (tool called by absolute path)
- `sudo -u root ssh host` (wrapper with an option)
- `env -i ssh host` (same)
- `xargs -I{} ssh {} uptime < hosts` (same)
- `/usr/bin/scp a host:/b`

Plain `sudo`, `nohup`, `command`, `$(…)`, `cd … &&` and `timeout 5` forms are still denied. Fix: allow an optional path prefix (`([^[:space:];&/]*/)*`) before the tool name. Let the wrappers (sudo, env, xargs, nohup, exec, command, time, timeout) take options, for example `([[:space:]]+-[^[:space:]]+([[:space:]]+[^-[:space:]][^[:space:]]*)?)*` after the wrapper word. Add the five probes above as deny fixtures. This is a small change, but merging a weaker production-access gate than the previous commit is not acceptable, so it blocks.

**R-2 (Should-fix): new false positive from the any-operand rm target** (`guard-bash.sh:47-52`). The target is now searched anywhere in the segment, not among the rm operands. So `find . -type d -name __pycache__ -exec rm -rf {} +` is **denied**: the ` . ` belongs to `find`. This is a common clean-up idiom. Restrict the target check to the text after the rm token (for example, strip everything up to it in the segment first), and add the idiom as an ask or none fixture.

**R-3 (Nit): a double quote counts as command position.** This was added so that `bash -c "ssh …"` is caught (C19), but it makes `grep -rn "ssh " docs/` a deny. The guide's new bullet covers quoted commit messages, but not greps. Add it to the known false positives, or treat the quote as command position only after `-c`.

**Residuals unchanged and acceptable (already noted or carried):** `git -C "/path with space" push --force` (P02-F10), the architecture-folder read false positives (P02-F9), and `DROP/**/DATABASE` (adversarial). `docker compose config`, `docker inspect` and `php -r getenv()` print no secrets in this stack: secrets are files and the app reads the real env file through the bind mount, not through `env_file`.

### Updated verdict: **APPROVE WITH CHANGES**

The original B-1, B-2, B-3 and W-1 are closed. Every Should-fix and Nit is fixed or carried. Before merge:
1. Fix **R-1** and add the five deny fixtures.
2. Commit the uncommitted `load-check.txt` and guide line, so that the S-6 evidence matches the merged code.

R-2 should be fixed or carried (as P02-F12). R-3 is at the team's discretion. Once R-1 is fixed and committed, no re-review is needed beyond a run of `make test` showing the new fixtures.

---

## Final confirmation (51a1bb2)

- **R-1 closed.** All five regressed forms are denied again with no authorization record: the absolute-path remote shell, `sudo -u root …`, `env -i …`, `xargs -I{} …` and the absolute-path secure-copy call. Fixtures D01–D09 cover them.
- **R-2 closed.** `find . -type d -name __pycache__ -exec rm -rf {} +` is allowed. The root-directory variant `find / … -exec rm -rf {} +` is denied, as are `rm -rf -- /` and `sudo rm -rf /`.
- **R-3 documented** in guide §6.
- **Spot-check:** I re-ran my full probe set (about 75 commands) against `e8d2e98`, `5a1e102` and `51a1bb2`. Every command denied by either earlier commit is still denied. The only changes are the intended false-positive fixes:
  - checksum pipes are allowed
  - `php artisan env` and grepping for the env-file string are allowed
  - prose that mentions the remote shell is allowed
  - `find . -delete` now asks
  - the `-exec rm` clean-up idiom is allowed
- **`load-check.txt` and the guide line** are committed.
- **Tests:** `tests/hooks/run.sh` 152 passed, 0 failed, required 14/14. `self-test.sh` passes. `make test` EXIT 0 (PHPStan no errors, Pest 55 passed).

### Final verdict: **APPROVE**

No Blocking item is open. Residuals are carried as P02-F1…F11, and Q-094 is open.
