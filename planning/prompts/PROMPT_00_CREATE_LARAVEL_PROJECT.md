# PROMPT 00 — Create the Laravel project `sms2.0` and the Docker development environment

## 1. Purpose
Create the real Laravel application named `sms2.0` inside the existing planning repository, along with a working Docker-based development and test environment, the baseline tooling and an initial passing test run. **Do not implement any school-management feature in this prompt.**

## 2. Architecture sections to review
§6 (Design principles), §9.5 (Local development environment), §9.6 and §19.2.2 (production workload placement, to keep parity), §30.1 (Confirmed frontend technology, D-06), §33.1 (Build first). Also read `planning/tool-assessment/DOCKER_ARCHITECTURE.md` and `planning/CLAUDE_CODE_TOOL_REGISTER.md`.

## 3. Implementation objectives
- A Laravel 13 project in the `sms2.0` folder that keeps the existing `planning/`, `docs/`, `.claude/` and `CLAUDE.md` intact.
- Docker Compose stacks (base, dev, test) running PHP-FPM, Nginx, MySQL 8.4 (central DB plus three demo tenant DBs), Redis, queue worker, scheduler, Vite and Mailpit.
- Frontend stack: Livewire 4, Tailwind and Vite, using the Alpine that ships with Livewire.
- Quality tooling: Pest, Pint and Larastan, with one smoke test passing.
- Git initialised, with a first commit.

## 4. Detailed tasks
1. **Environment check (WSL2 Ubuntu 24.04).** Record the output of `uname -a`, `lsb_release -a`, `docker version`, `docker compose version`, `git --version` and `node -v` (optional on the host). Confirm the repository sits on the Linux filesystem (for example `~/code/sms2.0`), not under `/mnt/c`. If it is under `/mnt/c`, stop and tell the user to move it, because performance suffers.
2. **Inspect the folder.** Note what already exists (`planning/`, `docs/architecture/*.docx`, `.claude/`, `CLAUDE.md`). Verify the architecture document's SHA-256 equals the value in `planning/architecture-review/SOURCE_DOCUMENT_VERIFICATION.md`.
3. **Version selection.**
   - Determine the current stable Laravel 13.x and the PHP versions it supports. Check `https://laravel.com/docs/13.x/releases` or run `composer show laravel/framework --all` in a composer container.
   - Choose PHP 8.4 unless 8.4 is unsupported; the minimum is 8.3.
   - Choose the current Livewire 4.x that supports Laravel 13.
   - Record the choices in `docs/adr/0001-runtime-versions.md` (an implementation recommendation).
4. **Create the Laravel app without disturbing the existing files.**
   ```bash
   docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 \
     create-project laravel/laravel _laravel_tmp "^13.0" --prefer-dist
   rsync -a --ignore-existing _laravel_tmp/ ./ && rm -rf _laravel_tmp
   ```
   - Merge `.gitignore` entries by hand. Ignore `.env`, `docker/secrets/*.txt`, `/vendor`, `/node_modules` and `/storage/*.key`.
   - Set `APP_NAME="AfroLandTech SMS 2.0"` in `.env.example`.
5. **Docker.**
   - Copy `planning/tool-assessment/docker-reference/` files (`compose.yaml`, `compose.dev.yaml`, `compose.test.yaml`, `docker/**`) to the root and adapt them.
   - Pin every image tag (no `latest`).
   - Create `docker/secrets/mysql_root_password.txt` locally from the `.example` with a random value. It is git-ignored.
   - Create a least-privilege app DB user through an init SQL script. It gets privileges on `alt_central` and `alt_tenant_%` only, and its password comes from a secret file.
   - Remove the `tiles` service reference from the nginx config until Prompt 14, or keep the `maps` profile disabled. Nginx must start without the tiles host. Replace the static `proxy_pass` with a variable or a separate include enabled in Prompt 14.
6. **Makefile.** Targets: `up`, `down`, `build`, `ps`, `logs`, `shell`, `artisan cmd=`, `composer cmd=`, `npm cmd=`, `migrate`, `test`, `e2e` (placeholder target that prints "added in Prompt 03"), `fresh-dev` (only on local databases, with a confirmation prompt).
7. **Environment configuration.**
   - In `.env.example`, configure the `mysql` connection for the central DB (`DB_DATABASE=alt_central`), Redis for cache, queue and session, Mailpit SMTP, `APP_TIMEZONE=UTC` and the display timezone `Africa/Monrovia` as `APP_DISPLAY_TIMEZONE`.
   - Don't add the tenant connection logic yet (that is Prompt 05).
8. **Frontend.**
   - `composer require livewire/livewire:^4`.
   - Verify that Tailwind and Vite from the skeleton build.
   - Make sure **no separate `alpinejs` npm package** is installed.
   - Add a placeholder welcome page titled "AfroLandTech SMS 2.0 — development".
   - Add `npm run build` to the Makefile.
