# Prompt 08 — Central feature catalog and activation framework — Final Report
Status: Passed with recorded deferrals (notice delivery P08-F1; manual §13 check P08-F8). CI green on PR #8.
Branch/PR/commit: `prompt/08-feature-activation`. Commits bbc7933 (implementation), f235747 (tests), c72ce9e (code review fixes, docs), e7358eb (architecture and security review fixes), e19dc29 (re-verification fixes), 1487902 (app image Alpine security refresh: CI's Trivy gate found CVE-2026-124709 in openssl 3.5.9-r1; fixed in 3.5.9-r2). PR #8 (https://github.com/Michaelsuah/sms2.0/pull/8); every CI job passes.

Current state found at start:
- Prompt 07 was Passed (PR #7, merged as 53ad3a7).
- `ModulePolicy::featureAllows()` used the fail-closed stub `FailClosedFeatureGate`, with a test-only allow-list.
- No feature catalog, plans, activation states or feature middleware existed. Permission feature keys were free strings (P07-F6), and `authz.permission` ignored feature state (P07-F4).
- An untracked `docs/evidence/PROMPT_16/` (unrelated) was in the working tree. One commit included it by mistake; it was removed from the branch and left on disk.

Requirements addressed (details: `requirement-verification.md`; traceability rows FEA-01–06):
- **Done:** FEA-01, FEA-03, FEA-05, FEA-06.
- **Done for Prompt 08's share:** FEA-02 (usage reports beyond adoption counts → 37, P08-F5).
- **Partial:** FEA-04. Notices are queued, recorded and sent through `FeatureNoticeChannel`. The only channel is a log channel until the Notification Engine (Prompt 18, P08-F1), so **no notice reaches a person yet**.
- **Gated-EV:** the production gates on financial holds (EV-02), recordings (EV-03), automated mobile money (EV-09) and live classes (EV-14). They stay closed everywhere except local development and tests until AfroLandTech lists the EV in `alt.features.closed_external_gates`.

What was built (`app/Modules/FeatureManagement/`, ADR 0011):
- **Catalog:**
  - `Catalog/FeatureCatalog.php`: 81 entries, versioned. Contents: every §29.A row, the named submodules and capabilities, and the §21/§21.1/§29.A dependencies.
  - `FeatureCatalogSync`: idempotent; retires keys and never deletes them. Its validation refuses cycles, a base entry depending on a central one, a platform service depending on a non-platform entry, and permission feature keys missing from the catalog.
  - `CatalogDocument` generates the table in `docs/modules/feature-management.md`.
- **Runtime:**
  - `RuntimeFeatureGate` replaces `FailClosedFeatureGate` behind the Authorization `FeatureGate` contract.
  - `FeatureStateResolver` combines the five §8.7.3 conditions as the most restrictive of release, entitlement, stored state, parent and dependencies, and the tenant ceiling.
  - `FeatureStateCache`: per-school snapshot; key `t:{id}:features:{stamp}:{generation}`.
- **Enforcement:**
  - Route middleware `feature:<key>,read|write`: 404 when not active, 403 when read-only.
  - `authz.permission` is now feature-aware (P07-F4).
  - `FeatureGatedComponent` for Livewire, with an architecture test.
  - Menu filter.
  - `FeatureAwareJob` with the `FeatureAware` trait and `RequireFeatureForJob`; `ForEachTenantWithFeature` for scheduled per-school work.
- **Changes:**
  - `ActivationService`: activation with dependency checks; scheduled activation and deactivation, one pending schedule each.
  - Two-step deactivation: a per-school `BuildImpactPreview` job (D8-1), then the `ApplyDeactivation` job.
  - Bulk activation and deactivation with one preview per school.
  - History rows, audit events and notices.
  - `EntitlementService` (plans and overrides) and `CatalogAdministration` (release status and dependencies), both protected by `UsageGuard`.
  - School change requests (`ChangeRequestService`, permission `features.request`).
- **Screens:**
  - Platform (`routes/features.php`): catalog, schools, per-school page with preview and history, bulk, history, plans.
  - School: "My modules" with requests.
- **Commands:**
  - `features:sync`
  - `features:apply-schedules`, scheduled every minute
  - `features:catalog-doc`
- **Authorization:**
  - Permission catalog v2: `features.request` added; `plans.manage` remapped to `platform.features`.
  - The role templates were updated, and the stub and its allow-list were removed.

Database changes:
- **Central:** `2026_12_01_000001_create_feature_management_tables.php`. It creates `features`, `feature_dependencies`, `plans`, `plan_features`, `tenant_feature_overrides`, `tenant_feature_states`, `tenant_feature_state_history` (append-only, with triggers) and `feature_change_requests`. The tables hold no module data (§9.2.1 Table 15). No plan or price is seeded.
- **Tenant:** none (the sample module table `p08_sample_loans` exists only in tests).

Catalog summary (initial seeded status; `docs/modules/feature-management.md`):

| Level | B | C | P | Total |
|---|---|---|---|---|
| Module | 11 In development | 37 In development | 16 In development + 1 Pilot (Feature Management) | 65 |
| Submodule | 2 In development | 9 In development | — | 11 |
| Capability | — | 4 In development | 1 In development | 5 |
| **Total** | 13 | 50 | 18 | **81** |

Tests:
- Command: `make test-fast` at e19dc29. It passed:
  - Pest: 754 passed (10,237 assertions).
  - Coverage gate: passed.
  - PHPStan: no errors. Pint: clean (one style fix applied before the final run).
  - Gitleaks: no leaks. Hook fixtures: 152/152.
- E2E: `make e2e` passed Playwright + axe, 17/17.
- `make scan` passed: Gitleaks, Trivy fs/config/image, composer audit (no advisories), npm audit (0 vulnerabilities).
- Prompt 08 suites:
  - `tests/Acceptance/Prompt08` (AC1–AC5)
  - `tests/Feature/FeatureManagement` (`ActivationRulesTest`, `ScreensAndRequestsTest`, `ReviewFixesTest`)
  - `tests/Unit/FeatureManagement/FeatureCatalogTest.php`
  - `tests/Arch/FeatureAwareJobsTest.php`, `tests/Arch/FeatureGatedComponentsTest.php`
- Run alone, the Prompt 08 feature, acceptance and unit tests are 86 tests (943 assertions).
- Isolation: 80 passed (235 assertions), including `tests/Isolation/FeatureStateIsolationTest.php` (8 tests).
- Evidence: `test-output/`; `MANIFEST.md` lists the commit and SHA-256 for each file. Its "uncommitted changes" note refers only to this report, the register and the evidence documents.

Acceptance criteria (details: `ACCEPTANCE_CHECKLIST.md`; output in `test-output/pest/junit.xml`):
- AC1, catalog seeded from §29 with dependencies, release status and base set → **PASS**: `Ac1CatalogSeededTest`, `FeatureCatalogTest`.
- AC2, runtime evaluation enforces all five §8.7.3 conditions on the server → **PASS**: `Ac2RuntimeEvaluationTest`. Each condition is switched off on its own; routes and the no-school path are covered.
- AC3, deactivation never deletes data; impact preview; notices queued → **PASS**: `Ac3DeactivationPreservesDataTest`. Notices are delivered only to the log channel (P08-F1).
- AC4, inactive modules show no menus and run no jobs → **PASS**: `Ac4InactiveNoMenusNoJobsTest`, `FeatureAwareJobsTest`.
- AC5, the §33.6 feature-state tests pass → **PASS**: `Ac5FeatureStateBlocksTransactionsTest`, on a sample module that exists only in tests.
- Manual §13 check (demo1 deactivation, demo2 unaffected) → **not yet done by a person**: `MANUAL_CHECK.md` (P08-F8). The same flow is automated in AC3 and the isolation suite.

Reviews (resolution: `REVIEW_RESOLUTION.md`):
- **Architecture** (chief-architect), `docs/reviews/prompt-08-architecture-review.md`:
  - First verdict: approve with conditions.
  - Re-verified at e7358eb: approve with conditions. C-2a was required before merge; it is fixed with a test in e19dc29.
  - C-6 (evidence, full gates, register): done here, except the manual check.
- **Code** (code-reviewer), `docs/reviews/prompt-08-code-review.md`:
  - First verdict: changes requested.
  - Re-verified at e7358eb: approved for merge, with conditions. R1 and R2 are fixed with tests, R3 is recorded (N8-11), R4 is fixed.
- **Security** (security-engineer), `docs/reviews/prompt-08-security-review.md`:
  - First verdict: approve with changes.
  - Re-verified at e7358eb: **approved**. The residual Low gaps (S1/S2 tests, S4 edge cases, N10, N11) were closed in e19dc29.

External gates honoured:
- EV-02, EV-03, EV-09 and EV-14 stay closed outside local development and tests (`FeatureStateResolver::released`). Tested in production and staging.
- D-34/EV-11: plans hold entitlements only. No price is seeded or invented.

ADRs written:
- ADR 0011 (`docs/adr/0011-feature-activation.md`). The prompt said "ADR 0010", but that number is the authorization ADR (N8-2).
- Session decisions: `docs/decisions/2026-12-01-prompt-08-decisions.md`, with D8-1 to D8-4 as AfroLandTech took them, N8-1 to N8-11, and P08-F1 to P08-F8.
- ADR 0010, `docs/modules/authorization.md` and `docs/security/security-authorization-plan.md` were updated.

Deviations / open issues / questions for AfroLandTech:
- **Q-105–Q-111** in `docs/decisions/open-questions.md`:
  - Q-107: the preview job is a narrow exception to ADR 0008 §11a.
  - Q-108: a platform service depends only on platform services.
  - Q-109: §29.A.3 and §21 contradict each other on Admissions ↔ Website; §29.A.3 is used for now.
  - Q-110: can a released base entry be taken back? The code refuses.
  - Q-111: does D8-3 cover dependencies? The code uses the stricter reading.
- **Recorded deferrals:**
  - P08-F1: notice delivery waits for the Notification Engine (Prompt 18).
  - P08-F8: the manual check, for a person.
- **Accepted:**
  - SEC8-S5: a mass update of a tenant's status or plan would bypass the cache listener. None exists. The worst case is up to 10 minutes of stale state, never cross-school access.
  - SEC8-N10: scheduled changes are applied by the system.
- **Nits left open** (non-blocking, listed in `REVIEW_RESOLUTION.md`): code N2, N4, N5, N7, N9; security N2–N9.
- **Follow-ups:** P08-F2 to P08-F7 for Prompts 09–37 (register).

Next prompt readiness: **Yes.** Prompt 09 can start. Every module prompt now has a working gate to build behind:
- `feature:<key>,<mode>` on routes
- `FeatureGatedComponent` on Livewire components
- `FeatureAwareJob` on jobs
- moving its own entry to Pilot (P08-F3)

Prompt 09 also owns P08-F6 (restyling the feature screens and adding them to the browser suite).
