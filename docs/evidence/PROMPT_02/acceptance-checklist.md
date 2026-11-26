# Prompt 02 acceptance checklist

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | All agents, skills and commands load with no syntax warnings | PASS | `load-check.txt`: a headless Claude Code 2.1.332 run loaded 29 project skills and 19 legacy commands, connected `laravel-boost`, and printed no warning after the fix. The run before the fix warned that `Write(./docs/architecture/**)` is not a valid file rule; that rule was removed. All 22 agents appear in the session's agent list. No project command shares a name with a project skill. `/code-review` deliberately replaces the bundled `/code-review` (documented in the guide, §3). Frontmatter checked against the docs (`name`, `description`, `tools`, `model`, `skills`; commands: `description`, `argument-hint`, `disable-model-invocation`, `$ARGUMENTS`/`$0`). The generators reproduce the shipped files byte for byte |
| AC2 | Hook test suite passes; every fixture gives the expected decision | PASS | `hook-tests.txt`: 152 fixtures plus the live check, 0 failed, required 14/14. `hook-self-test.txt`: the suite fails when its fixtures are missing, malformed, empty or lack the required set. `make-test.txt` runs both first. `hook-tests-original-hooks.txt`: the original shipped hooks pass the 14 required fixtures but fail 93 of the 152, including four fail-open cases |
| AC3 | Rules load as designed (unconditional and path-scoped) | PASS | `rules-load.md`: 00-governance at start; 10-tenancy on a `config/**` touch (§11); 50-testing on a `tests/**` write; 20-authorization correctly not loaded for `config/**` |
| AC4 | MCP decision recorded; no unapproved server configured | PASS | `docs/adr/0002-mcp-servers.md`; `.mcp.json` has only `laravel-boost` (installed because Prompt 02 task 7 says to install it if compatible; tool decisions made by AfroLandTech on 2026-11-26, `docs/decisions/2026-11-26-prompt-02-decisions.md`); `mcp-tools-list.json` (8 read-only tools; Tinker and RecordRule absent). No GitHub, database or deployment MCP |
| AC5 | Framework guide written | PASS | `docs/engineering/claude-code-framework.md` |

Other deliverables:
- Formatter (task 5): `hook-tests.txt` L01 is a live reformat through `sms20-app-1`; P01–P05 show it never blocks; P02 checks that it says why, and P05 that it is silent.
- Smoke run (task 8): `smoke/` holds `/arch-review` (`docs/reviews/arch-2026-11-26-prompt00.md`, PASS 21/0/8 N/A), `/run-tests` (first run failed on Pint, second run green, plus junit) and `/docker-health`. The scratch branch was deleted.
- Reviews: `docs/reviews/prompt-02-security-review.md`, `docs/reviews/prompt-02-devops-review.md`, `docs/reviews/prompt-02-code-review.md`.

Manual verification (§13):
1. **Done 2026-11-26, live in the interactive Prompt 02 session.** Claude ran `cat .env > /dev/null` (output discarded, so a failure could not leak anything). Claude Code refused it: `PreToolUse:Bash hook error: Reading .env files is blocked; use .env.example.`
2. **Still for AfroLandTech:** approve `laravel-boost` when Claude Code asks at the next session start, then check `/mcp`. The headless run already shows it connecting (`load-check.txt`).
3. Review `docs/adr/0002-mcp-servers.md`. The decisions it records were confirmed by AfroLandTech on 2026-11-26 (P02-F11).
4. Optional: `/agents`, `/memory`, and `/` to see the 19 commands.
