# Changelog

## Unreleased

### Prompt 12 — Central Platform administration, school onboarding and provisioning
- Modules `app/Modules/Onboarding` and `app/Modules/PlatformAdmin` (ADR 0017). Central tables `school_categories`, `school_levels`, `onboarding_records`, `school_profiles`, `school_profile_levels`, `school_profile_history`, `principal_contacts`, `provisioning_runs`, `provisioning_steps`, `profile_change_requests`, `support_sessions`, `central_account_activations`; tenant tables `school_settings`, `document_number_patterns`, `student_id_sequences`, `account_activations`; `activation_required` on central and school users; `tenants.school_code` → `schools.code` foreign key (P10-F1).
- Onboarding workflow Draft → Submitted → Approved → Provisioning → Provisioned / Rejected. Applications only create drafts (AC1). The approver is never the preparer or submitter (D12-1). Duplicate-name warning (Q-026).
- `ProvisionSchool`: 12 idempotent, resumable steps on the queue, with a step log in the UI; every §9.9 artefact; academic structure (Prompt 15) and the initial SMS allocation (Prompt 18) recorded as pending hooks; grading rules never created; refuses to adopt an existing database.
- First School Administrator invited by email with a single-use activation link; D6-5 closed: invited and factor-reset privileged accounts can set up two-step login only in the browser session that opened their link (P06-F6, P06-F11, P06-F17). `onboarding:reinvite` for expired invitations.
- Platform console: schools with search and county/district/category/level/status filters and county/district totals (placeholders name the prompt for missing figures); school page with lifecycle, database status, features, profile, change requests, audit and support log; categories and levels; change requests; monitoring with backups and restores (P11-F8); platform audit; read-only configuration. New lists use the DataTable (P09-F2).
- Support sessions persisted (AUZ-05, P05-F2): reason, 1–120 minutes, read-only, owner-only, audited in both logs, closed on time (`support:close-expired`); the school sees them at `school/support-access` (P07-F2).
- School side: read-only profile, change requests (applied by AfroLandTech, dated Principal history), "This profile is correct" completes the setup step. `TransferDirectory` (name, code, county, district only).
- Permission catalog v3: `onboarding.manage`, `onboarding.approve`, `onboarding.contacts_view` (D12-2). Feature catalog v4: Tenant & School Management released as pilot. Menus accept "any of" permissions.
- Test fixtures register real registry schools; the E2E school code is `01001001`. The browser test stack adds Mailpit and the queue worker.
- Docs: ADR 0017, `docs/modules/onboarding.md`, runbook `docs/runbooks/onboard-a-school.md`, guide `docs/guides/platform-admin-onboarding.md`, decisions `docs/decisions/2026-12-02-prompt-12-decisions.md`, open questions Q-123–Q-126.

### Fix — sign-in no longer fails with "Your browser did not send its device details"
- Cause: the device installation ID (§14.6.1, AUT-04) came only from the Vite JavaScript bundle, so sign-in failed whenever the bundle could not load (page opened as `localhost` while Vite allowed only `127.0.0.1`, the Vite dev server stopped, a stale `public/hot`).
- `window.altDevice` now comes from one static same-origin file, `public/js/device.js`, loaded by `<x-alt.device-script />` in `<head>` before the bundle (auth and app layouts); the login form reads the details at start-up and again just before submitting; Vite accepts both loopback origins. Server-side device enforcement is unchanged.
- Tests: `tests/Feature/Identity/DeviceDetailsIndependentOfBundleTest.php`; Playwright test that blocks the whole bundle and still signs in (fails without the fix). Review: `docs/reviews/fix-device-details-security-review.md` (pass).

