# Prompt 02 — Claude Code development framework: agents, skills, commands, rules, hooks, MCP — Final Report

Status: **Passed.** All five acceptance criteria are evidenced and every reviewer approves. The §13 refusal check was done live on 2026-11-26. AfroLandTech confirmed the decision records and asked to finalize, and the branch is merged into `main`. One item remains for AfroLandTech: approve `laravel-boost` at the next session start. No EV-gated item is involved. Eleven tracked follow-ups (P02-F1 to P02-F11) are carried to Prompt 03 and later prompts. None of them is an acceptance criterion of this prompt.

Branch/PR/commit: `prompt/02-claude-code-framework`; commits `e8e9d38`, `e8d2e98`, `5a1e102` and the final fix/evidence commit. There is no PR because the repository has no remote (CI arrives in Prompt 03, Q-087).

Claude Code version: **2.1.332** (VS Code extension, native binary). Formats were checked against the installed settings schema and the current docs (code.claude.com: sub-agents, skills, memory, hooks, settings, permissions, mcp).

## Current state found at start
- Prompt 01 was **Blocked** in the register. AfroLandTech acknowledged Q-005 to Q-093, approved and applied the prompt patch, and accepted the Q-087 deferral. `make test` was re-run (49 passed). Prompt 01 was closed as *Passed with recorded deferrals* and merged into `main` (`docs/decisions/2026-11-26-prompt-01-closure.md`).
- `.claude/` was as shipped: 22 agents, 29 skills, 19 commands, 6 rules, 3 hooks and settings. The generators reproduced every file byte for byte.
- Docker Desktop was not running. Later, the dev containers came back after the reboot with a stale WSL bind mount (`/var/www/html` empty). They were recreated with `make down && make up`; the fix is carried as P02-F1.

## Requirements addressed
Prompt 02 has no catalogue rows of its own (it is framework). It enforces CLAUDE.md non-negotiables 1, 7 and 8 and governance rules 1, 4, 6, 7 and 10; §18 (SEC-01, §18.5); §33.2/§33.3 (OPS-05); D-54/LIV-01 (live media off the main VPS); D-21 (no direct database drop).

## Adaptations made to the shipped configuration
1. **Hooks failed open; now they fail closed.** Any internal error, missing `jq` or unreadable input exits 2, and each guard sets `onFailure: "block"` (supported since 2.1.295). The originals exited 5 or 127, which Claude Code treats as non-blocking, so the guarded action ran.
2. **Matching bug fixed.** `printf | grep -q` under `pipefail` can report SIGPIPE on long input and miss a match. Here-strings are used instead.
3. **Invalid settings rule removed.** `Write(./docs/architecture/**)` is not a valid file rule in 2.1.332; the headless load check warned about it. The `Edit(...)` rule covers every editing tool.
4. **Guard coverage widened** after three independent reviews:
   - git rules also match `git -C <dir>`, `-c`, `--no-pager`
   - deployment authorization records count only when committed, and recognised shell or editor writes to that folder are denied
   - secrets: every `.env` variant except `.env.example`, `docker/secrets`, `/run/secrets`, interpreters
   - remote access matched in command position (also `DOCKER_HOST=ssh://`, `docker context use`, `kubectl`, `--env production`)
   - destructive rm, find, git and migrate forms; the test-stack exemption is decided per segment
   - shell and editor edits to hooks, settings, rules, agents, skills, commands, `CLAUDE.md`, `config/boost.php` and the hook tests ask
5. **D-54 (Q-092, approved):** the Bash rule now denies only starting or pulling a Jitsi container. A file-content guard (no `image:`/`FROM` line naming a Jitsi image) and `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php` (with positive controls) back it up.
6. **Formatter:** `format-php.sh` targets the dev container by name, checks that the container mounts *this* checkout, normalises paths, reports a stale mount and never blocks. Timeouts total 55 s, under the 60 s limit.
7. **Settings:** native `permissions.deny`/`ask` added as a second layer: env and secret reads, the deployments and architecture folders, force-push, volume deletion, Boost Tinker and RecordRule. These use only syntax from the installed schema, which validated with 0 errors.
8. **Make targets:** `make test` runs `tests/hooks/run.sh` and `tests/hooks/self-test.sh` before the Docker suite. Also `make test-hooks` and `make test-hooks-live`.
9. Agent and skill text were not changed. The only module path (`app/Modules/<Module>/`) depends on Prompt 04 (P02-F7). Reviewer agents keep no Edit tool.
10. `/code-review` (project command) intentionally replaces the bundled `/code-review`; the bundled one stays reachable as `/review`. Documented in the guide.

