# Prompt 02 decisions: AfroLandTech answers (2026-11-26)

Recorded by Claude Code from the AfroLandTech (repository owner) answers given in the Prompt 02 session on 2026-11-26.

| # | Question | AfroLandTech answer | Implemented in |
|---|---|---|---|
| 1 | **Q-092:** narrow the Jitsi Bash guard? | **Approved.** Deny only when one command segment both refers to Jitsi and starts or pulls a container. D-54 remains enforced by the file-content guard (no `image:`/`FROM` line naming a Jitsi image) and by a static Pest test | `.claude/hooks/guard-bash.sh`, `.claude/hooks/guard-files.sh`, `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`, fixtures R39, Q01–Q08, R45, R46 |
| 2 | Laravel Boost: keep `database-query`/`database-schema` (read all **local** tenant DBs, bypassing the resolver) and `search-docs` (query text and package versions sent to boost.laravel.com)? | **Keep both.** Conditions: local databases and logs hold synthetic data only; never put personal or school data in a docs query | `docs/adr/0002-mcp-servers.md` |
| 3 | Where do the out-of-scope review items go? | **Carried to Prompt 03** (quality gates, test environment, CI) | List below |

## Carried to Prompt 03

| Item | Source | What to do |
|---|---|---|
| P02-F1 | DevOps review S2 | After a Windows reboot, the auto-restarted dev containers run with a stale WSL bind mount (`/var/www/html` empty), and the app health check still passes. Set `restart: "no"` for the bind-mounted dev services, make the app health check require `artisan`, and add a bind-mount check at the start of `bin/verify-stack.sh` |
| P02-F2 | DevOps review S4 | `make verify` is always red off `main`: the check "a commit exists on main" assumes the main branch, and "pre-existing planning, .claude and CLAUDE.md files intact" compares against the Prompt 00 baseline, which Prompts 01 and 02 changed legitimately. Rework both checks so `make verify` can serve as a gate |
| P02-F3 | Security review N-6, §16 of Prompt 03 | Wire Gitleaks into `make test` and CI |
| P02-F4 | Security review N-4 | Pin `docker exec` in `.mcp.json` and `format-php.sh` to the local Docker context (ignore `DOCKER_HOST`/`DOCKER_CONTEXT`) |
| P02-F5 | Security review N-2 | `settings.json` Bash rules are narrower than the hooks; the hooks are the effective layer. Review them when CI runs Claude Code |
| P02-F6 | Prompt 02 §12 | Run `tests/hooks/run.sh` in CI (the GitHub Ubuntu runner has bash and jq) |
| P02-F7 | Re-run after Prompt 04 (Prompt 02 task 3) | Update module paths in the agent and skill data (`app/Modules/<Module>/`) once Prompt 04 fixes the structure, then regenerate |
| P02-F8 | Code review B-3 (code part), security re-verification nit | Deployment-record gate: indirect writes (variables, `cd` chains, interpreters that do not name the folder) followed by a commit are not caught. Options: ignore records whose last commit carries the agent `Co-Authored-By` trailer, require signed commits, or require the record to be on `main`. The guide now says the control is not airtight |
| P02-F9 | Code review S-1 | The architecture-folder Bash rule denies read-only conversions (`cp <doc> /tmp`, `… > /tmp/x`, commit messages citing the folder). Match the write target only. Documented as a known false positive meanwhile |
| P02-F10 | Code review N-2 | `git -C "<path with spaces>" …` is not parsed by the git prefix. Low risk: the project path has no spaces. Documented as a known limit |
| P02-F11 | Code review N-9 | These decision records were written by Claude Code from answers in the session. AfroLandTech confirms them when merging (PR approval or initials). **Closed 2026-11-26:** AfroLandTech instructed "please finalize prompt 02 as recommended". That covers confirming this record and `2026-11-26-prompt-01-closure.md` and merging Prompt 02 |

## Review findings closed in Prompt 02 (each with fixtures in `tests/hooks/fixtures.json`)

| Review | Findings fixed |
|---|---|
| Security | B-1 (R01–R05), B-2 (R06–R09, C03–C07), S-1 (R10–R17, V06–V09, settings `Read` denies), S-2 (R18–R23, R40, C18, C19), S-3 (R24–R27, C15), S-4 (R28–R35, V10–V14, C13, C14), S-5 (R36, R37, R41–R44, V01–V05), S-6 (config/boost.php, compose), S-7 (R45, R46, Pest test), S-8, N-1 (R38, C16, C17), N-3, N-5 (R48, R49), N-6 (R47), N-7 (ADR 0002) |
| DevOps | B1 (Pint), S1 (worktree check), S3 (`BOOST_ENABLED=false` in the test stack), S5 (decision 2), N1–N4 |
| Code review | B-1 (C01, C02), B-2 (`tests/hooks/self-test.sh`), B-3 (docs corrected; the code residual is P02-F8), W-1 (C08, C09), W-2 (committed together), S-2 (C10, C11), S-3 (C12), S-4 (C13, C14), S-5 (stderr assertions on P02, P05), S-6 (load check re-captured), S-7 (this table), N-1, N-3, N-4 (C20), N-5, N-7 (C21), N-8 (Pest positive controls), N-10 (baseline header). N-6 is open question Q-094 |
| Code re-verification | R-1 (regression in remote-tool matching: path prefix and wrapper options; D01–D05, D09), R-2 (rm target taken only from rm's own operands, `find / -exec rm` denied; D06, D07), R-3 (documented known false positive; D08) |
