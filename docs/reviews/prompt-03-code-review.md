# Prompt 03: independent code review (quality gates, test environment and CI)

- **Reviewer:** code-reviewer (independent quality gate, governance rule 9)
- **Date:** 2026-11-26
- **Scope:** `git diff main...prompt/03-quality-gates-ci`, a single commit `724ad7b`, 50 files, +1811/-33
- **Spec:** `planning/prompts/PROMPT_03_QUALITY_GATES_AND_CI.md`, `planning/prompts/_EXECUTION_PROTOCOL.md`, `CLAUDE.md`, `.claude/rules/`, ADR `docs/adr/0003-quality-gates-and-ci.md`
- **Requirements:** SEC-07 (§18.5), OPS-02 (§18.5, §27 "Ongoing"), SEC-02 (Gitleaks part, §18.5), UI-03 (axe and low-bandwidth part, §24.1, §30.5), TEN-06 (isolation group only, §9.4, §33.6)
- **Method:** I read the diff and the surrounding files. Docker was not running, so I ran no `make`, Docker, Pest, Playwright or scanner command. The results quoted below (Pest 172 passed + 1 todo, Playwright 10 passed, scanners clean) are the caller's local run, and I did not reproduce them. I read no local dotenv file and no secret file. The GitHub workflow has never run. This review complements `docs/reviews/prompt-03-security-review.md` (S-1…S-7, N-1…N-9). Where a point is already raised there, I give its ID and do not repeat it.

## Verdict

**Approve with changes.** No code defect blocks the merge. **B-1 is a completion blocker:** Prompt 03 may not be marked Passed or merged to `main` (protocol step 17: "Merge only when CI is green") until it is closed.

The work is solid and honest. The workflow is least-privilege, the actions are SHA-pinned, and there are no secrets and no deployment job. Every CI job runs the same Makefile target as a developer does. The coverage gate reports `n/a` instead of a fake percentage. The isolation placeholder is a clearly labelled `todo` that is excluded from coverage. The axe gate has real negative controls. The throttling has a test proving it is applied. The register says "In progress", not Passed. I found no TODO, stub or debug call presented as complete.

The should-fix items fall into two groups:

1. Places where a gate can pass vacuously or be loosened without a test noticing: S-1, S-2, S-3, S-4.
2. CI robustness problems that will only show up on GitHub: S-5, S-6, S-7.

### Architecture compliance (§33.2)

**PASS.** The diff touches no §33.2 foundation:

- No school-operational table is added to the central database.
- No binary data is stored in MySQL.
- No live media is involved (D-54).
- The test-only tenant databases `alt_tenant_testing_a`/`_b` live in the test stack only, are covered by the existing `alt\_tenant\_%` grant, and are recreated on every run.

