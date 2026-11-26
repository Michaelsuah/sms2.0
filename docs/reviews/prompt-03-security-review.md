# Prompt 03 — Independent security review (quality gates and CI)

- **Reviewer:** security-engineer (independent review, governance rule 9)
- **Date:** 2026-11-26
- **Scope:** `git diff main...prompt/03-quality-gates-ci` (commit `724ad7b`), 50 files
- **Spec:** `planning/prompts/PROMPT_03_QUALITY_GATES_AND_CI.md` §10 (CI has no production secrets; scanners fail on HIGH/CRITICAL; every exception time-boxed; forbidden-dependency check active)
- **Requirements:** SEC-07, SEC-02 (Gitleaks part), OPS-02, UI-03 (axe part), TEN-06 (isolation group only)
- **Architecture:** §18 (security), §18.5 (vulnerability and dependency management, key management), §27 "Ongoing / Cross-Phase", §33.6; D-05, D-06, D-11, D-54
- **Method:** I only read the code. Docker was not running, so I ran no `make`, Docker or scanner commands. I did not read `.env` or `docker/secrets/*`, and a hook also blocked access to the `*.example` secret templates. The only network call was `git ls-remote` against the three public `actions/*` repositories, to check the pinned SHAs. Scanner results (Gitleaks history, Trivy fs/config/image 0 HIGH/CRITICAL on `php:8.4.28-fpm-alpine`, composer/npm audit clean) come from the caller's local run. I did not reproduce them. The workflow has **not** run on GitHub yet, so AC2 is unproven.

## Verdict

**Pass with should-fix items. No blocking findings.**

All four §10 requirements are met in substance:

- The workflow has no secrets, no `pull_request_target`, top-level `contents: read`, `persist-credentials: false` everywhere, and no deployment job.
- Trivy runs with `--severity HIGH,CRITICAL --exit-code 1`. The only Trivy exception file is `.trivyignore`, and a test checks every entry for a reason, an acceptor and an expiry of at most 90 days.
- `make deps-policy` runs in CI and in every Pest run.

There are two kinds of gap:

1. **Bypass channels around "exceptions only in `.trivyignore`".** Inline `trivy:ignore`, `gitleaks:allow`, `.gitleaksignore`, composer `audit.ignore`, and changes to the Gitleaks allowlist are not guarded.
2. **Supply-chain and coverage gaps.** The scanner and base images are pinned by mutable tag, not digest. Most runtime images are never scanned. There is no scheduled scan.

None of these lets a production secret reach CI, and none makes the current gate fail open on today's tree. They should be closed or recorded before Prompt 05 starts adding security-critical code (S-1 to S-4 at least). The workflow's first run on GitHub (AC2) is still outstanding evidence.

Verified as correct:

- `actions/checkout@3d3c42e…` = `v7.0.1`, `actions/cache@55cc834…` = `v6.1.0` and `actions/upload-artifact@cf430e0…` = `v7.0.2`. Checked with `git ls-remote` against the tags.
- No scanner gets the Docker socket. Trivy scans a `docker save` tarball, and the repo is mounted `:ro`.
- The cached app image (`dev` target) contains no repository content or secrets. It copies only `php.ini` and `xdebug.ini`, and `.dockerignore` excludes `.env*` and `docker/secrets`. So the CI-only `.env` and passwords from `make init` are not in the cache.
- None of the uploaded artifact paths (`docs/evidence/latest/{pest,coverage,playwright,security}`) contains `.env`, `APP_KEY` or `docker/secrets`. Gitleaks runs with `--redact`.
- `.npmrc` sets `ignore-scripts=true`, which removes npm lifecycle-script execution during `npm ci`.
- The `make init` values are random and CI-only (`bin/init-local.sh`).
- The pre-commit hook fails closed when Docker is not running.
- `scripts/apply-branch-protection.sh` validates `OWNER/REPO`, prints the request and needs a typed `yes`. It uses no `eval` and prints no token.

## Blocking

None.

## Should-fix

