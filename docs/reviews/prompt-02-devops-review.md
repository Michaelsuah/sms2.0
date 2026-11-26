# Prompt 02: DevOps / container review

- **Reviewer:** devops-container-engineer (independent review of the container and tooling side of Prompt 02)
- **Branch:** `prompt/02-claude-code-framework` @ `e8e9d38`, reviewed as `git diff main...HEAD`
- **Date:** 2026-11-26
- **Scope:** `Makefile`, `tests/hooks/run.sh`, `.claude/hooks/format-php.sh`, `.mcp.json`, `config/boost.php`, plus their interaction with `compose*.yaml`, `docker/php/Dockerfile` and `bin/verify-stack.sh`.
- **Architecture refs:** §18 (security), §27 "Ongoing", §33.2 (foundations), §9.6 / §19.2 (infrastructure, INF-01: dev tooling must not reach the production build), D-54 (no Jitsi here). Prompt 02 AC2 (hook suite) and AC4 (MCP decision).
- **Files changed by this review:** this report only.

## Verdict

**Changes requested. One blocking item.** The container and tooling design is sound. The formatter hook and the Boost MCP server behave correctly and safely against the running dev stack, and Boost stays out of the production image. However, the committed `config/boost.php` fails `pint --test`, so `make test` is red at `e8e9d38`. Once that is committed in its formatted form, this side can be approved, with the should-fix items tracked.

## Verification performed

| Check | Result |
|---|---|
| `tests/hooks/run.sh --live` (dev stack up) | **49 passed, 0 failed.** Required fixtures 14/14. L01 live format through `sms20-app-1` took 1 s. Total 6.4 s |
| `make verify` | **22 PASS, 2 FAIL.** Both failures pre-date this branch or depend on the branch (see S4). All S10 container-security checks pass: non-root, no-new-privileges, MySQL/Redis unpublished, 127.0.0.1-only ports, no docker.sock, secrets masked |
| `pint --test` on `HEAD:config/boost.php` (inside the app container, from stdin) | **FAIL:** `fully_qualified_strict_types`. This matches `docs/evidence/PROMPT_02/smoke/run-tests-1-failed.txt` |
| Boost MCP handshake: `initialize` + `tools/list` piped into `docker exec -i sms20-app-1 php artisan boost:mcp` | Server answers. Tools: browser-logs, database-connections, database-query, database-schema, get-absolute-url, last-error, read-log-entries, search-docs. **Tinker and RecordRule are absent**, as intended. No `boost:mcp` process is left in the container after stdin closes |
| `docker inspect` on a missing container | Fails in 0.16 s with exit 1. Neither the hook nor MCP hangs when the stack is down |
| Docker CLI type | `/usr/bin/docker` is a **Linux ELF** client (Docker Desktop WSL integration, `/mnt/wsl/docker-desktop/cli-tools`). It is not `docker.exe` through interop, so `timeout`/SIGTERM and stdin EOF behave normally |
| Container identity | `sms20-app-1` runs as uid 1000 (`app`). Its mount source is `/home/afrolandtech/projects/sms2.0`, and the label `com.docker.compose.project.working_dir` has the same path |
| Production target | `docker/php/Dockerfile:36-38`: `prod` runs `composer install --no-dev`. `.dockerignore` excludes `vendor`. Composer's `post-autoload-dump` (`ComposerScripts::postAutoloadDump`) clears `bootstrap/cache/packages.php`/`services.php` before `package:discover`. Boost is therefore neither installed nor discovered in `prod`. In `config/boost.php`, the `::class` references compile without the class present |

## Findings

### Blocking

**B1. `config/boost.php` (committed) fails `pint --test`, so `make test` fails at HEAD.** `config/boost.php:35-36` at `e8e9d38` uses fully qualified `Laravel\Boost\Mcp\Tools\Tinker::class` / `RecordRule::class`, and Pint's `fully_qualified_strict_types` rule rejects that. The working tree already contains an uncommitted, Pint-formatted version (`use` imports). Some process outside this review reformatted it. Commit that version, rerun `make test` and store the green run in `docs/evidence/PROMPT_02/`. Root cause: the file was produced by an artisan/composer command run through Bash, not by Edit/Write, so the PostToolUse formatter never ran on it. That is expected, and `make test` is the real gate. Under rule 6 of the governance rules, AC2/close-out evidence must come from a green `make test`.

### Should-fix