### Prompt 11 — Backup, restore, monitoring and KVM 4 provisioning baseline (Phase 0 exit)
- Backup agent `infra/backup` (ADR 0014) in its own image `docker/backup/Dockerfile` (MySQL 8.4.13 tools, signed `mysqlbinlog` 8.4.8, restic 0.20.0): nightly logical backup of the central database and of every school (one export job and one artefact per school), binlog streaming and 15-minute off-server shipping, file storage nightly with a weekly full run, retention 14/8/12 per database, pre-deployment central backup, encrypted by restic before leaving the host. Local off-server stand-in: `offsite` rest-server on its own network.
- Least-privilege MySQL accounts `alt_backup`, `alt_restore` (only `alt_restore_*`), `alt_monitor` (`docker/mysql/06-backup-users.sh`, `make backup-accounts`); new local secrets from `make init`.
- Central tables `backup_runs`, `export_jobs`, `restore_drills`, `issuance_holds`. Module `app/Modules/Backup`: tenant export pipeline core (manual exports refused until Prompt 13), `backup:restore-tenant` (isolated restore + checksums, smoke login, decryption check, RTO/RPO), `backup:status`, `backup:assert-recent`.
- Q-023 safe default: every central dump ends with an issuance hold; registry code allocation is refused until `registries:release-issuance-hold` releases it with evidence (counters forward only, audited).
- Monitoring (ADR 0015): `compose.monitoring.yaml` (Prometheus, Alertmanager, node/mysqld/redis/blackbox exporters, no published ports), `infra/monitoring` rules for every §19.2.4 signal and the §19.2.5 triggers, application metrics textfile (`monitoring:write-metrics`, `RecordRequestMetrics` middleware). Every alert has a firing and a quiet promtool test; live drill `make monitoring-drill`.
- KVM 4 provisioning `infra/kvm4` (ADR 0016): idempotent bash with `--plan`, authorization-record gate, D-54 guard, templates for SSH/UFW/fail2ban/unattended upgrades, MySQL, Redis, PHP-FPM, Nginx + certbot, Supervisor (six queues), scheduler, logrotate, backup timers and monitoring.
- Tests: `make backup-test`, `make monitoring-test`, `make infra-test` (new CI job), Prompt 11 acceptance suite, feature, arch and isolation tests; restore drill evidence in `docs/evidence/dr/`; Phase 0 exit `docs/evidence/PHASE_0_EXIT.md`.
- **Existing dev stack:** `make init`, `make migrate`, `make backup-accounts`, then `make up`.
- Docs: ADRs 0014–0016, runbooks (kvm4-provisioning, backup-and-restore, restore-single-school, restore-full-platform, backup-key-management, monitoring-alerts), `docs/modules/backup-monitoring.md`, `docs/decisions/2026-12-02-prompt-11-decisions.md`, open questions Q-120–Q-122.

### Prompt 10 — County, district and school registries, permanent codes and governance assignments
- Registry module `app/Modules/Registry` (ADR 0013): central tables `countries` (Liberia seeded as the country reference), `counties`, `districts`, `schools`, `code_counters`, `school_district_assignments`, `governance_assignments`, `governance_assignment_history`, with CHECK constraints on code format, sequence and limits.
- Codes generated per §8.5 (2 / 5 / 8 digits, strings, leading zeros kept) from per-parent counters locked with `SELECT … FOR UPDATE`; never typed, never changed, never reused; deactivated records keep their codes. 99-district hard limit per county (D-52), 99 counties and 999 schools per district refused, with near-limit warnings (configurable thresholds, Q-022). Concurrency test: 50 parallel processes → 50 unique sequential codes (schools and districts).
- Redistricting by dated assignment with full history (D-39); `CurrentDistrict::currentDistrictOn()` / `asOf()`; renames change only the name; merges and splits by new districts and reassignment.
- Governance assignments (§8.6.4): dates, reason, assigning user; acting scope with a mandatory end date, given to the next-level officer; Ministry assignments require the authorization reference (D-70); history; vacancy detection on the screen and `registries:flag-vacancies` (daily). `RegistryGeoAssignments` feeds `GeoScope` and replaces Prompt 07's `NoGeoAssignments` stub; scope changes apply immediately. First real governance repository `ScopedSchools` (scope by the as-of-date district).
- `registries:import-counties` (file order, `expected_code` check, `--dry-run`) and `database/seeders/data/counties.example.csv` (EV-05 warning; refused outside local/testing). No county list is seeded.
- `StudentIdPrefix::fromSchoolCode()` (06001001 → 06-01-0001) for Prompt 16.
- Platform screens under `/platform/registry` (counties, districts, schools, history) and `/platform/governance/assignments`, labelled "AfroLandTech-maintained registry" (EV-05). Feature catalog version 3: `platform.geography` and `governance.assignments` in Pilot.
- Tests: Prompt 10 acceptance suite (AC1–AC5), unit, feature and isolation tests; permission matrix +8 routes.
- **Existing dev database:** run `make migrate` and `make artisan cmd="features:sync"`, then set Global Registries & Codes and Governance Assignments to Pilot on the catalog screen.
- Docs: ADR 0013, `docs/modules/registries.md`, `docs/decisions/2026-12-01-prompt-10-decisions.md`, open questions Q-115–Q-118.