### S-1 Scanner images are pinned by mutable tag, not digest (§18.5)
- **Where:** `scripts/scanner-versions.env:3-4`. `tests/Unit/Engineering/QualityGateConfigurationTest.php:29-33` enforces only `:vX.Y.Z`.
- **Scenario:** Docker Hub tags can be overwritten. Trivy itself was hit by a supply-chain compromise in 2026: release and action tags were hijacked and malicious images were published under version tags. A re-pushed `aquasec/trivy:0.76.2` or `zricethezav/gitleaks:v8.30.1` runs with network access and a read-only mount of the whole working tree (`scan.sh:22,28`, `pre-commit:14`). That includes the developer's local `.env` and, through `$PWD`, `docker/secrets/*.txt`, because skip-dirs limits scanning, not reading. In CI it could also simply report "clean" and neuter the gate. The values in CI are throwaway, but on a developer machine the same images read the local stack's secrets. ADR 0003 decision 4 applies "a moved tag cannot change what runs" to Actions but not to these images.
- **Fix:** Pin `image:tag@sha256:<digest>` in `scanner-versions.env`, and tighten the test regex to require `@sha256:[0-9a-f]{64}`. Update digests under the monthly cadence in `dependency-policy.md`. Optionally mount only what each scanner needs: Trivy fs needs the lockfiles and Dockerfiles, and Gitleaks needs `.git` plus `.gitleaks.toml`, so neither needs the full tree.

### S-2 Exceptions can bypass `.trivyignore` and the Gitleaks allowlist without any test failing (PROMPT_03 §10 "every exception time-boxed"; §18.5)
- **Where:** `scripts/scan.sh:22-25,35-43`, `.gitleaks.toml:9-14`, `.trivyignore`, `QualityGateConfigurationTest.php:35-59,105-109`.
- **Scenario:** A PR can silence a finding with no expiry and no acceptor in five ways:
  - (a) A `# trivy:ignore:AVD-DS-xxxx` comment in a Dockerfile. `trivy config` honours inline ignores.
  - (b) A `.gitleaksignore` file at the repo root. Gitleaks loads it automatically from the source directory.
  - (c) A `gitleaks:allow` comment on the offending line.
  - (d) `config.audit.ignore` / `audit.abandoned` in `composer.json`, or `audit-level` / `omit` in `.npmrc`. These relax `composer audit` and `npm audit` without touching `scan.sh`.
  - (e) Widening the `[[allowlists]]` paths or regexes in `.gitleaks.toml`. No test checks this file.
- **Fix:** Extend `QualityGateConfigurationTest`:
  - Fail if `.gitleaksignore`, `.trivyignore.yaml` or `trivy.yaml` exists.
  - Fail if any tracked file outside `tests/` contains `trivy:ignore` or `gitleaks:allow`.
  - Fail if `composer.json` has `config.audit.ignore`.
  - Pin `.npmrc` to an exact expected content.
  - Snapshot the `.gitleaks.toml` allowlist, so a change must update the test and gets visible review.
  - Record in `dependency-policy.md` that these are forbidden.

### S-3 Gitleaks allowlists whole files (`.env.example`, `docker/secrets/*.example`) (§18.5 key management, SEC-02)
- **Where:** `.gitleaks.toml:9-14`.
- **Scenario:** The most common real-world leak is copying `.env` over `.env.example`, or pasting a real provider key there as an "example". These are exactly the files that are fully exempt, so the full-history scan and the pre-commit hook both pass. From Prompt 04 onward, provider keys (SMS, payments, mail) will be added to `.env.example`.
- **Fix:** Replace the path allowlist with a targeted one: `regexes` or `stopwords` that match only the placeholder values actually used (for example `change-me`, empty values, `base64:` followed by nothing). Use `regexTarget = "line"` scoped to those paths, so a real-looking key in the file is still reported. Then add a negative test: a fixture line with a realistic fake key in a file named `.env.example` must be flagged. Run it against the Gitleaks container in the scanner step, not from Pest.

