# Prompt 00 — Create the Laravel project sms2.0 and Docker development environment — Final Report

Status: Passed
Branch/PR/commit: `main`, first commit `fca470e`; evidence commit follows it. No PR or CI: there is no remote, and this is the first commit.
Current state found at start: planning package only (`planning/`, `docs/architecture/`, `.claude/`, `CLAUDE.md`); no git repository, no application code. Architecture checksum matched.

Requirements addressed:
- TEN-07: Partial. Local central and three tenant databases exist; provisioning and tenant seeding are Prompt 05.
- TEN-08: Done. phpMyAdmin is an optional, localhost-only profile; everything runs without it.
- UI-01: Partial. Livewire, Tailwind and Vite are in place; the remaining libraries are Prompts 09 and 14.

What was built:
- Laravel 13 application, welcome page, `/up`, UTC storage with Africa/Monrovia display setting (`app/`, `config/`, `resources/`).
- Development and isolated test stacks (`compose*.yaml`, `docker/`).
- `Makefile`, `bin/init-local.sh`, `bin/npm-ensure.sh`, `bin/verify-stack.sh`.
- Pest, Pint and Larastan level 5; a test-database guard (`tests/TestCase.php`).
- README, CHANGELOG, ADR 0001, open questions, traceability matrix.

Versions: PHP 8.4.28, Laravel 13.44.1, Livewire 4.4.10, Node 22.23.5, Vite 8.3.8, Tailwind 4.3.5, MySQL 8.4.13, Redis 7.4.12, Nginx 1.30.8, Pest 5.3.7, Larastan 3.15.0 (PHPStan 2.3.7), Pint 1.32.3.

Database changes: central — Laravel's default users, cache and jobs migrations on `alt_central`. Tenant — none; `alt_tenant_demo1` to `demo3` are empty.

Tests: `make test` — Pint 33 files pass, PHPStan level 5 no errors, Pest 43 passed (60 assertions): `make-test.txt`. `make verify` — 24 of 24: `verify.txt`. Isolation: none yet (Prompt 05, per §11 of the prompt). No coverage summary was produced: the application has almost no own code yet, and coverage tooling is set up in Prompt 03.

Acceptance criteria:

| Criterion | Result | Evidence |
|---|---|---|
| AC1 `make up` from a clean clone, all healthy | PASS | `clean-clone.txt`, `compose-ps.txt` |
| AC2 `/up` 200 through Nginx, welcome page with built assets | PASS | `verify.txt`, `screenshot-up.png`, `Ac2HealthAndWelcomeTest` |
| AC3 `make test` green | PASS | `make-test.txt`, `clean-clone.txt` |
| AC4 Livewire 4; no alpinejs, Bootstrap or jQuery | PASS | `versions.txt`, `verify.txt`, `Ac4FrontendStackTest` |
| AC5 central and three tenant databases | PASS | `verify.txt`, `Ac5DatabasesTest` |
| AC6 protected files intact, checksum matches | PASS | `preexisting-files.sha256` (168 files; only the execution register differs, as intended), `verify.txt`, `Ac6ProtectedFilesTest` |
| AC7 first commit on `main` | PASS | `verify.txt`, commit `fca470e` |

AC1, AC3 and AC7 have no Pest test of their own: they concern Docker, the test command and git, so `make verify` and the clean-clone run prove them.
The clean-clone run uses tmpfs data mounts and its own project name; everything else is identical. It ran on the committed files, before the one-line `verify` log-pattern correction.
Manual checks: Mailpit received the test email (`screenshot-mailpit.png`). The welcome page was checked by HTTP, not by eye.

Reviews: code-reviewer — APPROVE on the second round (`docs/reviews/prompt-00-review.md`). The small fixes made after approval were not re-reviewed.

External gates honoured: EV-12 — the tile service is disabled; version and licence are Prompt 14.
ADRs written: `docs/adr/0001-runtime-versions.md`.

Deviations (accepted by AfroLandTech on 25 November 2026): Ubuntu 26.04.1 instead of 24.04; agent ran `make init` for Prompt 00; only the code-reviewer agent was used, so the two build agents and the security-engineer, requirements-traceability and documentation agents were not.
Other deviations: local copy instead of the prompt's sync command, which a hook blocks; skeleton `AGENTS.md` not kept because it tells agents to install PHP on the host; Nginx 1.30.8 instead of the end-of-life 1.27; MySQL port not published.

Open issues:
- Questions Q-001 to Q-004 in `docs/decisions/open-questions.md`.
- Node 22 reaches end of life on 30 April 2027.
- The Playwright container is configured but has not run as a non-root user yet (Prompt 03).

Next prompt readiness: yes — Prompt 01 has no unmet dependency from Prompt 00.
