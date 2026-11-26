# Prompt 03 — acceptance checklist

Each criterion maps to its acceptance test (`tests/Acceptance/Prompt03/`) and to the run evidence. The acceptance
tests check configuration (the gate exists and is wired). The runs prove that the gates pass, or fail, for real.

| AC | Criterion | Result | Acceptance test | Run evidence |
|---|---|---|---|---|
| AC1 | `make test` and `make e2e` pass locally | **PASS** | `Ac1MakeTestAndE2eTest.php` | `test-output/make-test-and-scan.log`: hook tests 152/152, Gitleaks positive control detected and no leaks, Pint, PHPStan no errors, Pest 194 passed + 1 isolation todo, coverage gate passed, Playwright 10/10. Summaries in `test-output/pest/`, `test-output/coverage/summary.txt` and `test-output/playwright/summary.txt` (`MANIFEST.md` lists the SHA-256 of each) |
| AC2 | CI runs all jobs on a PR and they are green | **PASS** | `Ac2CiRunsAllJobsTest.php` | `ci/ac2-pr1-ci-run.md`: PR #1, run 45879049565, all 9 jobs pass, with key log lines (194 passed, 1 todo, 10 Playwright, 0 image findings) |
| AC3 | A PR adding a forbidden dependency fails CI | **PASS** | `Ac3ForbiddenDependencyFailsCiTest.php` (runs the real check against a copy with `jquery` added) | `ci/ac3-pr2-forbidden-dependency.md`: PR #2, run 45880036059, `Frontend build and dependency policy` and `Tests (Pest)` fail on `dependencies: jquery`; the other 7 jobs pass; merge state `BLOCKED`. Closed without merging |
| AC4 | Gitleaks and Trivy are clean or have time-boxed documented exceptions | **PASS (clean, no exceptions)** | `Ac4ScannersCleanOrTimeBoxedTest.php` | `test-output/security/`: Gitleaks no leaks (history); Trivy fs 0 (composer.lock, package-lock.json), config 0 (Dockerfile), image `sms20-app:dev` 0 (Alpine 3.24.4); composer audit and npm audit clean; `.trivyignore` has no entries. Also clean in CI (`ci/ac2-pr1-ci-run.md`) |
| AC5 | Branch protection is applied or documented | **PASS (applied and documented)** | `Ac5BranchProtectionTest.php` | `ci/branch-protection.json` (read back from the API): 9 required checks bound to GitHub Actions (app 15368), strict, admins enforced, 0 reviews (Q-095 decision), no force-push, no deletion, conversation resolution. Doc: `docs/engineering/branch-protection.md` |

## Other prompt items

| Item | Evidence |
|---|---|
| §11 isolation group exists and runs as its own CI step; placeholder is `todo`, not passing | `test-output/pest/isolation-junit.xml` (1 todo, 0 assertions); "Pest isolation group" step in `ci/ac2-pr1-ci-run.md` |
| §12 smoke E2E with axe, hook tests, forbidden-dependency check, document integrity test | Playwright summary; hook test lines; `Frontend build and dependency policy` and `Docs integrity` jobs |
| §13 manual verification (jquery PR fails, then reverted) | AC3 above. The change was never merged; the throwaway branch was only on PR #2 |
| Coverage | Statement coverage: `app/Support` n/a and `app/Modules` n/a (no code yet; the 60% minimum applies once code exists); all of `app/` 42.9% of 7 statements (informational) |
| Informational image scan (not a gate) | `test-output/security/trivy-other-images.txt` |