### Prompt 09 — AfroLandTech design system, component library and dashboard layouts
- Design tokens in `resources/css/app.css` (Tailwind v4 `@theme`): provisional brand palette (Q-113), status colour triples, 44px touch size, system fonts, a single visible focus style, reduced motion, print rules; AA contrast checked by a unit test (`docs/design/tokens.md`).
- `x-alt.*` component library (`resources/views/components/alt/`, ADR 0012): app/auth/public/print layouts, responsive sidebar, topbar, domain switcher, breadcrumbs, page header, card, stat card, badge (text + icon), alert, empty state, skeleton, tabs, dropdown, modal and drawer (focus trap and restore), stepper, timeline, pagination, form fields (searchable select, date, money as text, file with limits, choice groups), Lucide icon component (vendored SVGs, `make icons`), SweetAlert2 confirmation (lazy-loaded; the server authorizes again), and AfroLandTech's own Toastr-style toasts (D9-2: toastr needs jQuery). Flux UI not used (licence "proprietary", Q-114).
- Livewire `App\Livewire\Ui\DataTable` base: debounced search (never in the URL), validated sort and filters, rows per page, pagination, server-side select-all, fail-closed bulk actions, card view on phones, arrow-key row navigation.
- Dashboard module `app/Modules/Dashboard`: the home of every domain is the role dashboard for the 12 §30.2 groups (plus a neutral fallback); widgets need permission + feature state + assignment/geographic scope; placeholders "Coming in Prompt NN" only in local (`ALT_UI_DEV_PLACEHOLDERS`). Dashboard catalog entry moved to pilot (catalog v2, D9-1; Prompt 08 AC1 amended accordingly).
- Guided setup (§30.3): tenant table `setup_checklist_items`, seeded at provisioning; `SetupChecklist::complete()` for owning modules (audited); lazy widget with progress and "do this next".
- Restyled: sign-in, two-step login, password and sessions screens, feature-management screens, error pages (self-contained, with icons), the welcome page (public layout, CSS only). Failed Livewire requests show a toast instead of the error dialog.
- `/dev/components` gallery (local and testing only). Browser tests: axe on gallery, sign-in, dashboards and error pages; keyboard (modal trap/restore, table rows, tabs, dropdown, confirmation); visual snapshots at 1280 and 360 (`make e2e-update-snapshots`); page-weight budgets. Arch tests: no database calls or authorization decisions in views/components, no inline event handlers.
- **Existing dev database:** run `make artisan cmd="tenants:migrate"`, then `make artisan cmd="features:sync"`, and set Dashboard to Pilot on the catalog screen (an existing installation keeps the release status an administrator set).
- Docs: ADR 0012, `docs/design/{tokens,components,dashboards}.md`, `docs/decisions/2026-12-01-prompt-09-decisions.md`, open questions Q-112–Q-114.

