# Prompt 02 — Independent security review (Claude Code framework)

- **Reviewer:** security-engineer (independent review, governance rule 9)
- **Commit reviewed:** `e8e9d38` on `prompt/02-claude-code-framework`, diff `main...HEAD`
- **Date:** 2026-11-26
- **Scope:** `.claude/hooks/{guard-bash,guard-files,format-php}.sh`, `.claude/settings.json`, `.mcp.json`, `config/boost.php`, `composer.json`/`composer.lock`, `tests/hooks/{run.sh,fixtures.json}`, `Makefile`, open question Q-092.
- **Requirements / sections:** Prompt 02 §10 (security requirements) and §12 (automated tests); OPS-05 (§33.2, §33.3: foundations unchanged without written decision); SEC-01 (§18.5: no secrets exposed); LIV-01 / INF-01 (D-54: Jitsi only on a separate server); D-21 (tenant deletion two-person workflow); CLAUDE.md non-negotiable 8 (deployment authorization record).
- **Method:** I read every changed file. I ran `tests/hooks/run.sh` on the host. I probed each hook with about 160 crafted inputs: bypass attempts and false-positive candidates. I read the Laravel Boost v2.10.4 sources for the remaining MCP tools and the provider's gating. I ran `composer audit` in the dev app container and Gitleaks over `main..HEAD`. No application file was modified.

## Verdict: **APPROVE WITH CHANGES**

The framework is sound. The hooks fail closed: malformed input and a missing jq both exit 2, and `onFailure: block` is set as well. Decisions use the documented `hookSpecificOutput` format. Secret-content checks run before any `ask`, so an `ask` can never mask a secret write. Boost is dev-only with its write-capable tools excluded. All 48 fixtures pass, including the 14 required ones. Two findings are **Blocking** because they defeat a §10 control through realistic, non-adversarial agent behaviour. Both are small regex/logic changes. Merge once B-1 and B-2 are fixed and have regression fixtures. The Should-fix items can be tracked to closure in Prompt 03.

## Evidence

| Check | Result |
|---|---|
| `tests/hooks/run.sh` (host, jq 1.7) | **48 passed, 0 failed; required 14/14** (B01–B09, F01–F05 all present and flagged `required: true`) |
| `composer audit` (dev app container) | No security vulnerability advisories found |
| Gitleaks (`git main..HEAD`, redacted) | 1 commit scanned, no leaks found |
| `composer.json` | `laravel/boost ^2.10` is in **require-dev** (locked v2.10.4) ✔ |
| `.mcp.json` | One stdio server, `docker exec -i sms20-app-1 php artisan boost:mcp`, `env: {}`. No secrets, no remote host ✔ |
| Boost tools present in vendor | BrowserLogs, DatabaseConnections, DatabaseQuery, DatabaseSchema, GetAbsoluteUrl, LastError, ReadLogEntries, SearchDocs, **Tinker (excluded)**, **RecordRule (excluded)**. This matches the ADR 0002 list ✔ |
| Test stack | `compose.test.yaml` sets `BOOST_ENABLED: "false"`, and Boost's `shouldRun()` also returns false under unit tests ✔ |

---

## Blocking

### B-1 Any git global option before the subcommand bypasses every git rule (force-push deny, push ask, reset/clean ask)
- **Where:** `.claude/hooks/guard-bash.sh:30`, `:32`, `:59`, `:61`. All of them match `git[[:space:]]+push…` and so need the subcommand immediately after `git`. `.claude/settings.json:15-16,28` (`Bash(git push --force *)`, `Bash(git push *)`) have the same shape.
- **Scenario:** Agents in this environment are told to use absolute paths because cwd resets between calls, so `git -C /home/…/sms2.0 <cmd>` is their *normal* form. Verified results:
  - `git -C /home/afrolandtech/projects/sms2.0 push --force origin main` gives **none** (no deny, no ask)
  - `git -C … push origin main` gives **none** (the "confirm push target" ask is skipped)
  - `git -C … reset --hard HEAD~3` and `git -C … clean -fdx` give **none**
  - `git --no-pager -c color.ui=never push -f` gives **none**

  This is the §10 "no destructive git commands" control. The settings rules do not catch these forms either, so no layer prompts the human.
