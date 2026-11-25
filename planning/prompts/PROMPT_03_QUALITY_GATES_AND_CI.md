# PROMPT 03 — Quality gates, test environment and CI pipeline

## 1. Purpose
Make quality enforcement automatic from now on: a complete Docker test stack, Playwright with axe, security scanners, and a GitHub Actions pipeline whose required checks block merges.

## 2. Architecture sections to review
§18.5 (vulnerability and dependency management, security monitoring), §24 and §24.1 (non-functional requirements), §27 "Ongoing / Cross-Phase", §30.5 (accessibility), §33.6 (must-pass list; the pipeline must be able to host these tests).

## 3. Implementation objectives
`make test` and `make e2e` work locally and in CI. Required checks are Pint, PHPStan, Pest (unit, feature, arch, acceptance, isolation groups), the hook tests, the asset build, Playwright with axe, Gitleaks, Trivy, and composer/npm audit. Branch protection is documented.

## 4. Detailed tasks
1. **Test stack.**
   - Finalise `compose.test.yaml`: MySQL on tmpfs with `alt_central_testing` plus the tenant test DBs created per run, ephemeral Redis, and a pinned Playwright image matching `package.json`.
   - Add `make test`, `make test-fast` (no browser), `make e2e`, `make isolation` (`--group=isolation`) and `make scan`.
2. **Pest configuration.**
   - Groups: `unit`, `feature`, `arch`, `acceptance`, `isolation`.
   - Run tests in parallel.
   - Add coverage with a minimum threshold, ratcheted per phase (start at 60% for `app/Support` and `app/Modules`; raise it later).
   - Arch rules now: no debug functions; `app/Modules/*` may not use `Illuminate\Support\Facades\DB::connection` with dynamic names (to be refined in Prompt 05); strict types in new files.
3. **Playwright.**
   - Configuration with projects `desktop-chromium` and `mobile` (360×640, 3G throttling via CDP).
   - An `@axe-core/playwright` helper that fails on serious and critical violations.
   - A smoke test on the welcome page.
   - Reports saved to `docs/evidence/latest/playwright/`. Git-ignore large artefacts and keep only the summaries.
4. **Security scanners.**
   - `.gitleaks.toml` plus a pre-commit hook (document the `pre-commit` or `lefthook` setup).
   - Trivy `fs`, `config` and `image sms20-app` with severity HIGH and CRITICAL. Exceptions are allowed only in `.trivyignore`, with a reason and an expiry date.
   - `composer audit` and `npm audit --omit=dev --audit-level=high`.
5. **Dependency policy.**
   - `docs/engineering/dependency-policy.md`: monthly update cadence, security patches within 7 days, upgrades on a branch with the full suite.
   - CI check: fail if `alpinejs`, `bootstrap`, `jquery`, `react`, `vue` or `@inertiajs/*` appear in `package.json` dependencies (D-06).
6. **GitHub Actions.**
   - `.github/workflows/ci.yml` with jobs: lint (Pint), static analysis (PHPStan), tests (Docker Compose test stack, or service containers mirroring it), the hook test suite, frontend build, e2e (Playwright), and security (Gitleaks, Trivy, audits).
   - Cache composer and npm. Upload junit, coverage and the Playwright report as artefacts.
   - Add a `docs-integrity` job that runs the architecture-document checksum test.
   - Deployment jobs must not exist yet. Later they require a protected `production` environment with manual approval (Prompt 43).
7. **Branch protection.** Write `docs/engineering/branch-protection.md` listing the required checks, one review required, and no force-push to `main`. If `gh` is authenticated **and** the user approves, apply the protection with `gh api`. Otherwise document the manual steps.
8. **Evidence helper.** `scripts/evidence.sh NN` copies the latest test outputs into `docs/evidence/PROMPT_NN/`.

## 5. Required Claude Code agents
devops-container-engineer (lead), qa-automation-engineer, security-engineer, code-reviewer.

## 6. Required skills
ci-cd-pipeline, pest-testing, playwright-browser-testing, docker-compose-containers, laravel-security.

## 7. Required external tools
GitHub Actions, gh CLI (optional), Pest, Larastan, Pint, Playwright, axe-core, Gitleaks, Trivy, composer audit, npm audit.

## 8. Expected files and deliverables
`compose.test.yaml` (final), Makefile targets, `pest.php`/`phpunit.xml` groups, `playwright.config.ts`, `tests/e2e/smoke.spec.ts`, `.gitleaks.toml`, `.trivyignore`, `.github/workflows/ci.yml`, `scripts/evidence.sh`, `docs/engineering/{dependency-policy,branch-protection}.md`.

## 9. Database changes
None. The test stack creates and drops test databases per run.

## 10. Security requirements
CI has no production secrets. Scanners fail on HIGH/CRITICAL, and every exception is time-boxed. The forbidden-dependency check is active.

## 11. Tenant isolation requirements
The `isolation` group exists and runs as a separate CI step so that from Prompt 05 onward its result is visible on its own. Add a placeholder test that is marked `todo()` and clearly labelled "populated in Prompt 05". It must not count as passing coverage.

## 12. Automated tests
Smoke E2E with axe; the hook tests; the forbidden-dependency check; the document integrity test.

## 13. Manual verification
Open a test PR that intentionally adds `jquery`. CI must fail. Revert the change.

## 14. Acceptance criteria
- AC1: `make test` and `make e2e` pass locally.
- AC2: CI runs all jobs on a PR and they are green.
- AC3: A PR adding a forbidden dependency fails CI (evidence recorded).
- AC4: Gitleaks and Trivy are clean or have time-boxed documented exceptions.
- AC5: Branch protection is applied or documented.

## 15. Dependencies on previous prompts
00, 01, 02 Passed.

## 16. Conditions before proceeding
A GitHub remote exists (the user provides it). Without one, CI is validated with `act` locally or deferred, and the deferral is recorded as **blocking for Prompt 41**.

## 17. Documentation updates
Engineering docs, README test section, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus CI run links, scanner summaries and current coverage figures.
