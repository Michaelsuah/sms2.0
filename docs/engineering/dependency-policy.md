# Dependency policy

Prompt 03 task 5. Requirements: SEC-07 (§18.5 "Vulnerability & dependency management"), OPS-02 (§27 "Ongoing /
Cross-Phase": dependency updates from Phase 0 onward). Frontend stack: D-06.

## What counts as a dependency

- PHP packages (`composer.json` / `composer.lock`) and npm packages (`package.json` / `package-lock.json`).
- Container images: `docker/php/Dockerfile` (PHP, Composer, phpredis, Xdebug), the images in `compose*.yaml`,
  the Playwright image, and the scanner images in `scripts/scanner-versions.env`.
- GitHub Actions in `.github/`, which are pinned to full commit SHAs.

Versions are always pinned: exact image tags, committed lockfiles, and an exact `@playwright/test` version that
matches the Playwright image (checked by a test).

## Cadence

| What | When | How |
|---|---|---|
| Security fixes for a HIGH or CRITICAL finding (Trivy, `composer audit`, `npm audit`) | **Within 7 days** of the finding, sooner if exploited | Branch `deps/security-<id>`, full suite (`make test`, `make scan`), PR with the normal review |
| Routine updates (patch and minor versions, base images, actions) | **Monthly**, first week of the month | Branch `deps/YYYY-MM`, `composer update`, `npm update`, refresh image tags and action SHAs, full suite, PR |
| Major versions (Laravel, Livewire, PHP, Node, MySQL, Tailwind, Vite) | Planned, never mixed with feature work | Own branch, ADR if a decision changes, full suite, PR |
| Alpine OS packages in the app image | Every image rebuild (`apk upgrade` in the Dockerfile) and at least monthly | `make build`, `make scan` |
| Development-only npm packages | Monthly | `npm audit` without `--omit=dev` is reviewed by hand. Trivy fs already gates dev packages at HIGH and CRITICAL |
| Annual external security review | Before national scale (§18.5) | Prompt 42 |

Every upgrade goes on a branch and passes the full suite (`make test`, `make scan`) before merge. It is never
committed straight to `main`.

## Gates in CI

- `composer audit --locked` and `npm audit --omit=dev --audit-level=high` fail the `Security scanners` job.
- Trivy `fs` (lockfiles, dev packages included), `config` and `image sms20-app:dev` fail at HIGH or CRITICAL.
- **Exceptions** exist only in `.trivyignore`. Each needs one entry per finding, a comment giving the target, the
  reason, who accepted it and the date, and `exp:YYYY-MM-DD` at most 90 days ahead. Trivy ignores an expired entry,
  so the scan fails again. Blanket switches such as `--ignore-unfixed` are not allowed, and a test checks for them.
- Gitleaks scans the whole git history in CI and in `make test-fast`, and staged changes in the pre-commit hook
  (`make git-hooks`).

## Scope of the scanners (recorded 26 November 2026)

| Scanned and gating | Scanned, informational only (`scripts/scan.sh images`) | Not scanned yet |
|---|---|---|
| Git history and staged changes (Gitleaks); `composer.lock` and `package-lock.json` including dev packages, Dockerfiles, `sms20-app:dev` (Trivy); composer and npm advisories | The upstream images in `compose*.yaml` (nginx, MySQL, Redis, Node, Mailpit, phpMyAdmin, TileServer, Playwright). On 26 Nov 2026: nginx 0, MySQL 35 (gosu and bundled Python), Node 10, Redis 2 HIGH/CRITICAL. All are on their newest patch tags, so only upstream rebuilds fix them | The `prod` build target (Prompt 43 decides the production runtime); GitHub workflow misconfiguration (no linter such as actionlint or zizmor yet); the host OS (Prompt 39) |

Gitleaks covers secrets. Trivy runs only its vulnerability and misconfiguration scanners, not its secret scanner,
so the two do not overlap. Making the upstream images a blocking gate, and adding a workflow linter, are open for
Prompts 38/39 (security hardening and infrastructure).

## Forbidden frontend packages (D-06)

The stack is Blade, Livewire, Tailwind and the Alpine.js bundled with Livewire. These packages may not appear in
any dependency section of `package.json` (or at the root of `package-lock.json`), including under an npm alias
(`"x": "npm:jquery@…"`): `alpinejs`, `bootstrap`, `jquery`, `react`, `vue`, `@inertiajs/*`. Only direct
dependencies are checked; a transitive copy would show up when `package-lock.json` is reviewed. Enforced by `tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php`
(`make deps-policy`, and part of every Pest run).

## Adding a dependency

1. Check that nothing already in the stack does the job, and that it fits D-06 and the architecture.
2. Check its licence and maintenance status. Never add a paid or external runtime service without AfroLandTech
   approval (governance rule 5).
3. Add it pinned, then run `make test` and `make scan`. Mention it in the PR description and in the CHANGELOG.