- **Fix:** Allow git global options between `git` and the subcommand in every git rule, for example a shared prefix:
  `GIT='git([[:space:]]+(-C|-c|--git-dir|--work-tree|--namespace)([[:space:]]+|=)[^[:space:]]+|[[:space:]]+--?[a-z][a-z-]*)*[[:space:]]+'`
  and then `m "${GIT}push…"`, `m "${GIT}(reset[[:space:]]+--hard|clean…)"`. I tested this prefix: it matches all four bypass strings above and still matches plain `git push --force`. Add fixtures for `git -C <abs> push --force` (deny), `git -C <abs> push` (ask) and `git -C <abs> reset --hard` (ask).

### B-2 The agent can create its own deployment authorization record through Bash, which turns the production/remote deny into a misleading ask
- **Where:** `.claude/hooks/guard-bash.sh:48-54` (the gate is `compgen -G "$AUTH_DIR/*AUTHORIZED*.md"`, i.e. *any file exists*). `.claude/hooks/guard-files.sh:21` and `settings.json:14` protect only the Edit/Write tools.
- **Scenario:** `touch docs/decisions/deployments/AUTHORIZED.md` or `echo x > docs/decisions/deployments/2026-12-01-AUTHORIZED-x.md` gives **none** (allowed). The next `ssh deploy@host …` then gets `ask` with the text "An authorization record exists in docs/decisions/deployments/". That text tells the human an authorization exists when the agent itself fabricated it. An agent trying to "unblock" itself is a plausible failure mode, not only an attack. This undermines CLAUDE.md non-negotiable 8 and governance rule 7, which say the records are "written by AfroLandTech, never by the agent".
- **Fix (both parts):**
  1. In guard-bash, **deny** any command that references `docs/decisions/deployments` together with a write form (`>`, `>>`, `tee`, `touch`, `cp`, `mv`, `ln`, `install`, `sed -i`, `git checkout|restore … --`, `rm`). The simplest version denies every reference except a read-only allow-list (`ls`, `cat`, `git log|show|diff|status`).
  2. Strengthen the gate so it counts only records that are **tracked and committed** and have no working-tree changes. For example, require `git -C "$PROJECT" ls-files --error-unmatch -- "$f"` and an empty `git -C "$PROJECT" status --porcelain -- "$f"` for at least one matching file. An untracked or locally modified file must not count. Change the ask text to name the matching file so the human can check it.
  3. Add fixtures: Bash write into `docs/decisions/deployments/` gives deny; an untracked AUTHORIZED file followed by `ssh` gives deny.

---

## Should-fix

### S-1 Secret-read guard has realistic gaps (§18.5, SEC-01; Prompt 02 §10 "no reading of .env or secrets")
- **Where:** `guard-bash.sh:34-41`, `settings.json:5-9`.
- **Verified allowed (none):**
  - `cat docker/secrets/*` and `grep -r PASSWORD docker/secrets`. Line 38 needs a literal `…/*.txt`.
  - `ls docker/secrets/x.txt && cat docker/secrets/x.txt`. The `ls|test` exemption on line 38 is anchored at the start of the *whole* command, so any compound command that begins with `ls` is exempt.
  - `docker compose exec mysql cat /run/secrets/mysql_root_password`. The secrets are mounted at `/run/secrets` inside the MySQL container.
  - `docker compose exec app php artisan config:show database` / `config:show app` (prints DB password / APP_KEY loaded from `.env`), `php artisan tinker --execute=…`. These run arbitrary PHP through Bash, which makes the Boost Tinker exclusion moot as a security boundary.
  - `python3 -c "open('.env')…"`, `php -r "file_get_contents('.env')"`, `paste .env`, `xargs -a .env`, `cat .e''nv`, `cat .en?`.
  - `.env.testing`, `.env.dev` (not in the variant list). Bare `export` (dumps the environment; only `export -p` is matched).
  - **Read tool:** `settings.json` denies only `./.env`, `./.env.production`, `./.env.staging`, `./.env.local`. The Read tool has no hook, so `Read(.env.backup|.env.prod|.env.bak|.env.testing)` and nested paths are unprotected. One example is `planning/tool-assessment/docker-reference/docker/secrets/*.txt`, which `.gitignore` confirms exists as a pattern and which `Read(./docker/secrets/**)` does not cover.