## What was built
- `.claude/hooks/guard-bash.sh`, `guard-files.sh`, `format-php.sh`; `.claude/settings.json`
- `tests/hooks/run.sh`, `tests/hooks/fixtures.json` (152 fixtures), `tests/hooks/self-test.sh`; `Makefile`
- `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`
- `laravel/boost` v2.10.4 (require-dev), `config/boost.php`, `.mcp.json`; `compose.dev.yaml` (Boost on for dev `app` only) and `compose.test.yaml` (Boost off)
- `docs/adr/0002-mcp-servers.md`, `docs/engineering/claude-code-framework.md`
- `docs/decisions/2026-11-26-prompt-01-closure.md`, `docs/decisions/2026-11-26-prompt-02-decisions.md`; Q-092 answered, Q-094 raised
- Reviews: `docs/reviews/prompt-02-security-review.md`, `prompt-02-devops-review.md`, `prompt-02-code-review.md`, `arch-2026-11-26-prompt00.md`

## Database changes
None.

## Tests
`make test` (`make-test.txt`): hook suite 152/152 (required 14/14); self-test 4/4; Pint 36 files; PHPStan no errors; Pest **55 passed** (74 assertions). Isolation: not applicable (no tenant path added).

Hook test output (`hook-tests.txt`, with the live formatter check):
```
Required fixtures (Prompt 02 task 4): 14/14 passed (expected 14)
All fixtures: 153 passed, 0 failed      # 152 fixtures + L01 live Pint run through sms20-app-1
```
Baseline: the original shipped hooks pass 14/14 required fixtures but fail **93 of 152** (`hook-tests-original-hooks.txt`).

## Acceptance criteria
| AC | Result | Evidence |
|---|---|---|
| AC1 agents, skills, commands load without warnings | PASS | `load-check.txt` (headless 2.1.332 run on the final settings: exit 0, no stderr, 29 skills + 19 commands, `laravel-boost` connected); 22 agents in the session agent list |
| AC2 hook suite passes | PASS | `hook-tests.txt`, `hook-self-test.txt`, `make-test.txt` |
| AC3 rules load as designed | PASS | `rules-load.md` |
| AC4 MCP decision recorded, nothing unapproved | PASS | ADR 0002, `mcp-tools-list.json`, decisions record |
| AC5 framework guide | PASS | `docs/engineering/claude-code-framework.md` |

Full table: `acceptance-checklist.md`. Smoke run (task 8): `smoke/`. `/arch-review` on Prompt 00 gave PASS (21/0/8 N/A). `/run-tests` failed first on Pint for `config/boost.php`, which the hook could not format because of the stale mount; after the fix it was green (49 passed, junit stored). `/docker-health`: all services healthy. Two `make verify` checks are red because they are tied to repository state (P02-F2). The scratch branch was deleted.

## Reviews
- **security-engineer:** APPROVE WITH CHANGES (2 Blocking). After the fixes and re-verification: **APPROVE**. The residuals it then listed were fixed in `5a1e102`.
- **devops-container-engineer:** CHANGES REQUESTED (1 Blocking: Pint). Fixed; its should-fix items were fixed or carried.
- **code-reviewer:** APPROVE WITH CHANGES (3 Blocking + W-1), all fixed in `5a1e102`. Its re-verification confirmed those four were closed and found one regression from the fix: remote tools named by path or behind wrapper options were no longer matched (R-1, Blocking), plus R-2 and R-3. R-1 and R-2 are fixed with fixtures D01–D09 in the final commit, and R-3 is documented. **Final verdict at `51a1bb2`: APPROVE.** It re-ran about 75 probes across three commits and found no regression (`docs/reviews/prompt-02-code-review.md`, "Final confirmation").
- **chief-architect** (`/arch-review` smoke run on Prompt 00): PASS.

## External gates honoured
None involved. No price, provider term or capacity figure was used. MCP servers have no production access; `search-docs` sends only query text and package versions (AfroLandTech decision 2).

## ADRs written
`docs/adr/0002-mcp-servers.md` (implementation recommendation).

## Deviations / open issues / questions for AfroLandTech
- **Manual verification (§13), still to do by AfroLandTech:**
  1. Ask Claude to run `cat .env` and confirm that it is refused.
  2. Approve `laravel-boost` at the next start and check `/mcp`.
  3. Review ADR 0002.
  4. Confirm the two decision records when merging (P02-F11).
- **Carried items** P02-F1 to P02-F11 (`docs/decisions/2026-11-26-prompt-02-decisions.md`):
  - stale bind mount and restart policy
  - `make verify` checks tied to repository state
  - Gitleaks
  - Docker context pinning
  - settings rules narrower than the hooks
  - hooks in CI
  - module-path re-run after Prompt 04
  - deployment-record residual (regex guards are not airtight; the human confirms every remote command)
  - architecture-folder false positives
  - git option values containing spaces
  - confirmation of these records
- **New open question Q-094:** where the separate live-media server's configuration lives (needed by Prompt 32).
- **Known false positives** are documented in guide §6. The ones met in this session were commit messages that quoted a protected phrase, and a command naming the architecture folder next to a redirect. Use `git commit -F`.
- The register row for Prompt 02 was set to *In progress* inside the Prompt 01 closure commit (`6eda8c6`), which is now on `main`. That is harmless, but noted.

## Next prompt readiness
**Yes**, for Prompt 03 (quality gates, test environment, CI). It inherits P02-F1 to F6, and its §16 conditions do not depend on the manual checks above.