**S1. Formatter and MCP target the container by fixed name but never check that it is *this* checkout.** `.claude/hooks/format-php.sh:5,15-16` and `.mcp.json:6`. The name is deterministic because `compose.yaml:3` sets `name: sms20`. Any second checkout, though (a `git worktree`, or a clone at another path, both of which agents commonly use), also yields `sms20-app-1`. Meanwhile `CLAUDE_PROJECT_DIR` points to the worktree. The hook then strips the worktree prefix and runs Pint on the **same relative path in the other tree that the container mounts**. That silently rewrites a file in a different checkout. `COMPOSE_PROJECT_NAME`/`-p` overrides break the name in the other direction (the hook then just reports "not running", which is safe). Recommended fix for the hook: before running `docker exec`, compare `docker inspect -f '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' sms20-app-1` with `$PROJECT` (and skip with a stderr message on mismatch). The check costs about 0.1 s. For `.mcp.json`, at minimum document the limitation in ADR 0002. A worktree's Boost would otherwise introspect the main checkout's code and database.

**S2. Stale bind mount after a Windows reboot is not detected by health checks, `make verify` or the hook.** This was observed this session: `restart: unless-stopped` (`compose.yaml:22`, and per service) restarts the containers when Docker Desktop starts, which can be before the WSL distro's filesystem is available. `/var/www/html` is then empty. The app health check (`compose.yaml:29`) only probes FPM on :9000, so the stack reports **healthy** with no code. Recommended mitigations, in order of value:
  1. `compose.dev.yaml`: set `restart: "no"` for the bind-mounted dev services (`app`, `queue`, `scheduler`, `vite`, and `web`, which mounts `./public`). Dev is always started through `make up`, so automatic restart adds nothing and causes this state. Keep `unless-stopped` in the base file for any future non-dev use.
  2. App health check: add a code-presence probe, e.g. `php -r 'exit(is_file("/var/www/html/artisan") && @fsockopen("127.0.0.1", 9000) ? 0 : 1);'`. Then `up --wait` and `make verify` AC1 fail instead of passing.
  3. `bin/verify-stack.sh`: add a first check, "bind mount is live", e.g. `dc exec -T app test -f artisan` together with a fresh host-side marker. Write a uniquely named file under `storage/framework/` on the host, `test -f` it in the container, then delete it. A mount that exists but has stopped propagating is caught as well. On failure, print `run: make down && make up`. (Today the only check that trips is `secrets_masked`, by accident.)
  4. `format-php.sh:15`: when the container is running but `artisan` is missing, say "stale mount, run make down && make up" instead of the generic "pint failed".
  5. Add a two-line note to the developer README/runbook.

**S3. Boost can run inside the test stack's web path. Disable it there before Prompt 03 adds Playwright.** Boost's `shouldRun()` (vendor `BoostServiceProvider.php:200-215`) is false under `runningUnitTests()`, so Pest is unaffected. It is true, though, for real HTTP requests whenever `app.debug` is true. The test stack bind-mounts the dev `.env` (`compose.test.yaml:5-10` overrides only APP_ENV and DB/Redis). If that `.env` has `APP_DEBUG=true`, Boost then injects its browser-logger `<script>` into every `web` HTML response (`browser_logs_watcher` true, `config/boost.php:49`). It also registers an unauthenticated `POST /_boost/browser-logs` that writes `storage/logs/browser.log`. That would contaminate Playwright DOM/CSP assertions and accessibility snapshots. Fix: add `BOOST_ENABLED: "false"` to `x-test-env` in `compose.test.yaml`. CI (Prompt 03) should set the same. This does not affect production, where Boost is not installed.

**S4. `make verify` is red on every feature branch and has been since Prompt 01, so it cannot serve as a gate.** `bin/verify-stack.sh:75` (`on_main`) requires the current branch to be `main`, so it fails on any feature branch. `bin/verify-stack.sh:99` (`preexisting_intact`) compares against the Prompt 00 baseline. Prompt 01 legitimately changed `planning/*` (the change exists on `main` already: `git diff fca470e main` touches `COVERAGE_MATRIX.md`, `PROMPT_05_*`), and Prompt 02 legitimately changes `.claude/hooks/*` and `.claude/settings.json`. Recommendation: turn AC7 into "a commit exists on `main`" (`git rev-parse --verify refs/heads/main`) without requiring HEAD to be on `main`. Restrict `preexisting_intact` to files that must never change (the architecture docx is already checked separately), or re-baseline per prompt through a reviewed manifest. A check that always fails trains people to ignore `make verify`.