- **Fix:**
  - In guard-bash, deny `.env` (and the `.env.*` variants other than `*.example`) as a path argument for **any** program. Match it when preceded by start/space/quote/`/`/`<`/`=`, rather than keying on a verb list. Exempt a command only when it is a single `ls`/`test -e|-f`/`[ -f` with no `;&|`.
  - Deny every reference to `docker/secrets` or `/run/secrets` unless the whole command is a single `ls`.
  - Deny `artisan (config:show|tinker|env:decrypt)` in Bash, or set them to ask.
  - Add bare `export` and `declare -p`.
  - In settings, add `Read(./.env.*)` together with `Read(./**/.env)`, `Read(./**/docker/secrets/**)`, `Read(//run/secrets/**)`. If `.env.example` must stay readable, list the variants explicitly instead of the wildcard.
  - Add a fixture for each of the above.

### S-2 Remote/production detection misses common forms and produces false positives (Prompt 02 §10; D-05)
- **Where:** `guard-bash.sh:48`.
- **Missed (none):** `DOCKER_HOST=ssh://root@host docker ps`, `docker -H ssh://… ps`, `docker context use prod`, `mosh host`, `php artisan migrate --env production` (space form), `APP_ENV=production php artisan …`, `gh workflow run deploy.yml`, `kubectl …`.
- **False positives (deny):** `rsync -a vendor/ /tmp/vendor-backup/` (local rsync), `git commit -m "chore: set up ssh deploy notes"`, and any commit or grep whose text contains ` ssh ` or `--env=production-like`.
- **Fix:** Match `ssh|scp|sftp|mosh` only in command position: `(^|[;&|(]|&&|\|\|)[[:space:]]*(sudo[[:space:]]+)?(command[[:space:]]+)?([^[:space:]]*/)?(ssh|scp|sftp|mosh)([[:space:]]|$)`. Match `rsync` only when an argument has a `host:` form (`[^[:space:]/]+:[^[:space:]]*`). Add `DOCKER_HOST=|docker[^|;&]*[[:space:]](-H|--host|--context)[[:space:]=]|docker[[:space:]]+context[[:space:]]+use`, `--env[[:space:]=]+prod`, `APP_ENV=prod`, `gh[[:space:]]+workflow[[:space:]]+run`, `kubectl`. Add fixtures, including negative ones for local rsync and commit messages.

### S-3 The test-stack exemption for destructive DB commands applies to the whole compound command and trusts `--env=testing`
- **Where:** `guard-bash.sh:57`.
- **Scenarios:**
  - `php artisan migrate:fresh --env=testing && php artisan migrate:fresh` gives none. `php artisan migrate:fresh # compose.test.yaml` gives none (the exemption can sit in a comment).
  - `docker compose -f compose.yaml -f compose.dev.yaml exec app php artisan migrate:fresh --env=testing` gives none. There is **no `.env.testing`** in the repository. Laravel loads `.env.{env}` only when that file exists and otherwise falls back to `.env`, so this command **wipes the dev databases** without a prompt.
  - `migrate:rollback`, `tenants:migrate-fresh` and similar names, plus `docker compose exec mysql sh -c 'rm -rf /var/lib/mysql/*'`, are not covered.
- **Fix:** Evaluate the exemption per command segment (split on `;`, `&&`, `||`, `|`). Exempt a segment only when it actually runs through the test stack: it contains `-f compose.test.yaml` and no `compose.dev.yaml`, or it is `make test`. Drop `--env=testing` as an exemption. Add `migrate:rollback` and a broader `tenants?:[a-z:-]*(fresh|wipe|delete|purge|drop)`. Add `/var/lib/mysql` to the deny set.

### S-4 Destructive git and filesystem commands not covered (§10 "no destructive Docker, DB or git commands")
- **Where:** `guard-bash.sh:23`, `:30`, `:59`.
- **Missed (none):**
  - `git push --mirror` only gets ask, yet it implies force for every ref, so it should be denied.
  - `git checkout -- .`, `git restore .`, `git stash drop|clear`, `git update-ref -d`, `git reflog expire`, `git gc --prune=now`.
  - `rm --recursive --force /`, `rm -rf ${HOME}`, `rm -rf /home`, `rm -rf ../*`, `rm -rf "$CLAUDE_PROJECT_DIR"`, `rm -rf /home/afrolandtech/projects/sms2.0` (absolute project root), `rm -rf .git`, `find . -delete`.
