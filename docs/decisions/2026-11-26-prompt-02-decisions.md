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
