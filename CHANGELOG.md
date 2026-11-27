# Changelog

## Unreleased

### Prompt 04 — Application foundation
- Modular structure (ADR 0004): `app/Modules/<Module>/`, module providers from `config('alt.modules')`, `CentralModel`/`TenantModel`. The default connection is now `central` (fixed, no longer read from `DB_CONNECTION`); a `tenant` connection exists without a database until Prompt 05. Migrations split into `database/migrations/central/` and `database/migrations/tenant/`.
- Append-only audit log (`audit_events`, central and tenant) with `AuditLogger::record()`/`recordRead()`, redaction and keyed IP/user-agent hashes; refused by the model, the query builder and MySQL triggers (ADR 0005). MySQL now runs with `--log-bin-trust-function-creators=ON` so the triggers can be created: run `make up` once to recreate the MySQL container.
- Idempotency store (`idempotency_keys`): `idempotent` route middleware, `RunOnce` job middleware, `IdempotencyStore::once()`.
- Money on PHP's `BcMath\Number` (no float): `Money`, `Currency` (LRD, USD from config), `ExchangeRate`, `MonetaryAmounts`, `monetaryRecord()` columns.
- `FileStore` with `{tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}` paths, `file_objects` metadata, 5-minute signed download links bound to user and school; Laravel's local-disk serving switched off (ADR 0006).
- Friendly error pages and problem+json with reference numbers; request IDs; `json` log channel and PII redaction on every channel (`LOG_STACK=json` in `.env.example`).
- `ReportOutput` export pipeline with mandatory `OutputFilter` steps (dompdf 3, OpenSpout 5 — new dependencies), formula-injection guard, exports above school level refused until D-59 (ADR 0007). Publication store skeleton (`publications`, `PublicationReader`, `Publisher`).
- Sensitive-field casts with their own key `ALT_FIELD_ENCRYPTION_KEY`: run `make init` once to add it to your local environment file.
- Arch tests: no binary/blob columns, exports only through `ReportOutput`, public controllers only use `PublicationReader`, models extend the base models, no floats in money code, sensitive fields encrypted.
- Docs: `docs/modules/foundations.md`, ADRs 0004–0007, data-ownership §2.4.

### Prompt 03 — Quality gates, test environment and CI pipeline
- `make test` now runs every gate except the scanners: `make test-fast` (hook tests, Gitleaks, Pint, PHPStan, Pest with coverage, isolation group), then `make e2e`. New targets: `test-fast`, `e2e`, `isolation`, `scan`, `lint`, `stan`, `pest`, `docs-integrity`, `deps-policy`, `git-hooks`, `evidence`.
- Pest groups by directory (`unit`, `feature`, `arch`, `acceptance`, `isolation`), run in parallel. Coverage gate over Clover: 60% minimum for `app/Support` and `app/Modules`, reported n/a while they hold no code.
- New arch rules: no dynamic `DB::connection` names in `app/Modules`; strict types in every new PHP file (baseline of 32 older files, which may only shrink).
- Playwright 1.65.1 with @axe-core/playwright 4.14.1: projects `desktop-chromium` and `mobile` (360×640, Fast 3G over CDP). The axe gate fails on serious and critical violations and has negative controls. Smoke test on the welcome page.
- Test stack: tenant test databases `alt_tenant_testing_a`/`_b` on tmpfs, pinned Playwright image, health-gated start.
- App image rebased on `php:8.4.28-fpm-alpine`: Trivy found 249 unfixed HIGH/CRITICAL findings in our image on Debian bookworm and 0 on Alpine (ADR 0003). Run `make up` once to recreate the dev containers.
- Scanners in containers pinned by tag and digest, with a positive control for Gitleaks: Gitleaks 8.30.1 (history, and staged changes via the pre-commit hook), Trivy 0.76.2 (fs, config, image at HIGH/CRITICAL; exceptions only in `.trivyignore`, time-boxed), `composer audit`, `npm audit --omit=dev --audit-level=high`.
- D-06 forbidden frontend dependency check (`alpinejs`, `bootstrap`, `jquery`, `react`, `vue`, `@inertiajs/*`).
- GitHub Actions `ci.yml`: 9 jobs, actions pinned to commit SHAs, read-only permissions, no secrets, no deployment job.
- GitHub repository `Michaelsuah/sms2.0` (public): CI green on PR #1; PR #2 adding `jquery` fails CI and is blocked; branch protection on `main` applied (9 required checks bound to GitHub Actions, strict, admins included, 0 reviews per Q-095, no force-push or deletion).
- Review fixes: digest pins, suppression and allowlist guards, Gitleaks positive control, weekly scheduled run, read-only Playwright container, coverage-gate mapping check, npm alias check, full ICU data.
- Docs: `docs/engineering/{quality-gates,dependency-policy,branch-protection}.md`, ADR 0003. `scripts/evidence.sh` copies the latest output summaries into the evidence folders.

### Prompt 02 — Claude Code development framework
- Validated against Claude Code 2.1.332: 22 agents, 29 skills, 19 commands and 6 rules load. One invalid settings rule removed (`Write(./docs/architecture/**)`; Edit rules cover all editing tools).
- Guard hooks hardened. They now fail closed (exit 2 plus `onFailure: block`) where they used to fail open. A pipefail/SIGPIPE matching bug is fixed. Git rules also match `git -C …`. Deployment authorization records count only when committed; editor and recognised shell writes to that folder are blocked (not airtight: the human confirms every remote command). Coverage is wider for secrets, remote access, destructive commands, governance files and D-54.
- Jitsi Bash guard narrowed (Q-092, approved). D-54 is now also enforced by a file-content guard and `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`.
- `tests/hooks/run.sh`: 152 JSON fixtures plus a live Pint check and a self-test against vacuous passes, run by `make test` (also `make test-hooks`, `make test-hooks-live`).
- PostToolUse formatter targets this checkout's dev container and never blocks.
- Laravel Boost v2.10.4 (dev only) as a local MCP server. Tinker and RecordRule are excluded; it is off outside the dev app container and the browser-log route is off (ADR 0002).
- Contributor guide: `docs/engineering/claude-code-framework.md`.

### Prompt 01 — Architecture review and implementation blueprint
- Read-only extractor for the architecture document (`scripts/planning/extract_docx.py`); its output stays git-ignored.
- Requirements catalogue verified against v1.4: 248 rows (69 added, 157 corrected, none removed); every section mapped; decision trace corrected.
- New plans: data ownership (`docs/database/`), security and authorization (`docs/security/`), integration register, acceptance gates, traceability matrix skeleton.
- Risk register: a source for every external input; EV-23 to EV-26 added.
- 89 open questions logged (Q-005 to Q-093) and acknowledged by AfroLandTech on 2026-11-26. The prompt amendment patch was approved and applied to 34 prompt files.
- `tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php` fails if the document changes.

### Prompt 00 — Laravel project and Docker development environment
- Laravel 13 project with Livewire 4, Tailwind and Vite.
- Development and isolated test stacks: PHP-FPM, Nginx, MySQL 8.4, Redis, queue, scheduler, Vite, Mailpit.
- Central database, three empty demo tenant databases and a least-privilege database user.
- Pest, Pint and Larastan (level 5) behind `make test`; live stack checks behind `make verify`.