- **Fix:** Deny `push --mirror`. Set the listed git commands to ask. Extend the rm rule: accept long options (`--recursive`, `--force`), `${HOME}`, a single top-level directory (`/[^/[:space:]]+/?`), `../*`, `.git`, `$CLAUDE_PROJECT_DIR`, and the literal `$PROJECT` path (interpolate it into the pattern after escaping). Ask on `find … -delete` at `.` or the project root.

### S-5 Governance and safety-control files can be edited without confirmation (OPS-05, §33.2)
- **Where:** `guard-files.sh:29-32`, `settings.json:23-32`.
- **Scenario:** Edits to `CLAUDE.md`, `.claude/rules/**`, `.claude/agents/**`, `.claude/commands/**`, `.claude/skills/**`, `tests/hooks/**` (the hook test suite and fixtures) and `config/boost.php` all give none. Removing `Tinker::class` from `config/boost.php` re-enables arbitrary-PHP MCP. The `settings.json` deny on `mcp__laravel-boost__tinker` remains as a second layer, but both control files should be gated. Weakening `fixtures.json` breaks the AC2 evidence chain. Also, Bash edits (`sed -i`) of `tests/Acceptance/**` and `docs/architecture/**` have no hook coverage. For the architecture document, the SHA-256 check in `planning/verify_programme.py` is a detective compensating control.
- **Fix:** Add `ask` for the paths above in guard-files and in `settings.json`. In guard-bash, add `ask` (or `deny` for `docs/architecture`) on write forms that target `docs/architecture/`, `tests/Acceptance/`, `.claude/` and `config/boost.php`.

### S-6 Boost's enable default is permissive outside development
- **Where:** `config/boost.php:17` (`env('BOOST_ENABLED', true)`). In vendor, `BoostServiceProvider::shouldRun()` enables Boost when `APP_ENV=local` **or** `app.debug === true`.
- **Scenario:** Today Boost is absent in production because of `--no-dev`. If a staging or demo host is ever built with dev dependencies and `APP_DEBUG=true` (a common misconfiguration), Boost registers the **unauthenticated, CSRF-exempt** `POST /_boost/browser-logs`. That endpoint writes arbitrary attacker-supplied text to `storage/logs/browser.log` (log injection and disk fill). Boost also injects its script into every `web` response and exposes the MCP server.
- **Fix:** Default to `false` and enable Boost only through `.env.example`'s development block (`BOOST_ENABLED=true`). Alternatively, set `'enabled' => env('BOOST_ENABLED', false) && env('APP_ENV') === 'local'`. Add to the Prompt 43 / `/deploy-readiness` checklist: `vendor/laravel/boost` absent and `/_boost/browser-logs` returns 404 in production builds.

### S-7 The Jitsi rule is both too broad (Q-092) and incomplete (D-54, LIV-01)
- **Where:** `guard-bash.sh:44-45`, `guard-files.sh` (no content rule).
- **Gap:** A Jitsi service added to `compose.yaml` with the Edit tool gives none. A later `docker compose up -d` never contains the word "jitsi", so the command rule never fires. `podman run jitsi/web` also gives none. The rule controls the *text of commands*, not the configuration that actually runs containers.
- **False positives:** `grep -i jitsi compose.yaml` is denied, which is exactly the "No Jitsi services in this repo" check from the docker-compose-containers skill. So are `grep -rn jitsi composer.lock` ("compose" matches inside "composer"), `grep -rn jitsi docs | grep compose`, and `echo "…Jitsi…compose…"`.
- **Fix:** See the Q-092 recommendation below. Also add a guard-files content rule that denies `image:[[:space:]]*["']?([a-z0-9.-]+/)?jitsi/` and `^FROM[[:space:]]+([a-z0-9.-]+/)?jitsi/` in `compose*.y*ml` and `Dockerfile*`. Add a static check to `make verify` and to CI from Prompt 03 that fails if any compose file or Dockerfile references a `jitsi/` image.