### Prompt 08 — Central feature catalog and activation framework
- Feature Management module `app/Modules/FeatureManagement` (ADR 0011): complete catalog from §29.A (81 entries: 65 modules, 11 submodules, 5 capabilities; B/C/P classes; foundations kept out) with §21/§21.1 dependencies, release status, production gates (EV-02, EV-03, EV-09, EV-14), jobs and default permissions; `features:sync`, `features:catalog-doc` (table in `docs/modules/feature-management.md`).
- Central tables `features`, `feature_dependencies`, `plans`, `plan_features`, `tenant_feature_overrides`, `tenant_feature_states`, append-only `tenant_feature_state_history`, `feature_change_requests`.
- Runtime: `RuntimeFeatureGate` replaces Prompt 07's fail-closed stub in every policy decision; released + entitled + state + parent/dependencies + tenant lifecycle, cached per school (`t:{tenant_id}:` keys) and invalidated on change. `feature:<key>,read|write` middleware (404 "not active" / 403 "read-only" pages); `authz.permission` is feature-aware (P07-F4); `FeatureGatedComponent` for Livewire; menus hide inactive features; `FeatureAwareJob` skips jobs of inactive modules (Read-only keeps retention and export jobs); `ForEachTenantWithFeature`.
- Activation per school, selected schools or plan; scheduled changes (`features:apply-schedules` every minute); dependency blocking that names what to activate first; overrides and plan entitlements; two-step deactivation with an impact preview built inside the school (D8-1), a decision for every pending item (`PendingItemsProvider`), never deleting data; notices queued (interim log channel until Prompt 18); full history and audit.
- Platform screens under `/platform/features` (catalog, schools, bulk, history and requests, plans) and the school's `/school/features` (see modules, request a change). Provisional styling until Prompt 09.
- Permission catalog version 2: every feature key is a catalog or foundation key (P07-F6); new school permission `features.request`; `plans.manage` belongs to Feature Management.
- Tests: Prompt 08 acceptance suite (AC1–AC5, incl. §33.6 feature-state tests on a test-only sample module), feature, isolation, arch and unit tests; permission matrix +7 routes.
- **Existing dev database:** run `make migrate`, `make artisan cmd="features:sync"` and `make artisan cmd="authorization:sync --tenants"`.
- Docs: ADR 0011, `docs/modules/feature-management.md`, `docs/decisions/2026-12-01-prompt-08-decisions.md`, open questions Q-105–Q-109.

### Prompt 07 — Four authorization domains, permission catalogs, assignment and geographic scope
- Authorization module `app/Modules/Authorization` (ADR 0010, in-house): platform (32), governance (25) and school (121) permission catalogs as versioned data with `requires_mfa` and `segregated` flags; 31 baseline role templates; `authorization:sync [--tenants]`, `authorization:catalog-doc` (generates `docs/security/permission-catalog.md`). Every new school gets the school catalog and templates at provisioning.
- `Permissions` answers only from the identity's own domain catalog (no wildcards, no implication, retired keys ignored). `RoleManager`: new roles start empty; authorized, reasoned, audited grants; no self-assignment; no self-granted segregated permission; `principal_reporting` only with a verified governance link.
- Domain separation: `authz.domain` (403 on every route of a domain for a session of another domain, before authentication), `authz.permission`, per-domain menus. The governance-on-platform-route check is now 403, no longer a redirect to sign-in.
- Scope: assignments (class-subject, Class Sponsor, Assistant Sponsor per-report grants), own records, explicit school-wide academic scope; `GeoScope` with a mandatory `withinGeoScope` query macro and acting-scope end dates. `ModulePolicy` = feature + permission + scope; the feature check **fails closed until Prompt 08**; geo assignments (Prompt 10) and guardian links (Prompt 16) fail closed too.
- D-60 maker-checker framework (`ApprovalService`): no self-approval, approver permission at decision time, payload-bound, expiring, single use; wiring table of the ten operations in the execution register.
- Prompt 06 follow-ups: MFA derived from MFA-flagged permissions (Q-073); identity administration, device control (platform `devices.control`, school-side `devices.revoke`) and governance links need permissions instead of `admin_level` alone; the identity screens authorize on mount and every update.
- Support access: gate is the `support.access` permission; Q-075 safe default applied (read-only, sensitive modules excluded).
- Tests: Prompt 07 acceptance suite, permission matrix (32 roles × 61 routes), isolation, arch, unit and feature tests. New Pest group `authorization`.
- **Existing dev database:** run `make migrate`, `make artisan cmd="tenants:migrate"` and `make artisan cmd="authorization:sync --tenants"`.
- Docs: ADR 0010, `docs/security/permission-catalog.md`, `docs/decisions/2026-11-27-prompt-07-decisions.md`, open questions Q-100–Q-102.