### S-4 Trivy image gate covers only `sms20-app:dev`. The other images and the `prod` target are unscanned and the gap is unrecorded (§18.5, SEC-07)
- **Where:** `scripts/scan.sh:45-51`. Images from `compose.yaml:43,62,80,91`, `compose.dev.yaml:11,25,37` and `compose.test.yaml:31`, and the Dockerfile `prod` stage `docker/php/Dockerfile:47-49`.
- **Not scanned:** `nginx:1.30.8-alpine`, `mysql:8.4.13`, `redis:7.4.12-alpine`, `maptiler/tileserver-gl-light:v5.7.0`, `node:22.23.5-alpine` (Vite), `axllent/mailpit`, `phpmyadmin`, `mcr.microsoft.com/playwright`, `composer:2.11.3`, and the scanner images themselves.
  - nginx, MySQL and Redis are likely production components (Prompt 43 decides native vs containers, D-05).
  - The `prod` stage has the same OS layer as `dev` minus Xdebug. Its PHP packages are a subset of what `trivy fs --include-dev-deps` already covers, so the residual gap there is small. But it is never built, so its `COPY .` content is never secret-scanned (see N-4).
  - `.github/workflows/*` and `compose*.yaml` get no misconfiguration scanning, because Trivy config does not cover Actions workflows.
- **Fix:**
  - (a) Add `trivy image --scanners vuln <tag>` for the backend images. Trivy can pull from the registry itself, with no socket needed. At minimum cover nginx, MySQL and Redis, plus `node` because it runs build-time code.
  - (b) Record the remaining gaps (dev and test-only tools) as an accepted, dated scope limitation in ADR 0003 or `docs/engineering/quality-gates.md`, with a revisit at Prompt 43.
  - (c) Consider `zizmor` and/or `actionlint` as a pinned container for `.github/`.

### S-5 No scheduled scan, and the CI image cache never refreshes on its own (§18.5 "within 7 days"; OPS-02)
- **Where:** `.github/workflows/ci.yml:8-13` has no `schedule:` trigger. Also `ci.yml:40` and `.github/actions/setup-stack/action.yml:17`, where the app image key is `hashFiles('docker/php/**','compose.yaml')`.
- **Scenario:** The 7-day fix SLA in `dependency-policy.md` depends on detection, but scanners run only on PRs and pushes. With no PRs, a new CVE in `main`'s lockfiles or image is not seen. The cached image is also rebuilt only when `docker/php/**` changes, and a cache that is used regularly is never evicted. So `apk upgrade` (Dockerfile:16) stops applying fixes after the first build on `main`. When the Trivy DB learns a new Alpine CVE, every PR goes red, and nothing in the workflow rebuilds the image to pick up the fixed package.
- **Fix:** Add `schedule: - cron: '…'` (weekly) and run at least the `image` and `security` jobs. Add a time component to the image key, for example `app-image-${{ runner.os }}-<ISO week>-${{ hashFiles(...) }}`, computed in a step. Also pin `FROM php:8.4.28-fpm-alpine@sha256:…` and `composer:2.11.3@sha256:…` (Dockerfile:7,9), so the base can only change through a reviewed PR.

### S-6 Required checks can be satisfied by any status source, and gate files have no code-owner protection (§18.5, governance rule 9)
- **Where:** `scripts/apply-branch-protection.sh:13-25`, `docs/engineering/branch-protection.md:37-69`.
- **Scenario:**
  - (a) The `checks` entries have only `context` and no `app_id`. Any actor or integration with `statuses: write` can post a green commit status named `Security scanners` and satisfy the rule.
  - (b) A PR can weaken the gate itself, for example by editing `scan.sh`, `.gitleaks.toml`, `.trivyignore`, `scanner-versions.env`, `tests/coverage-thresholds.json`, `ci.yml` or `phpunit.xml`, and the PR runs its own modified workflow. One approving review from anyone with write access is enough. Governance rule 9 requires an independent code-reviewer plus security review for infrastructure, and nothing encodes that.
  - (c) `require_last_push_approval` is not set, so the approver need not have seen the final push. `dismiss_stale_reviews` partly covers this.