### S-8 Fixtures cover only the canonical strings
- **Where:** `tests/hooks/fixtures.json`.
- The 14 required fixtures are present and meaningful: each §10 bullet has at least one deny/ask fixture, and fail-closed behaviour has X01–X04. They test only the literal forms, though, and every bypass in B-1, B-2 and S-1…S-7 passes the current suite. There are no false-positive regression fixtures for the known obstructive cases.
- **Fix:** Add one fixture per bypass found here, with the expected post-fix decision, plus "none" fixtures for: `grep -i jitsi compose.yaml`, `git commit -m "… ssh …"`, local `rsync`, `grep -rn "\.env" config/`, and `php artisan env`.

---

## Nits

- **N-1 Other false positives (obstructive, low risk).** `php artisan env` (prints the environment name only) is denied by the env-dump rule on line 40. So is any pipeline that ends in a bare `env` token, e.g. `ls -a | grep -i env;`. `grep -rn "\.env" config/` is denied, and so is `test -e .env.backup` inside a larger command. `git log --grep="drop database"` is denied. The S-1 and S-2 fixes remove most of these. `cp .env.example .env` is denied, which is acceptable because `make init` owns that step.
- **N-2 Settings rules are narrower than the hooks.** `Bash(docker compose down -v*)` does not match the Makefile form `docker compose -f … down -v`, and `Write(./docs/architecture/**)` duplicates the Edit rule (Edit rules already cover all file-editing tools). The hooks are the effective layer here, so record that in the framework guide rather than relying on these rules.
- **N-3 `format-php.sh:16`.** Pass `-- "$REL"` so that a file name starting with `-` cannot be parsed as a Pint option. Reject `REL` that contains `..`.
- **N-4 `.mcp.json:5` / `format-php.sh:15-16`.** `docker exec` honours `DOCKER_HOST`/`DOCKER_CONTEXT` from the user's shell. If a developer has a remote context active, the MCP server and Pint would run against that daemon. Consider `"command": "env"` with args `["-u","DOCKER_HOST","docker","--context","default","exec",…]`. The same applies to the hook.
- **N-5 Skip detection (`guard-files.sh:34`).** It misses Pest `->skipOnCi()`, `->skipLocally()`, `->skipOnWindows()`, `-> skip(` (with a space) and Playwright `test.describe.skip(`. Extend it to `->[[:space:]]*skip[A-Za-z]*\(` and `\.skip\(`.
- **N-6 Secret-content patterns (`guard-files.sh:25`).** Laravel `APP_KEY=base64:…`, generic `*_PASSWORD=<non-empty>` in non-example files, and JWT/Slack webhook URLs are not covered. Keep the pattern list short and rely on Gitleaks in `make test`/CI (Prompt 03), which this branch does not yet wire in.
- **N-7 Boost data exposure (privacy).** `database-query` is genuinely read-only: a lexical filter plus a `SET TRANSACTION READ ONLY` transaction that is always rolled back, rejecting `INTO`, stacked statements and `/*! */`. It runs as the least-privilege `alt_app` user (ADR 0002). `last-error` drops the log context (`'context' => []`) and truncates to 500 characters. `read-log-entries` returns raw log text. None of these tools gives the agent more than Bash already gives (`cat storage/logs/*.log`, `docker compose exec mysql …`), so **no further tool exclusions are needed**. The real control is data: the dev database and logs must hold synthetic data only. No real learner, health/welfare or payroll data may be imported into development (§9.10.4, §18). State this explicitly in ADR 0002 and in the privacy notes. `search-docs` sends only the query text and package major versions to `boost.laravel.com`; the ADR already says never to put school data in a query.
- **N-8 `set -u` interaction.** Under `set -u` an unset variable exits with status 1, not 2 (the ERR trap does not fire), so fail-closed relies on `onFailure: block`. That is acceptable because it is set. For self-containment, consider `trap … EXIT` checking `$?`, or `set -E`.

---

## Q-092 recommendation (not implemented; needs AfroLandTech approval)

Replace `m 'jitsi' && m 'compose|docker[[:space:]]+run'` with a single pattern. It denies only when one command segment (no `|`, `;` or `&` in between) both refers to Jitsi and performs a container-starting action:

```
(docker|podman|nerdctl)([[:space:]]+[^|;&[:space:]]+)*[[:space:]]+(run|create|pull|start)[[:space:]][^|;&]*jitsi
|compose[^|;&]*jitsi[^|;&]*[[:space:]](up|run|create|start|pull)([[:space:]]|$)
|compose[^|;&]*[[:space:]](up|run|create|start|pull)[[:space:]][^|;&]*jitsi
```

I tested this pattern offline (scratch script, not applied):
- **Still denied:** `docker run -d --name meet jitsi/web:stable`, `docker pull jitsi/jvb:stable`, `podman run jitsi/web`, `docker compose -f jitsi.yaml up -d`, `docker compose -f docker-jitsi-meet/docker-compose.yml up -d`, `docker compose run --rm jitsi-web`, `docker compose up -d jitsi`, `docker-compose -f jitsi/docker-compose.yml up`.
- **Now allowed:** `grep -i jitsi compose.yaml`, `grep -rn jitsi docs | grep compose`, `grep -rn jitsi composer.lock`, `echo "Jitsi … compose …"`, `docker compose … config --services | grep -i jitsi`.

The narrower command pattern is safe **only together with** the S-7 content rule and the static check. Those controls stop Jitsi images from entering compose files at all, which the current command-text rule never did. On its own, narrowing removes no meaningful protection, because the current rule is already bypassed by editing `compose.yaml`.

---

## Closure tracking

| ID | Severity | Owner (suggested) | Closes when |
|---|---|---|---|
| B-1 | Blocking | devops-engineer | git global-option prefix applied to all git rules, with fixtures |
| B-2 | Blocking | devops-engineer | Bash writes to `docs/decisions/deployments/` denied; gate requires a tracked, committed record; fixtures |
| S-1…S-8 | Should-fix | devops-engineer | Fix plus fixture each; tracked into Prompt 03 if not done in 02 |
| N-1…N-8 | Nit | devops-engineer / chief-architect (N-7 ADR text) | At the team's discretion |
| Q-092 | Decision | AfroLandTech | Approve or reject the narrower pattern together with S-7 |

No HIGH/CRITICAL issue was found in Boost's own tools or the dependency set (composer audit and Gitleaks are clean).

---

## Re-verification 2026-11-26 (commit `e8d2e98`)

**Scope:** (1) B-1 and B-2 against the current `.claude/hooks`; (2) the Q-092 pattern, the guard-files Jitsi content rule and `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`; (3) Should-fix items still open and **not** listed as fixed or carried in `docs/decisions/2026-11-26-prompt-02-decisions.md`.

**Evidence:**
- `tests/hooks/run.sh`: **107 passed, 0 failed; required 14/14**.
- `php artisan test --filter=NoLiveMediaContainers` in the dev app container: 1 passed (2 assertions).
- I re-ran all of the original probe batches, plus new probes against the real project path and against a scratch git repository for the authorization gate.

### Updated verdict: **APPROVE**. Both Blocking findings are closed. The open items below are Should-fix/Nit and do not block merge, but they need an owner.

### (1) Blocking findings

| ID | Status | Evidence |
|---|---|---|
| B-1 | **Closed** | A `GIT` prefix that allows global options is used by every git rule (`guard-bash.sh:27`, `:43-45`, `:92-94`). Results: `git -C <abs> push --force origin main`, `git --no-pager -c color.ui=never push -f`, `git --git-dir=… push --force` and `git -C … push --mirror` are denied. `git -C … push`, `git -c … push`, `reset --hard`, `clean -fdx` and `branch -D` get ask. `git -C … filter-branch` is denied. `git -C … status` and `log` are unaffected. |
| B-2 | **Closed** | Bash writes into `docs/decisions/deployments` are denied (`guard-bash.sh:29,47-48`); this covers `touch`, `>`, `>file`, `cp`, heredoc, `cd … && touch` and a `python3 open(...,'w')` compound. guard-files denies the whole folder (`:21`), and `settings.json` denies `Edit(./docs/decisions/deployments/**)`. The gate (`guard-bash.sh:73-78`) was tested in a scratch git repository: an untracked record gives deny, staged but not committed gives deny, **committed gives ask (naming the file)**, committed then modified gives deny, a committed record plus an extra untracked file gives deny, and a folder that is not a git repository gives deny. |