### Prompt 06 — Authentication, mandatory MFA, sessions and device registration
- Identity module `app/Modules/Identity` (ADR 0009): guards `platform`, `governance` (central `central_users`) and `school`, `student`, `parent` (each school's own `users`); school sign-in with a school code (Q-074). `App\Models\User` and the default `users`/`password_reset_tokens` tables are removed; the merged default `web` guard loads nobody.
- Mandatory, server-enforced MFA for the D-61 roles: TOTP with QR enrolment (encrypted secret, replay-protected), SMS fallback only where an administrator allows it (fake gateway until Prompt 18; platform allocation, Q-057), 10 hashed single-use recovery codes, `identity.mfa` on every signed-in route, no self-service disable, administrator reset with reason, audit and notice. No remember-device.
- Sessions: Secure (outside local/testing), HTTP-only, SameSite=Lax, encrypted cookies; idle/absolute timeouts (30 min/12 h; 15 min/8 h when MFA is required); session list and "sign out other sessions"; re-authentication within 10 minutes for sensitive actions.
- Lockout with progressive delay per account and per IP, lockout alerts, append-only login history with hashed IPs; enumeration-safe sign-in and reset; single-use 30-minute reset tokens by email or SMS; password policy (10+ characters, breach check, offline local list).
- Central device registry with only the §14.6.1 fields and an opaque user reference; Blocked/Revoked devices refused at next contact; account suspension separate.
- Principal governance link (maker-checker) and explicit, audited domain switch.
- **Fix (F-1):** `ResolveTenant` keeps the school resolved for Livewire update actions.
- New dependencies: `pragmarx/google2fa`, `bacon/bacon-qr-code`. CLI `identity:create-user`.
- **Existing dev database:** run `make migrate` and `make artisan cmd="tenants:migrate"`; rebuild assets (`make npm-build`).
- Docs: ADR 0009, `docs/modules/authentication.md`, `docs/guides/setting-up-two-step-login.md`, `docs/decisions/2026-11-27-prompt-06-decisions.md`.

### Prompt 05 — Database-per-school multi-tenancy
- Tenancy module `app/Modules/Tenancy` (ADR 0008, in-house resolver): central registry `tenants`, `tenant_databases` (encrypted per-school password), append-only `tenant_status_history`.
- Tenant Database Resolver: the `tenant` connection has no host, database or credentials until a school is resolved; each school is reached with its own MySQL user from the registry; status gate per §9.10.1; never switches school inside a context; every statement re-checks the context. Moving a school to another host is a registry change.
- `tenant` route middleware (`tenant`, `tenant:subscription`, `tenant:optional`): school from the user's membership only; sessions bound to one school. The file download route now resolves the user's school.
- Tenant-aware jobs (`TenantAware`, `WithTenantContext`): fail without a school. `TenantCache` (`t:{tenant_id}:`). `ForEachTenant` for scheduled per-school work. School idempotency keys pruned per school; failed jobs pruned after 7 days.
- Provisioning (`TenantProvisioner`, `ProvisionTenantDatabase` job, `tenants:provision`): idempotent, resumable, audited. `tenants:migrate [--tenant=] [--batch=]` with schema version per school and a production authorization guard. `tenants:list`.
- Cross-tenant allow-list of exactly four services with `CrossTenantGateway` (audited in platform and school logs); other attempts refused and logged. Support access groundwork (`PlatformContext`), refused until Prompt 07 defines the permission.
- **Database accounts changed:** `alt_app` no longer has rights on `alt_tenant_*`; new `alt_provisioner` account. Existing dev volume: run `make init`, `make tenancy-accounts`, `make up`, `make migrate`, then `make artisan cmd="db:seed --class=DemoTenantSeeder"`.
- Isolation suite (`tests/Isolation`, 34 tests) replaces the Prompt 03 placeholder. Prompt 00 AC5 checks school schemas through the provisioning account (decision D5-1).
- Docs: ADR 0008, `docs/modules/tenancy.md`, `docs/runbooks/tenancy-database-accounts.md`, data-ownership §2.4/§3.1, `docs/decisions/2026-11-27-prompt-05-decisions.md`.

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
