# ADR 0003 — Quality gates, test environment and CI pipeline

- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 26 November 2026 (Prompt 03)
- **Architecture:** §18.5 (vulnerability and dependency management), §24, §24.1, §27 "Ongoing / Cross-Phase", §30.5, §33.6; D-05, D-06, D-11
- **Requirements:** SEC-07, OPS-02, SEC-02 (Gitleaks part), UI-03 (axe part), TEN-06 (isolation group only)
- **Amends:** ADR 0001, PHP base image row

## Decisions

| # | Choice | Reason |
|---|---|---|
| 1 | **App image based on `php:8.4.28-fpm-alpine`** (was `-fpm-bookworm`), with `apk upgrade` at build time | Trivy measured on 26 Nov 2026: the bookworm image had 249 HIGH/CRITICAL findings (161 CVEs), **none with a fix available**. `php:8.4.28-fpm-trixie` had 88 (1 fixable) and `-alpine` had 1 (fixable). Our Alpine image scans with 0. The prompt allows exceptions only as time-boxed `.trivyignore` entries, so about 160 permanent exceptions would not have been honest. Chosen by AfroLandTech in the Prompt 03 session (recorded in `docs/decisions/2026-11-26-prompt-03-decisions.md`, D3-1). ICU: `icu-data-full` is installed (Alpine's default is English-only data), and musl's iconv has no `//TRANSLIT`; Laravel's `Str::ascii` does not use iconv. `tests/Unit/Infrastructure/PhpRuntimeTest.php` pins the extensions and ICU data. Prompt 43 re-checks both for production Same PHP version and extensions; the full suite and E2E pass on it. Prompt 43 still decides the production runtime (native or containers) |
| 2 | **Every CI job runs a Makefile target in the same Docker images** | Local and CI gates are identical, so "works locally, fails in CI" means a real difference rather than a different toolchain. CI builds the image once (`Build app image`) and the other jobs load it from the Actions cache (`NO_BUILD=1`) |
| 3 | **Scanners run as containers pinned by tag and digest** (`scripts/scanner-versions.env`), not marketplace actions | Same versions locally and in CI. No third-party action handles code or tokens. `gitleaks-action` needs a licence for organisation accounts. Trivy scans the image from `docker save`, so the scanner never gets the Docker socket |
| 4 | **Third-party actions are pinned to full commit SHAs** (checkout v7.0.1, cache v6.1.0, upload-artifact v7.0.2), resolved from the tags with `git ls-remote` | A moved tag cannot change what runs. Checked by a test |
| 5 | **Coverage gate as a script** (`scripts/coverage-gate.php`) over Clover, with thresholds in `tests/coverage-thresholds.json` | Pest `--min` measures all of `app/`, but the prompt sets the minimum for `app/Support` and `app/Modules` only. A path with no code reports "n/a", never a percentage or a pass figure. An empty report fails, and so does a path whose PHP files are missing from the report. Xdebug (already in the dev image) collects coverage with `XDEBUG_MODE=coverage` |
| 6 | **Tests are grouped by directory** in `tests/Pest.php` (`unit`, `feature`, `arch`, `acceptance`, `isolation`) | Each test is in exactly one group without per-file annotations. CI runs `--exclude-group=isolation`, then `--group=isolation` as its own step |
| 7 | **Strict types: frozen baseline** (`tests/Arch/strict-types-baseline.txt`) | "Strict types in new files": the 32 files that predate Prompt 03 are listed. The list may only shrink (a frozen copy in the test refuses new entries), and the test fails on a stale entry |
| 8 | **Dynamic `DB::connection` rule as a token scan** over `app/Modules` | Pest arch expectations cannot see call arguments. Literal names and the default connection are allowed. Prompt 05 refines the rule once the resolver exists |
| 9 | **Mobile E2E: 360×640 with the Chrome DevTools "Fast 3G" preset over CDP** (562.5 ms, 1.6 Mbit/s down, 750 kbit/s up) | A repeatable low-bandwidth profile. It is **not** a measurement of Liberian networks (no capacity claim, INF-04). Mobile-only tests use an `@mobile` tag excluded by the desktop project, so nothing is reported as skipped |
| 10 | **axe gate fails on `serious` and `critical`** (WCAG 2.0–2.2 A/AA tags), with negative controls | Prompt 03 task 3. The controls prove the helper fails on a critical (`image-alt`) and a serious (`color-contrast`) violation |
| 15 | **Base images, Playwright and scanner images pinned by digest; weekly scheduled CI run; image cache key includes the ISO week and runner UID/GID** | Security review S-1/S-5: a moved tag cannot change what runs, and the weekly rebuild keeps `apk upgrade` applying Alpine fixes |
| 16 | **The Playwright container mounts the repository read-only** (only its report folder is writable, the local dotenv file is masked) | Security review S-7 |
| 11 | **Pre-commit: a plain git hook** (`scripts/git-hooks/pre-commit`, `make git-hooks`) running Gitleaks in Docker on staged changes | It needs no Python `pre-commit` or `lefthook` install on the host. Docker is already required |
| 12 | **Reports in `docs/evidence/latest/` are git-ignored.** `scripts/evidence.sh NN` copies the small summaries (JUnit, coverage summary, Playwright summary, scanner reports) with a SHA-256 manifest | Large artefacts (HTML report, traces, Clover) go to CI artefacts instead |
| 13 | **Tenant test databases** `alt_tenant_testing_a` / `_b` are created by `docker/mysql/04-test-tenant-dbs.sql` in the test stack only (tmpfs, fresh every run) | Two-tenant fixtures for the isolation suite from Prompt 05. Covered by the existing `alt\_tenant\_%` grant |
| 14 | **Trivy fs includes dev dependencies** (`--include-dev-deps`); `npm audit` uses `--omit=dev` as the prompt says | Build-time packages (Vite) are a supply-chain risk too, and gating them costs nothing today (0 findings) |

## Consequences

- The development containers run the old Debian image until they are recreated: run `make up` once after pulling this change.
- A new HIGH or CRITICAL finding with an available fix turns CI red for every pull request until it is fixed
  (dependency policy: within 7 days) or a time-boxed exception is accepted.
- The isolation step currently holds one `todo` placeholder. It proves nothing and is reported as todo. Prompt 05 populates it.