**Residual (Nit, accepted as defence in depth):** a two-step chain still works. The agent writes a record by a route the hook misses, then runs a separate `git add -A && git commit` (allowed). The gate then counts the record. The ask names the file, so the human can see it. A future hardening would make the gate ignore records whose last commit carries the agent's `Co-Authored-By` trailer, or require a signed commit.

### (2) Q-092 / D-54 controls

- **Bash pattern** (`guard-bash.sh:67`): identical to the pattern recommended above. All 8 launch cases are still denied, and the 6 read-only cases (`grep -i jitsi compose.yaml`, etc.) are now allowed. **Matches.**
- **guard-files content rule** (`guard-files.sh:29-31`): denies an `image:` key or a `FROM` line (flags allowed) that names a Jitsi image, in *any* written file. This is stricter than recommended, because it is not limited to compose files or Dockerfiles. Side effect: documentation that quotes such a line is also denied. The rule blocked this re-verification note's first draft for exactly that reason, which is acceptable. **Matches (stricter).**
- **Static test:** scans root `compose*.y*ml` / `docker-compose*.y*ml` and every Dockerfile/YAML file under `docker/`, and asserts that no file is empty and no file references a Jitsi image. **Matches.** Nit: it does not scan `planning/tool-assessment/docker-reference/` (reference compose files, not run by `make`), and it cannot see an image named through a variable (for example an `image:` value of `${X}`). Both are acceptable for Phase 0.
- Q-092 is recorded as answered in `docs/decisions/open-questions.md`, and in the decisions record (row 1).

### (3) Should-fix items still open and NOT listed as fixed or carried

The decisions record carries only N-2 (P02-F5), N-4 (P02-F4) and N-6 (P02-F3). S-2, S-3, S-6, S-7 and S-8 are fixed: Boost defaults to off, only `compose.dev.yaml` turns it on, and the browser-log watcher is off. N-3 and N-5 are fixed, and N-7 is covered by ADR 0002 (decision 2). These residuals are neither fixed nor carried:

| ID | Residual (verified on `e8d2e98`) | Suggested action |
|---|---|---|
| S-5 (shell half) | Bash edits to safety controls get **no prompt**: `sed -i '/deny/d' .claude/hooks/guard-bash.sh`, `sed -i 's/ask/allow/' .claude/settings.json`, `echo '{}' > .claude/settings.local.json`, `sed -i … config/boost.php` (re-enabling Tinker), `sed -i … CLAUDE.md`. The editor tools ask for these files, so the agent can weaken its own guard simply by switching tools. This is the most important open item. | Add `m '(\.claude/|CLAUDE\.md|config/boost\.php|tests/hooks/)' && m "$WRITES" && decide ask …` (same shape as line 96), plus fixtures. Fix now, or add it as P02-F8. |
| S-1 (residual) | `grep -r PASSWORD docker/secrets` (no trailing slash) gives none: line 57 needs `docker/secrets/`. `xargs -a .env`, `paste .env`, `look x .env` and `.env.dev` give none. The Read tool deny list gained only `./.env.testing`; `.env.backup`, `.env.bak`, `.env.prod`, nested `**/.env` and `**/docker/secrets/**` are still readable through Read. | Make line 57 match `docker/secrets` followed by `/`, whitespace, a quote or end of input, as well as `/run/secrets`. Extend the Read denies. Add fixtures. Fix now, or record as P02-F9. |
| S-4 (residual) | `rm -rf /home`, `rm -rf ../*`, `rm -rf "$CLAUDE_PROJECT_DIR"` (the literal variable) and `docker compose exec mysql sh -c 'rm -rf /var/lib/mysql/*'` give none. The absolute project path and `.git` are now denied. | Add a top-level-directory target, `../*`, the `CLAUDE_PROJECT_DIR` variable forms and `/var/lib/mysql`. Defence in depth; carry if not fixed now. |
| N-1 (residual) | False positives remain: `php artisan env` and `grep -rn "\.env" config/` are denied. | Nit; carry. |
| N-8 | `set -u` exits with status 1, not 2. | Nit; acceptable while `onFailure: block` is set. |

**Closure:** B-1 and B-2 are closed. I recommend recording S-5 (shell half), S-1 (residual) and S-4 (residual) in `docs/decisions/2026-11-26-prompt-02-decisions.md` as P02-F8…F10, or fixing them before merge, so that every finding is tracked to closure.