**S5. Boost MCP gives the model cross-tenant read access to every local `alt_tenant_*` database and an outbound docs call. This needs a security-engineer decision, not a code change.** The `alt_app` user's grants cover `alt_central` and `alt_tenant_%` (verified by `make verify` S10). `database-query` (read-only transaction plus statement allowlist) and `database-connections` let the agent read any tenant schema while bypassing the tenant resolver. That is acceptable **only** while local databases hold synthetic demo data. Record in ADR 0002 that real school data must never be loaded into a dev database while Boost is enabled. Separately, `search-docs` sends queries and the installed package list to `https://boost.laravel.com` (vendor `SearchDocs.php:59`). No school data is sent, but the outbound call should be recorded in the ADR. Exclude the tool if AfroLandTech prefers no outbound calls.

### Nit

**N1. `Makefile:68`:** the hook suite runs on the host, which departs from governance rule 10 ("run commands inside Docker"). It is justified because the hooks themselves run on the host. Add a one-line comment saying so, so a later reviewer does not "fix" it. For CI (Prompt 03): GitHub `ubuntu-24.04` ships bash, coreutils `timeout`, docker and jq 1.7.x (`walk()` needs jq ≥ 1.6), so `make test` works unchanged. Note, though, that `check-init` (`Makefile:20-25`) requires `.env` and `docker/secrets/*.txt`. The CI job will have to run `make init` (generated throwaway secrets) first. This is not new in Prompt 02.

**N2. `Makefile:74-75` `test-hooks`:** `$(args)` is passed unquoted. That is fine for `args=--live`, the only option. Consider a dedicated `test-hooks-live` target, because `--live` writes and deletes a probe in `tests/hooks/` and needs the dev stack.

**N3. `tests/hooks/run.sh:41-48`:** decisions are asserted only by exit code and JSON. The fail-closed fixtures X03/X04 would also pass if the hook failed for an unrelated reason (e.g. `sed`/`awk` missing from the stripped PATH; `guard-bash.sh:35` uses both). Today the jq check at `guard-bash.sh:9` runs first, so the result is correct. Asserting that stderr mentions `jq` would make the fixture prove its intent.

**N4. `format-php.sh:11-12`:** the prefix check accepts `…/sms2.0/../x.php`. The resulting `REL=../x.php` resolves outside `/var/www/html` and simply fails, so it is harmless. A `realpath -m` normalisation before the check would make the intent exact. The `.cwd` fallback on `format-php.sh:9` is wrong if `cwd` is a subdirectory, but Claude Code always sets `CLAUDE_PROJECT_DIR` for hooks, so it is unreachable in practice.

**N5. `format-php.sh:15-16`:** timeouts (10 s + 45 s) fit inside the 60 s hook timeout in `.claude/settings.json`, and the hook always exits 0, which is correct. If `timeout` kills `docker exec`, Pint may keep running in the container briefly. That is harmless because it is the same file and the final write is atomic enough for a dev tree.

## Answers to the specific questions

- **`make test` running `tests/hooks/run.sh` first (WSL2 / CI):** Sound. It runs in about 6 s, and it needs no container except for `--live`. P02 uses a deliberately nonexistent container name, so the dev stack being up or down does not change results. It works on GitHub's ubuntu runner (N1). The only blocker is B1, which is unrelated to the hook runner.
- **`format-php.sh` targeting `sms20-app-1`:** Robust for the single-checkout case: fixed compose project name, fast failure when the container is down, never blocks. Ownership is correct. `docker exec` runs as image user `app` uid 1000 (built with `UID`/`GID` from the Makefile), which matches the host user, so reformatted files keep host ownership. Files outside the project dir and `vendor/` are skipped (`:11,13`). Files inside the bind mount but masked (`docker/secrets` tmpfs) are not PHP. Gaps: worktrees (S1) and a stale mount (S2.4). Correction to the brief: the CLI is a Linux client, not `docker.exe` through interop.
- **`.mcp.json` / Boost:** When the stack is down, `docker exec` fails immediately and Claude Code marks the server failed (reconnect with `/mcp` after `make up`). It cannot hang, and it cannot touch `sms20-test`, whose containers are named `sms20-test-*` and are ephemeral `run --rm`. Production: the `prod` target uses `--no-dev`, so Boost is not installed or discovered. The test stack needs S3. Data exposure needs S5.
- **Stale bind mount after reboot:** see S2. The primary recommendation is `restart: "no"` for the dev services in `compose.dev.yaml`, plus a code-presence health check and a live-mount check in `bin/verify-stack.sh`.

## Needs an AfroLandTech / security-engineer decision

1. S5: whether Boost may run `database-query` against local tenant databases (with the rule "synthetic data only"), and whether `search-docs` (outbound to boost.laravel.com) is allowed.
2. S2.1: whether dev containers should stop auto-restarting. This is a developer-experience trade-off; recommended "yes".