- **Fix:**
  - Add `"app_id": 15368` (GitHub Actions) to each check in the script, and say so in the doc.
  - Add `.github/CODEOWNERS` covering `.github/`, `scripts/`, `.gitleaks.toml`, `.trivyignore`, `.npmrc`, `docker/`, `compose*.yaml`, `tests/coverage-thresholds.json`, `phpunit.xml` and `tests/Acceptance/`. Set `require_code_owner_reviews: true` and `require_last_push_approval: true`.
  - Add a "Repository Actions settings" section to the doc:
    - default `GITHUB_TOKEN` permissions read-only;
    - "Allow GitHub Actions to create and approve pull requests" off;
    - allowed actions restricted to `actions/*`, with "require full-length SHA pinning" on;
    - fork PR workflows need approval (or stay disabled, the private-repo default);
    - secret scanning and push protection on, if the plan includes it;
    - artifact retention 30 days.
- **AfroLandTech decision needed:** With `enforce_admins: true` and 1 required review, a single maintainer cannot merge their own PRs, because GitHub does not count self-approval. Confirm that a second reviewer account exists, or accept a documented alternative. Do not drop the review requirement silently.

### S-7 The Playwright container has a read-write mount of the whole repository, including `.env` and the host-executed hook path (§18; container hardening)
- **Where:** `compose.test.yaml:37-38` (`volumes: [".:/work"]`; only `docker/secrets` is masked).
- **Scenario:** The container runs third-party npm code (`@playwright/test`, `@axe-core/*`, the reporters) and has internet egress, because `frontend` is not an internal network. Two consequences:
  - It can read `/work/.env` (`APP_KEY`, `DB_PASSWORD`).
  - It can write to files the host later executes: `scripts/git-hooks/pre-commit` (the active `core.hooksPath` after `make git-hooks`), `Makefile`, `scripts/*.sh`, `tests/hooks/*`. That is container-to-host code execution on the developer's machine at the next `git commit` or `make`.

  `cap_drop: [ALL]` and `no-new-privileges` do not help, because this is plain file write by the same UID. The `vite` service in `compose.dev.yaml:16` has the same pattern, which predates this prompt but is worth fixing in the same change.
- **Fix:**
  - Mount the repo `:ro` and give a writable bind only for `docs/evidence/latest/playwright` (and `test-results` if separate).
  - Mask `.env` (for example a tmpfs or `/dev/null` bind over `/work/.env`). Playwright needs only `BASE_URL`.
  - Optionally put Playwright on an internal network shared only with `web`. That also enforces the "no test may depend on the public internet" comment in `playwright.config.ts:25`, which today rests on `serviceWorkers: 'block'` alone.

## Nit