9. **Quality tools.**
   - Install Pest with `pestphp/pest` and `pestphp/pest-plugin-laravel`, migrate the default tests, and add `pestphp/pest-plugin-arch`.
   - Install Larastan at level 5 with a `phpstan.neon`.
   - Use Pint with a `pint.json` (Laravel preset).
10. **Health endpoint.** Laravel's `/up` route works through Nginx at `http://127.0.0.1:8080/up`.
11. **Baseline structure** (empty folders with `.gitkeep`): `app/Modules/`, `app/Support/`, `database/migrations/central/`, `database/migrations/tenant/`, `tests/Acceptance/`, `tests/Fixtures/golden/`, `tests/e2e/`, `tests/load/`, `docs/adr/`, `docs/evidence/`, `docs/decisions/`, `docs/runbooks/`, `docs/modules/`, `infra/`.
12. **Git.** Run `git init` if needed, set the default branch to `main`, make the first commit `chore: Laravel 13 project sms2.0 with Docker dev environment (Prompt 00)`. Don't push unless the user provides a remote.
13. **Start and verify.**
    - `make up`, then confirm every service is healthy.
    - `make migrate` against the central DB.
    - Open `/up` and the welcome page.
    - Send a test email to Mailpit.
    - Dispatch a dummy job and see it processed by the queue worker.
    - Confirm `php artisan schedule:list` runs in the scheduler container.
14. **Initial tests.** Run `make test`: Pint `--test`, PHPStan and Pest must all be green.

## 5. Required Claude Code agents
devops-container-engineer (lead), laravel-backend-engineer, code-reviewer.

## 6. Required skills
docker-compose-containers, laravel-module-development, pest-testing, ci-cd-pipeline (for the Makefile conventions).

## 7. Required external tools
Docker Desktop with WSL2 integration (or Docker Engine in WSL2), Docker Compose v2, Git, the composer:2 container, a node:22 container, a mysql:8.4 image, redis:7.4 and mailpit.

## 8. Expected files and deliverables
Laravel skeleton; `compose.yaml`, `compose.dev.yaml`, `compose.test.yaml`; `docker/php/Dockerfile`, `docker/nginx/default.conf`, `docker/mysql/*.sql`; `Makefile`; `.env.example`; `phpstan.neon`; `pint.json`; Pest config; `docs/adr/0001-runtime-versions.md`; `docs/evidence/PROMPT_00/` (environment output, `docker compose ps`, test output, screenshots of `/up` and Mailpit); `README.md` with quick start; `CHANGELOG.md`.

## 9. Database changes
Only Laravel's default central migrations (users, cache, jobs) on `alt_central`. Local init script creates `alt_tenant_demo1`, `alt_tenant_demo2` and `alt_tenant_demo3` (empty) plus `alt_central_testing` (§9.5). Prompt 04/05 will move the default `users` table into the proper domain design. Note that in the ADR.

## 10. Security requirements
No secrets committed. MySQL and Redis are not published beyond `127.0.0.1`. Non-root containers with `no-new-privileges`. No Docker socket mounts. `APP_DEBUG=true` only in local `.env`. `.env.example` contains no real values.

## 11. Tenant isolation requirements
None implemented yet. The environment must already provide separate tenant databases so that Prompt 05 can test isolation.

## 12. Automated tests
Pest smoke tests:
- `/up` returns 200.
- The central DB connection works.
- Each demo tenant DB exists (query `information_schema`).
- Redis ping.
- A queued job runs (test with the `sync` driver plus one integration test against Redis in the test stack).

Arch test: no `dd`, `dump` or `ray` in `app/`.

## 13. Manual verification
Open `http://127.0.0.1:8080` and the Mailpit UI. Run `docker compose ps` and confirm every service is healthy. Confirm the architecture document checksum is unchanged.

## 14. Acceptance criteria
- AC1: `make up` from a clean clone (after creating the secret file) brings every service to healthy.
- AC2: `/up` returns 200 through Nginx; the welcome page loads with Vite assets built.
- AC3: `make test` is green (Pint, PHPStan level 5, Pest).
- AC4: Livewire 4 is installed; no standalone `alpinejs`, Bootstrap or jQuery dependency.
- AC5: Central and three tenant databases exist locally.
- AC6: `planning/`, `.claude/`, `CLAUDE.md` and `docs/architecture/` are intact, and the document checksum matches.
- AC7: The first commit exists on `main`.

## 15. Dependencies on previous prompts
None (first prompt).

## 16. Conditions before proceeding
Windows with WSL2 Ubuntu 24.04 and Docker available. The user has placed this planning package at the intended path.

## 17. Documentation updates
`README.md` (quick start, Make targets), `docs/adr/0001-runtime-versions.md`, `CHANGELOG.md`, and the execution register row for Prompt 00.

## 18. Final report requirements
Follow the protocol's section D, and add the exact versions installed (PHP, Laravel, Livewire, Node, MySQL, Redis, Pest, Larastan).
