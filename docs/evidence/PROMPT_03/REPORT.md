# Prompt 03 — Quality gates, test environment and CI pipeline — Final Report

Status: Passed (all five acceptance criteria have evidence; merge of PR #1 awaits AfroLandTech approval)
Branch/PR/commit: `prompt/03-quality-gates-ci`, PR https://github.com/Michaelsuah/sms2.0/pull/1. Commits 724ad7b (implementation), ed68e41 (review fixes), ade5d87 (Q-095), plus the evidence commit that adds this report. CI evidenced on ade5d87.

Current state found at start: `make test` ran hooks, Pint, PHPStan and Pest (55 tests); `make e2e` was a stub; no `.github/`, no scanners, no Pest groups, no Playwright; the test stack had an unpinned Playwright placeholder; no git remote.

Requirements addressed:
- SEC-07 — Partial: automated dependency checks and cadence are done; OS updates and the annual external review are Prompts 38/42.
- OPS-02 — Partial: CI gates and dependency cadence are done.
- SEC-02 — Partial: Gitleaks is done; key rotation is Prompts 11/38.
- UI-03 — Partial: the axe gate and mobile project are done; the screens are Prompt 09 onward.
- TEN-06 — Not started: only the group, the CI step, the test databases and a todo placeholder exist; Prompt 05 does the real work.
- Gated-EV: none.

What was built:
- Makefile:
  - `test` = `test-fast` + `e2e`.
  - Other new targets: `lint`, `stan`, `pest`, `isolation`, `docs-integrity`, `deps-policy`, `scan`, `git-hooks`, `evidence`.
  - `NO_BUILD=1` for CI.
- Test stack (`compose.test.yaml`, `docker/mysql/04-test-tenant-dbs.sql`):
  - Tenant test databases on tmpfs.
  - Playwright 1.65.1 pinned by digest, with a read-only repository mount and the local dotenv file masked.
- Pest:
  - Groups by directory (`tests/Pest.php`), parallel runs.
  - Coverage gate in `scripts/coverage-gate.php` with thresholds in `tests/coverage-thresholds.json`.
  - Arch rules: `tests/Arch/StrictTypesTest.php` (frozen baseline) and `tests/Arch/ModuleDatabaseConnectionTest.php`.
- Playwright (`playwright.config.ts`, `tests/e2e/`):
  - Projects `desktop-chromium` and `mobile` (360×640, Fast 3G over CDP).
  - axe gate for serious and critical violations, with negative controls.
  - Smoke test and summary reporter.
- App image (`docker/php/Dockerfile`): `php:8.4.28-fpm-alpine` pinned by digest, `apk upgrade`, `icu-data-full`.
- Scanners:
  - `scripts/scan.sh`, versions in `scripts/scanner-versions.env` (pinned by digest), config in `.gitleaks.toml` and `.trivyignore`.
  - Pre-commit hook `scripts/git-hooks/pre-commit`.
  - Gitleaks positive control.
  - Informational scan of the other stack images.
- Guards (`tests/Unit/Engineering/`): forbidden dependencies (D-06, including npm aliases), configuration guards, coverage gate tests. Also `tests/Unit/Infrastructure/PhpRuntimeTest.php`.
- CI (`.github/workflows/ci.yml`, `.github/actions/setup-stack/action.yml`):
  - 9 jobs, SHA-pinned actions, read-only permissions, no secrets, no deployment job.
  - Weekly scheduled run.
  - Image cache keyed on week and runner UID/GID.
- Scripts: `scripts/evidence.sh`, `scripts/apply-branch-protection.sh`.
- Docs:
  - `docs/engineering/{quality-gates,dependency-policy,branch-protection}.md`
  - `docs/adr/0003-quality-gates-and-ci.md` (ADR 0001 amended)
  - `docs/decisions/2026-11-26-prompt-03-decisions.md`
  - README, CLAUDE.md commands, CHANGELOG, traceability rows

Database changes: none (test-only databases `alt_tenant_testing_a`/`_b`, created per run on tmpfs).

Tests:
- Pest: 194 passed (unit 100, arch 40, feature 9, acceptance 45) plus 1 isolation todo, run in parallel via `make test`.
- Playwright: 10 passed (desktop and mobile).
- Hook tests: 152/152.
- Result: green locally (`test-output/make-test-and-scan.log`) and in CI (PR #1).

Isolation: 0 real tests. 1 `todo` placeholder, labelled "populated in Prompt 05", not counted as passing.

Coverage:
- `app/Support`: n/a (no code yet).
- `app/Modules`: n/a (no code yet).
- All of `app/`: 42.9% of 7 statements, informational.

Acceptance criteria:
- AC1 → PASS. Evidence: `test-output/make-test-and-scan.log` and the summaries in `test-output/`.
- AC2 → PASS. PR #1: https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565, all 9 jobs green. Evidence: `ci/ac2-pr1-ci-run.md`.
- AC3 → PASS. PR #2: https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059, which fails on `dependencies: jquery` and is `BLOCKED`. Closed without merging. Evidence: `ci/ac3-pr2-forbidden-dependency.md`.
- AC4 → PASS, clean with no exceptions. Evidence: `test-output/security/`.
- AC5 → PASS, applied and documented. Evidence: `ci/branch-protection.json` and `docs/engineering/branch-protection.md`.
- Mapping table: `ACCEPTANCE_CHECKLIST.md`.

Scanner summaries (`make scan` and CI):
- Gitleaks: no leaks in the history; the positive control was detected.
- Trivy fs: 0 (composer.lock, package-lock.json; dev packages included).
- Trivy config: 0.
- Trivy image `sms20-app:dev`: 0 (Alpine 3.24.4).
- composer audit: no advisories.
- npm audit (`--omit=dev`, high): 0.
- Informational, not a gate (HIGH/CRITICAL counts), all on their newest tags so only upstream rebuilds fix them:

| Image | HIGH/CRITICAL findings |
|---|---|
| nginx | 0 |
| Mailpit | 0 |
| Redis | 2 |
| Playwright | 8 |
| Node | 10 |
| TileServer | 15 |
| MySQL | 35 |
| phpMyAdmin | 113 |

Reviews:
- Code review: Approve with changes. B-1 (CI evidence) is closed by AC2/AC3; S-1…S-9 are closed (`docs/reviews/prompt-03-code-review.md`).
- Security review: Pass. S-1…S-7 are closed (`docs/reviews/prompt-03-security-review.md`).
- Architecture: §33.2 PASS (in the code review). The Alpine change is an implementation recommendation (ADR 0003), not a product decision.

External gates honoured: none involved. No prices, provider terms or capacity claims were made; the Fast 3G profile is a test profile, not a network measurement.

ADRs written: 0003 (quality gates and CI); 0001 amended (PHP base image).

Deviations / open issues / questions for AfroLandTech:
- Q-095 (answered): 0 required reviews while there is a single maintainer, instead of the prompt's "one review required". The checks bind administrators. Revert to 1 review when a second reviewer exists.
- D3-2: the remote is `Michaelsuah/sms2.0` (public), not `newgenerationtech/sms2.0`, which the signed-in account could not reach. Public visibility also publishes the architecture document and `planning/`.
- P03-F9: two repository Actions settings differ from the documented ones (fork PR approval is `first_time_contributors`; allowed actions is `all`). AfroLandTech to change them, or approve the change.
- P03-F10: the remote branch `test/ac3-forbidden-jquery` remains. The guard blocks remote branch deletion for the agent; AfroLandTech deletes it.
- Follow-ups P03-F1…F8 are listed in the decision record: upstream images as a gate, the Vite read-write mount, the isolation todo removal in Prompt 05, the arch rule refinement, and others.
- Q-087 (Prompt 01 AC7 "in CI" deferral) is satisfied by AC2.

Next prompt readiness: yes, once PR #1 is merged. Prompt 04 depends on 00–03, and every Prompt 03 criterion has evidence.
