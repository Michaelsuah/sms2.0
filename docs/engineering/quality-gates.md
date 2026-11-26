# Quality gates and tests

How to run the gates that block a merge to `main` (Prompt 03). Background: ADR 0003. Policy:
`dependency-policy.md`. Required checks: `branch-protection.md`.

## Commands

All of these run in Docker. You need only Docker, Make, bash and `jq` (for the hook tests) on the host.

| Command | What it runs | Needs internet |
|---|---|---|
| `make test` | `make test-fast`, then `make e2e` (every gate except Trivy and the audits) | First run only (images) |
| `make test-fast` | Hook tests, Gitleaks (history), Pint, PHPStan, Pest (all groups, parallel, coverage gate), isolation group. No browser | First run only |
| `make e2e` | Playwright + axe, projects `desktop-chromium` and `mobile` (360×640, Fast 3G) | First run only |
| `make isolation` | Pest `--group=isolation` only | No |
| `make lint` / `make stan` / `make pest` | Pint / PHPStan / Pest without isolation, with the coverage gate | No |
| `make docs-integrity` | Architecture document checksum test | No |
| `make deps-policy` | D-06 forbidden frontend package check | No |
| `make scan` | Gitleaks, Trivy fs/config/image (HIGH, CRITICAL), `composer audit`, `npm audit --omit=dev --audit-level=high` | Yes (vulnerability databases) |
| `make git-hooks` | Installs the Gitleaks pre-commit hook for your clone | No |
| `make evidence n=03` | Copies the latest output summaries into `docs/evidence/PROMPT_03/test-output/` | No |

The test stack (`compose.test.yaml`, project `sms20-test`) is separate from the development stack. MySQL and Redis
run on tmpfs, so every run starts empty with `alt_central_testing`, the per-process parallel copies, and the tenant
test databases `alt_tenant_testing_a` and `alt_tenant_testing_b`.

## Pest groups

| Group | Directory | Base class |
|---|---|---|
| `unit` | `tests/Unit` | none (no application boot) |
| `arch` | `tests/Arch` | none |
| `feature` | `tests/Feature` | `Tests\TestCase` |
| `acceptance` | `tests/Acceptance/PromptNN/` (one file per acceptance criterion) | `Tests\TestCase` |
| `isolation` | `tests/Isolation` | `Tests\TestCase` |

The group comes from the directory (`tests/Pest.php`), so do not add `->group()` by hand. Run a single group in
the test stack with `docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test --group=arch`
(not `make artisan`, which uses the development stack and is refused by the testing-database guard), or use the
targets above. The single-gate targets (`lint`, `stan`, `pest`, …) expect `vendor/` and `node_modules/`, so run
`make deps` first on a fresh clone.

## Architecture rules (tests/Arch)

- No `dd`, `dump` or `ray` in `app/`.
- No `DB::connection(<dynamic name>)` in `app/Modules` (TEN-06). Prompt 05 refines this rule.
- Every new PHP file in `app`, `bootstrap`, `config`, `database`, `routes` and `tests` starts with
  `declare(strict_types=1);`. Older files are listed in `tests/Arch/strict-types-baseline.txt`. When you add strict
  types to one of them, remove it from the list (the test insists).

## Coverage

`tests/coverage-thresholds.json` sets minimum statement coverage for `app/Support` and `app/Modules` (60% in
Phase 0). Raise the numbers at each phase exit; never lower them without a recorded AfroLandTech decision (a test
prevents dropping below 60). A path without code is reported as `n/a`. The summary is written to
`docs/evidence/latest/coverage/summary.txt`.

## Browser tests

- Specs live in `tests/e2e/**/*.spec.ts` and import `test` and `expect` from `tests/e2e/support/test.ts`, so the
  mobile throttling applies.
- Accessibility: `expectNoSeriousA11yViolations(page, testInfo)` from `tests/e2e/support/axe.ts` fails on any
  serious or critical axe violation.
- Mobile-only tests carry `{ tag: '@mobile' }`. Never use conditional skips.
- Reports: `docs/evidence/latest/playwright/` (JUnit, JSON, HTML, `summary.txt`). Only the summaries are copied
  into evidence; the HTML report is a CI artefact.
- The Playwright image tag in `compose.test.yaml` must equal the `@playwright/test` version (checked by a test).

## Pre-commit secret scanning

Run `make git-hooks` once per clone. It sets `core.hooksPath` to `scripts/git-hooks`, and every commit then runs
Gitleaks on the staged changes in the pinned container. Docker must be running, or the commit is refused with an
explanation. We chose this over the Python `pre-commit` framework or `lefthook` because it needs nothing extra on
the host (ADR 0003 #11). If you already use `pre-commit`, the equivalent entry is the official `gitleaks` hook at
the same version as `scripts/scanner-versions.env`.

A finding means: remove the secret, rotate it, and never allowlist a real secret. False positives go in
`.gitleaks.toml` with a description.

## Scanner exceptions

Only in `.trivyignore`, one entry per finding, with the target, reason, who accepted it and when, and
`exp:YYYY-MM-DD` at most 90 days ahead (format in the file header; checked by a test).