D-06 is enforced by the forbidden-dependency check. D-05 and D-11 are unchanged. The Alpine rebase is recorded as an implementation recommendation (ADR 0003 #1), not as a product decision. See S-9 on how it is attributed.

### Acceptance criteria status (Prompt 03 §14)

| AC | Status | Note |
|---|---|---|
| AC1 `make test` and `make e2e` pass locally | Pass (caller's local run) | `docs/evidence/PROMPT_03/` does not exist in the commit yet. Store the outputs with `scripts/evidence.sh 03` (protocol step 15) |
| AC2 CI runs all jobs on a PR, green | **Not met** | No remote and no run. See B-1 |
| AC3 a PR adding a forbidden dependency fails CI (evidence) | **Not met as worded** | The local simulation (`Ac3ForbiddenDependencyFailsCiTest.php`) is good, but it does not replace the failing PR run required by §13 |
| AC4 Gitleaks/Trivy clean or time-boxed | Pass (caller's local run), evidence not stored | See also security review S-2 |
| AC5 branch protection applied or documented | Pass (documented) | See S-8 |

The acceptance tests in `tests/Acceptance/Prompt03/` (one file per AC) are mostly structural: they check that the Makefile and workflow contain the right strings. That is a useful drift guard, but it is not evidence that AC1 or AC2 pass. The final report must cite the run outputs for those, not these tests. AC3's test is a meaningful end-to-end check of the mechanism.

---

## Blocking

### B-1 AC2 and AC3 are unproven, and the Prompt 01 AC7 "in CI" deferral (Q-087) now rests on them, but no deferral is recorded (Prompt 03 §14, §16; protocol steps 15 and 17; governance rule 6)

- **Where:** `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` (row 03), `docs/traceability/TRACEABILITY_MATRIX.md` (the SEC-02, SEC-07, UI-03 and OPS-02 rows cite `docs/evidence/PROMPT_03/`, which is not in the commit), `docs/decisions/` (no Prompt 03 record).
- **Failure scenario:** The branch is merged on the strength of local runs. The first real CI run then exposes a workflow problem (S-5, S-6 and S-7 are candidates). By then `main` is already unprotected and the "required checks" have never existed. Q-087 was accepted on the understanding that Prompt 03 collects the CI evidence, so it would silently become unfulfilled.
- **Fix:** Either
  - (a) add the GitHub remote, open the PR, let all 9 jobs go green, open and revert the `jquery` test PR, and store the run links and artefacts in `docs/evidence/PROMPT_03/`; or
  - (b) if AfroLandTech has no remote yet, record the deferral under Prompt 03 §16 in `docs/decisions/`, signed by AfroLandTech and marked **blocking for Prompt 41**. Interim validation would be `act`, or at least `actionlint` run in Docker against `ci.yml` and `setup-stack/action.yml`. Set the register row to "Passed with recorded deferrals" only after that decision exists.

  In both cases, run `scripts/evidence.sh 03` and commit the outputs, so the traceability rows point at evidence that exists.

---

## Should-fix

### S-1 The strict-types baseline is documented as "may only shrink", but nothing stops it from growing (Prompt 03 task 2; governance rule 6)

- **Where:** `tests/Arch/StrictTypesTest.php:67-75`, `tests/Arch/strict-types-baseline.txt`
- **Failure scenario:** A later prompt adds `app/Modules/Billing/Invoice.php` without `declare(strict_types=1)` and appends it to the baseline. Both tests stay green: the file is "in the baseline", and it is not stale because it exists and still lacks strict types. The "strict types in new files" rule is silently weakened.
- **Fix:** Freeze the baseline. Assert that it is a subset of a hard-coded list of the 32 original paths, or at least assert `count($baseline) <= 32`. Removing an entry then still works, but adding one fails.

### S-2 The coverage gate can pass vacuously when report paths do not map to the configured prefixes (Prompt 03 task 2)

- **Where:** `scripts/coverage-gate.php:33` and `:55-58`
- **Failure scenario:** The suite runs with a different mount root, for example service containers at `/home/runner/work/...` or a host-side run. Clover then contains absolute paths that neither the `$root` nor the `/var/www/html` rewrite strips. Every configured prefix gets 0 statements and is reported as `n/a`. Because `app/Models` and `app/Providers` still give `overall['statements'] > 0`, the gate prints "passed". This would happen even once `app/Modules` holds real code at 0% coverage.

  Today both `app/Support` and `app/Modules` hold only a `.gitkeep`, so the 60% gate is currently `n/a`. That is honestly reported in the CHANGELOG and quality-gates.md, but it is not yet a working gate.
- **Fix:** Report `n/a` only when the prefix directory has no `*.php` file on disk. If PHP files exist but no report entry maps to the prefix, fail with "path mapping mismatch". Add a `CoverageGateTest` case for it. Also state the `n/a` status explicitly in the Prompt 03 REPORT coverage figures: §18 requires coverage figures, so do not write "60% enforced".

### S-3 The Playwright summary drops skipped tests in CI, so the evidence file can hide a skip (rule "Never use conditional skips"; protocol step 15)

- **Where:** `tests/e2e/support/summary-reporter.ts:16`
- **Failure scenario:** In CI `retries` is 1 (`playwright.config.ts:12`). A skipped test ends with `result.retry === 0` and `status === 'skipped'`, so neither branch of the condition is true. It never appears in `summary.txt`, which is the file `scripts/evidence.sh` commits as evidence. A suite with a `test.skip` would show "passed: N" with no skipped line. Locally (`retries: 0`) skips do show, so the two outputs differ.
- **Fix:** Also record `result.status === 'skipped'`. More robustly, build the counts in `onEnd` from `suite.allTests()` with `test.outcome()` (`expected`, `unexpected`, `flaky`, `skipped`). Optionally, fail the run when any test is skipped.

### S-4 The forbidden-dependency check can be bypassed with an npm alias (D-06; Prompt 03 task 5)

- **Where:** `tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php:21-31`
- **Failure scenario:** Adding `"jq": "npm:jquery@^3.7.1"` (or `"ui": "npm:react@19"`) to `dependencies` installs jQuery or React. The check only looks at key names, so it passes. Minor: `"bundleDependencies": true`, which is valid npm, raises a TypeError in `array_is_list`.
- **Fix:** Also inspect the values: refuse `npm:<forbidden>@…`. In `package-lock.json`, check `packages["node_modules/<name>"].name` for direct dependencies of the root. Guard non-array sections with `is_array`. Add both cases to the dataset.

### S-5 The image job saves the image without `pipefail`, and the cache key is immutable, so one bad save breaks CI until the Dockerfile changes (§18.5; Prompt 03 task 6)

- **Where:** `.github/workflows/ci.yml:43-47` (`docker save sms20-app:dev | gzip -1 > …`). The step has no `shell:`, so GitHub runs it with `bash -e {0}`, which has no `pipefail`.
- **Failure scenario:** `docker save` fails, for example on a full disk on the runner, but `gzip` succeeds. The step passes, and `actions/cache` saves a truncated `.tar.gz` under `app-image-Linux-<hash>`. Every later run then gets a cache hit in the image job, so it never rebuilds. Every dependent job fails in `docker load` (`setup-stack/action.yml:22`) until the entry is deleted by hand or the Dockerfile changes.

  The same immutable key also means `apk upgrade` and base-image updates never reach CI's Trivy image scan while the key keeps being used (security review S-5).
- **Fix:**
  - Set `defaults: run: shell: bash` at workflow level, which gives `-eo pipefail`.
  - Verify the archive before it can be cached, for example with `gzip -t` plus `docker load` in a scratch step.
  - Add a time bucket and the build UID/GID to the key, for example `app-image-<os>-<YYYY-WW>-<uid>-<gid>-<hash>`. The UID/GID are baked into the image (`Dockerfile:26-30`) but are not part of the key today. A runner-image change of the primary GID would load an image whose `app` group no longer matches the host.
  - Alternatively, hand the image over with `actions/upload-artifact`/`download-artifact`. Artefacts are scoped to the run, so they can neither be poisoned nor go stale, and there is no `fail-on-cache-miss` race when a cancelled run (`concurrency: cancel-in-progress`) leaves a cache reservation behind.

### S-6 `scripts/scan.sh` does not export `UID`, so the CI audit containers run as the wrong user (Prompt 03 task 4)

- **Where:** `scripts/scan.sh:17`, where only `GID` is exported. CI calls the script directly (`ci.yml:156-162`), not through `make`, so the Makefile's `export UID` does not apply.
- **Failure scenario:** In bash, `UID` is not exported. Compose therefore resolves `${UID:-1000}` to 1000 for `vite` (`compose.dev.yaml:12`), while the workspace on the runner belongs to 1001. `npm audit` is read-only today, so it works. Any future scanner step that writes, such as `npm audit fix --dry-run` caches or an SBOM, fails with EACCES only in CI. If the image were ever rebuilt by the script path, it would be built with UID 1000.
- **Fix:** Add `export UID="${UID:-$(id -u)}"` next to the `GID` line. Bash lets you export the read-only variable.

### S-7 The Alpine rebase changes runtime behaviour that the current suite does not exercise: ICU data and musl iconv (§24 non-functional; D-05; ADR 0003 #1)

- **Where:** `docker/php/Dockerfile:17` (`icu-libs`). On Alpine this pulls only `icu-data-en`, not the full ICU data that Debian shipped. Also musl `iconv`.
- **Failure scenario:**
  - Prompt 04 (money, exports) and later prompts use `NumberFormatter`, `IntlDateFormatter` or `Collator` with a locale or currency outside the trimmed data set. The output differs from the Debian dev image and from a likely glibc production host (Prompt 43).
  - `iconv('UTF-8', 'ASCII//TRANSLIT', …)` behaves differently on musl, which PDF/CSV libraries and slug code often rely on.

  The ADR says "same PHP version and extensions; the full suite passes", but no test touches intl or iconv today.
- **Fix:**
  - Install `icu-data-full`, or add a unit test that pins the behaviour the system needs (for example LRD/USD formatting under `en_LR`, and `Africa/Monrovia` date formatting).
  - Add a "Consequences" line to ADR 0003: dev/test is musl and Alpine ICU, and Prompt 43 must compare it with the production runtime.

### S-8 `scripts/apply-branch-protection.sh` is committed as non-executable (Prompt 03 task 7; AC5 documentation accuracy)

- **Where:** git mode `100644` for `scripts/apply-branch-protection.sh`. `docs/engineering/branch-protection.md:56-57` tells the owner to run `scripts/apply-branch-protection.sh OWNER/REPO`.
- **Failure scenario:** The documented command fails with "Permission denied".
- **Fix:** `git update-index --chmod=+x scripts/apply-branch-protection.sh`. Optionally, add a test that every `scripts/*.sh` and `scripts/git-hooks/*` file is `100755`. For `app_id` and the PUT semantics, see security review S-6 and N-9.

### S-9 Unbacked or inconsistent statements in the docs (governance rule 4: "never claim anything not backed by evidence")

- `docs/adr/0003-quality-gates-and-ci.md:13` says the Alpine base was "Chosen by AfroLandTech in the Prompt 03 session", but no record exists in `docs/decisions/`. Add a dated decision record, or reword it as "proposed by devops; AfroLandTech approval pending".
- The finding counts disagree. `docker/php/Dockerfile:4` says the bookworm base had **231** findings, while ADR 0003 #1 and `CHANGELOG.md:11` say **249**. Use one figure, sourced from a stored Trivy report in `docs/evidence/PROMPT_03/`.
- The baseline size is wrong. ADR 0003 #7 and `CHANGELOG.md:8` say "33 … files". The baseline lists **32**, and they are not all "Laravel skeleton" files: it also lists the Prompt 00 acceptance tests and `tests/Fixtures`.
- `docs/engineering/quality-gates.md:38` says to run a group with `make artisan cmd="test --group=arch"` "inside the test stack". `make artisan` runs `$(DEV) exec app`, which is the **development** stack. Its database user has no access to `alt_central_testing` (README "Run tests with make test"), so database-backed groups fail. Document `docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test --group=…`, or add a `make pest-group g=…` target.
- `tests/coverage-thresholds.json:2` says "line coverage", but the gate measures **statement** coverage (`coverage-gate.php`, quality-gates.md).

---

## Nit

- **N-1** `Makefile:22`: `IMAGE := $(if $(NO_BUILD),…)` treats any non-empty value as true, so `NO_BUILD=0 make test` silently skips the rebuild and tests a stale image. Use `$(filter 1 true yes,$(NO_BUILD))`.
- **N-2** `Makefile:93-118`: `lint`, `stan`, `isolation`, `docs-integrity` and `deps-policy` do not run `deps`. On a fresh clone they fail with `vendor/bin/pint: not found`. Either depend on `deps` or say "needs `make deps` first" in the help text and in quality-gates.md. CI is unaffected, because setup-stack runs `make deps`.
- **N-3** `Makefile:91`: `XDEBUG_MODE=coverage` also applies to Pint and PHPStan in `test-fast`, which slows PHPStan for no benefit. Pass `-e XDEBUG_MODE=coverage` only to the Pest command, for example `sh -c '… && XDEBUG_MODE=coverage $(PEST_MAIN) && …'`.
- **N-4** The isolation placeholder (`tests/Isolation/TenantIsolationSuiteTest.php`) is correct for Prompt 03 §11. Nothing, however, makes the `isolation` step go red if Prompt 05 forgets to replace it: a lone `todo` exits 0, and the step looks green in the check list. Add a tripwire now, for example an Arch test that fails when `app/Support/Tenancy` (or the resolver class) exists while `tests/Isolation` still contains `->todo()`. Alternatively, make it an explicit Prompt 05 acceptance item.
- **N-5** `tests/Arch/ModuleDatabaseConnectionTest.php:19-22`: the token scan misses an aliased import (`use Illuminate\Support\Facades\DB as Database; Database::connection($x)`), `app('db')->connection($x)`, `DB::connectUsing()`, `Model::on($x)` and `->setConnection($x)`. This is acceptable as "refined in Prompt 05" (task 2), but list these gaps in the test header so Prompt 05 closes them. The rule is also vacuous today, because `app/Modules` holds only `.gitkeep`.
- **N-6** `playwright.config.ts:7`: `use: { network: '3g' }` is untyped. Use `defineConfig<{ network: NetworkProfile }>(…)`, so a typo like `'3G'` is caught by `tsc` instead of silently disabling throttling. The `@mobile` throttling test does catch that at runtime, so this is defence in depth.
- **N-7** `playwright.config.ts:12`: `retries: 1` in CI lets a flaky test pass. The summary marks it `flaky`, but nothing fails on it. Consider `failOnFlakyTests: true` once the suite grows.
- **N-8** `tests/Feature/Smoke/TestStackTest.php:13` asserts that the tenant test databases are **empty**. Once Prompt 05 migrates `alt_tenant_testing_a/_b` inside the parallel Feature run, this becomes order-dependent. Plan to drop the emptiness assertion, or move it to a test that runs before any tenant migration.
- **N-9** `scripts/evidence.sh:34`: `rm -rf "$dest"` deletes the previously stored test output for the prompt on every run. Git history keeps it, but a partial re-run (for example `make e2e` only) followed by `make evidence` overwrites the full set with whatever is still in `latest/`. Consider refusing to overwrite without `--force`. `git diff --quiet HEAD` also ignores untracked files when it labels the commit "clean".
- **N-10** `scripts/git-hooks/pre-commit:14-15`: mounting `$ROOT` read-only breaks in a `git worktree`, where `.git` is a file pointing outside `$ROOT`. Setting `core.hooksPath` also silently disables any existing `.git/hooks/*`. Mention both in quality-gates.md.
- **N-11** `docker/php/Dockerfile:26-30`: the group-reuse logic is good, but there is no equivalent for an existing **UID**. A host UID that collides with an Alpine system user, such as 82 (`www-data`) or 100, makes `adduser` fail. Security review N-5 covers the `prod` `--chown=app:app` consequence.
- **N-12** `README.md` ("Tests and CI") and `CLAUDE.md` say `make test` runs "every gate except the scanners", but `test-fast` does run Gitleaks. Use "except Trivy and the audits".
- **N-13** Housekeeping: the working tree has an untracked `docs/evidence/PROMPT_16/requirement-verification.md`. It is outside this prompt's scope and should not be swept into a Prompt 03 commit.

## Checklist (code-review-checklist)

| Item | Result |
|---|---|
| Requirement IDs addressed and traceable | Yes: SEC-07, OPS-02, SEC-02, UI-03 and TEN-06 are cited in files, the ADR and the traceability matrix. The evidence paths do not exist yet (B-1) |
| No TODO/FIXME/placeholder in delivered paths | Yes. The only placeholder (the isolation `todo`) is required by §11 and labelled as such |
| Authorization server-side | N/A (no application code) |
| Tenant scoping on every query/job/file | N/A. The test tenant databases are test-stack only |
| Money/IDs/codes | N/A |
| Tests assert the acceptance criteria; nothing weakened or skipped | Mostly. AC1, AC2 and AC5 tests are structural, and AC3 is meaningful. Weakening vectors: S-1, S-2, S-3, S-4 |
| Migrations safe | N/A (none) |
| No secrets, no debug calls | Yes. The workflow uses no secrets. `make init` generates throwaway values in CI |
| Docs updated | Yes, with the inaccuracies in S-9 |

## Closure tracking

| ID | Class | Closure evidence expected |
|---|---|---|
| B-1 | Blocking (completion) | CI run links, artefacts and the jquery PR in `docs/evidence/PROMPT_03/`, **or** an AfroLandTech §16 deferral record marked blocking for Prompt 41, plus `act`/`actionlint` output |
| S-1 to S-9 | Should-fix | Code/doc changes and tests as described, or a written disposition in the Prompt 03 REPORT |
| N-1 to N-13 | Nit | At the engineer's discretion; dispositions noted in the REPORT |