- **N-1 Trivy cache churn and cache scope.** `ci.yml:150-154` saves a new `trivy-db-${run_id}` entry on every successful security run, roughly 50 to 100 MB each. In a busy period this pushes against the 10 GB repo cache limit and can evict the `app-image-*` and `deps-*` entries, which forces rebuilds and adds `fail-on-cache-miss` noise. Use a daily key (`trivy-db-<YYYY-MM-DD>`) with the same restore prefix. On poisoning: GitHub cache scoping means PR and fork runs write only to their own `refs/pull/N/merge` scope, and `main` restores only `main` entries. A PR therefore cannot poison the image, deps or Trivy cache used by `main`. This holds as long as `pull_request_target` and `workflow_run` stay absent, which the test enforces for the former. Also add `workflow_run` to the forbidden list in `QualityGateConfigurationTest.php:80-87`.
- **N-2 Deps cache is saved after untrusted-in-PR code runs.** `setup-stack/action.yml:26-31`: on a cache miss, `vendor/` and `node_modules/` are saved in the post step, after tests and builds have run with a read-write bind mount. On `main` that code is already merged, so the incremental risk is low. The containers also never see `ACTIONS_RUNTIME_TOKEN`, so a Cacheract-style key overwrite is not reachable from inside Docker. Optionally, split `actions/cache/restore` and `actions/cache/save`, and save right after `make deps`, before any test code runs.
- **N-3 Artifact contents.** `playwright.config.ts:23-24` keeps traces and screenshots on failure, and the HTML report (`ci.yml:134`) embeds traces with request headers and cookies (`laravel_session`, `XSRF-TOKEN`) and page HTML. The values are CI-throwaway, and `APP_DEBUG=true` pages in Laravel 13 do not render `APP_KEY`. Acceptable now. Revisit once E2E uses seeded realistic fixtures, because traces would then carry fake but structured personal data. Under privacy-by-design (§18), keep the 30-day retention and never use real data (rule 50-testing). Add `if-no-files-found: warn` explicitly on `security-reports` (`ci.yml:163-169`) for consistency.
- **N-4 `.dockerignore` does not exclude `.cache/`, `.github/` or `scripts/`.** A future `prod` build (`Dockerfile:48`, `COPY . /var/www/html`) would ship the Trivy DB cache and any leftover `.cache/sms20-app.tar` or `.cache/ci/sms20-app.tar.gz` (hundreds of MB) into the image. `.cache/` also inflates the build context of every `make build`. Add `.cache`. Enable the image secret scanner (`--scanners vuln,secret`) when `prod` starts being scanned.
- **N-5 `prod` stage `--chown=app:app` (`Dockerfile:48`) fails if the base stage reused an existing group for `GID`** (`Dockerfile:26-30`, where the group is not named `app`). Separately, if `GID` matches a privileged group (for example `0` when `make` runs as root), the `app` user joins it. Make the reuse branch refuse `GID=0`, and use `--chown=${UID}:${GID}` in `prod`.
- **N-6 Trivy fs/image use `--scanners vuln` only, and Gitleaks scans history only.** This is a deliberate split (Gitleaks owns secrets), but uncommitted working-tree files are covered only by the pre-commit hook, which `--no-verify` bypasses. CI's full-history scan is the real backstop, which is fine. State that split explicitly in `quality-gates.md`.
- **N-7 `--skip-dirs` absolute paths** (`scan.sh:33`). Confirm from the stored `trivy-fs.txt` evidence that `vendor/` and `node_modules/` were actually skipped. Trivy's matching of absolute skip paths against the scan root has changed between versions. If they were not skipped, the result is still correct (same packages), but the evidence should show which targets were scanned.
- **N-8 Forbidden-dependency check covers direct dependencies only** (`ForbiddenFrontendDependenciesTest.php:58-61`). A transitive `jquery` pulled in by a plugin would pass. This matches the prompt wording ("at the root") and D-06 governs what we choose, so it is acceptable. Consider a warning-only listing of transitive hits for review.
- **N-9 `apply-branch-protection.sh` uses `PUT`, which replaces the whole classic protection** (`:31`). Any setting added by hand in the UI, such as signed commits or code-owner reviews, is silently removed on re-run. Say so in the confirmation prompt, or `GET` first and show a diff.

## Closure tracking

| ID | Severity | Owner | Closure evidence expected |
|---|---|---|---|
| S-1 | Should-fix | devops-engineer | Digest-pinned `scanner-versions.env`; tightened test |
| S-2 | Should-fix | devops-engineer | Tests rejecting inline ignores, `.gitleaksignore`, composer `audit.ignore`; `.npmrc` pinned |
| S-3 | Should-fix | devops-engineer | Targeted allowlist; negative fixture flagged by Gitleaks |
| S-4 | Should-fix | devops-engineer | Backend images in `scan.sh trivy`, or dated scope record in ADR 0003 |
| S-5 | Should-fix | devops-engineer | `schedule:` trigger; time-bucketed image key; digest-pinned `FROM` |
| S-6 | Should-fix | devops-engineer + **AfroLandTech decision** (reviewer account) | `app_id` in script; CODEOWNERS; Actions-settings section |
| S-7 | Should-fix | devops-engineer | Read-only repo mount and `.env` masked for Playwright (and Vite) |
| N-1 to N-9 | Nit | devops-engineer | At the engineer's discretion; note dispositions in the Prompt 03 report |

Open evidence, not a finding: AC2 (all CI jobs green on a GitHub PR) and the §13 manual `jquery` PR check have not run, because the workflow has not yet run on GitHub. Prompt 03 must not be reported as complete until that evidence is in `docs/evidence/PROMPT_03/`.
