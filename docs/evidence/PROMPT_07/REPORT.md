# Prompt 07 — Four authorization domains, permission catalogs, assignment and geographic scope — Final Report
Status: Passed
Branch/PR/commit: `prompt/07-authorization-domains`. Code commits 422ee48 (implementation), 7523cc2 (tests), dca1851 (support-access limits, docs), d9a154a (review fixes). PR #7 (https://github.com/Michaelsuah/sms2.0/pull/7).

Current state found at start:
- Prompt 06 Passed and merged (a0941f6).
- Role tables existed in minimal form (`central_roles`, `central_user_roles`, `roles`, `user_roles`: key, name, `requires_mfa`, `admin_level`; ADR 0009 A2). Nothing was seeded.
- Account administration, device control and governance links used an interim `admin_level` authority (P06-F2).
- No permission catalog, no domain middleware, no policies.
- The `platform.support-access` gate was undefined, so support access was always refused.
- The tenant seeder hook (`alt.tenancy.seeders`) was empty.
- Q-075 and Q-077 were assigned to Prompt 07 and unanswered.
- Untracked `docs/evidence/PROMPT_16/` (26 Nov, unrelated) was left alone.

Requirements addressed (details: `requirement-verification.md`; matrix rows updated):
- **Done:** AUZ-01, AUZ-02 (Prompt 07's share; screens in 12), AUZ-06.
- **Partial, remaining owner named:**
  - AUZ-03: guardian links 16; class/subject/year tables and screens 15/17.
  - AUZ-04: assignment records 10; maps 14; governance queries 34.
  - AUZ-05: school history view and console 12; Q-075 safe default applied.
  - SEC-06: framework done, 0 of the 10 D-60 operations wired yet; each owning prompt wires its own.
  - AUT-02: permission-derived MFA done in this prompt.
- **Gated-EV:** none for Prompt 07's share.

What was built:
- `app/Modules/Authorization` (ADR 0010, in-house; spatie/laravel-permission rejected, §1):
  - `Catalog/PermissionCatalog.php`: platform 32, governance 25, school 121 permissions; versioned; `requires_mfa`, `segregated`.
  - `Catalog/RoleTemplates.php`: 31 templates.
  - `Catalog/CatalogSync.php`: idempotent, retires removed keys, never changes a school's existing roles; seeded at provisioning.
  - `Catalog/CatalogDocument.php` generates `docs/security/permission-catalog.md`.
  - Commands `authorization:sync [--tenants]` and `authorization:catalog-doc`.
- `Access/Permissions.php`: own-domain catalog only; no implication; retired and unknown keys refused; portal-only for students and parents; school reporting only with a verified link; memoised per request.
- `Access/RoleManager.php`: authorized, reasoned, audited grants; new roles empty; no self-assignment or self-grant of restricted permissions; domain and school checks; alert on segregated grants.
- `Http/Middleware/EnsureDomain.php`: 403 for a session of another domain, prioritised before authentication. `Http/Middleware/RequirePermission.php`. Both are Livewire-persistent.
- `Menus/DomainMenu.php`: per-domain menus from permissions.
- `Policies/ModulePolicy.php`: feature + permission + scope.
- Fail-closed defaults:
  - `Policies/FailClosedFeatureGate.php` (until Prompt 08);
  - `Geo/NoGeoAssignments.php` (until 10);
  - `Scope/NoGuardianLinks.php` (until 16).
- `Policies/SupportAccessPolicy.php` (Q-075 safe default).
- `Scope/*`: assignments, assistant grants, `ScopeEvaluator`, `AssignmentService`.
- `Geo/*`: `GeoScope`, `withinGeoScope` macro, `GeoScopedRepository`, acting scope, export header.
- `Approvals/*`: `ApprovalService`, `ApprovalOperation` (10 D-60 operations).
- `Livewire/AuthorizesComponent.php`: used by the identity screens' `GuardComponent`.
- Identity changes (P06-F1/F2):
  - `MfaRequirement` derives MFA from permissions.
  - `IdentityAdministration`, `DeviceControl` (platform `devices.control`; school-side `devices.revoke` with level rule) and `DomainSwitch` need permissions.
  - `CreateUserCommand` audits role grants.
  - The home page builds its menu per domain.
- `routes/identity.php`: domain check on every group; `identity.administer` permission. `bootstrap/app.php`: middleware priority.

Database changes:
- **Central:**
  - `central_permissions`, `central_role_permissions`, `central_approval_requests`, `central_approval_decisions`;
  - `central_roles` + `description`, `is_template`;
  - `central_user_roles` + `granted_by`.
- **Tenant:**
  - `permissions`, `role_permissions`, `assignments`, `assistant_sponsor_grants`, `approval_requests`, `approval_decisions`;
  - `roles` + `description`, `is_template`;
  - `user_roles` + `granted_by`.
- Naming note: N7-1.
- Existing development databases: `make migrate`, `make artisan cmd="tenants:migrate"`, `make artisan cmd="authorization:sync --tenants"`.

Tests (`make test-fast`, `make e2e`, `make scan`, 1 Dec 2026, d9a154a; `test-output/`):

| Suite | Result |
|---|---|
| Pest (all groups except isolation) | 666 passed, 0 failed, 0 skipped |
| Prompt 07 acceptance (AC1–AC6) | 38 passed |
| Permission matrix | 34 tests, 1,952 cells |
| Authorization feature | 18 passed |
| Catalog unit | 17 passed |
| Geo arch | 3 passed |
| Playwright + axe | 17 passed |
| PHPStan | no errors |
| Pint | clean |
| Scanners | clean |
| Coverage | `app/Modules` 87.7%, `app/Support` 90.9% |

Isolation: 72 passed, including 4 new authorization isolation tests: roles, permissions, assignments and approval requests per school.

**Matrix size:** 32 roles (31 templates + guest) × 61 routes = **1,952 cells**, every route named or unnamed. It fails on an unlisted or stale route (AC6).

Acceptance criteria:
- AC1 four domains: PASS (`Ac1FourDomainsTest`, matrix).
- AC2 governance blocked from every platform route: PASS (`Ac2GovernanceBlockedFromPlatformTest`, matrix).
- AC3 permission + scope, least privilege: PASS (`Ac3PermissionAndScopeTest`, isolation).
- AC4 segregated permissions not in admin templates: PASS (`Ac4SegregatedPermissionsTest`).
- AC5 maker-checker + register of 10: PASS (`Ac5MakerCheckerTest`, register).
- AC6 matrix covers all routes: PASS (`Ac6MatrixCoversAllRoutesTest`, `PermissionMatrixTest`).
- Evidence: `ACCEPTANCE_CHECKLIST.md`.

**D-60 wiring table** (execution register, "D-60 maker-checker wiring"):

| # | Operation | Owning prompt |
|---|---|---|
| 1 | Tenant deletion | 13 |
| 2 | Manual tenant export | 13 |
| 3 | Learner identity merge/correction | 16 |
| 4 | Subscription refunds, reversals and manual verification above a threshold | 26 |
| 5 | Restricted-fund transfers | 24 |
| 6 | School payments above a threshold | 24 |
| 7 | Transcript, diploma and transfer-certificate issuance and reissue | 27 |
| 8 | Location verification | 14 |
| 9 | Identifiable-record grants | 34 |
| 10 | Locked academic structure changes | 15 |

All ten: framework ready, wiring in the owning prompt.

Reviews (`REVIEW_RESOLUTION.md`):
- **Architecture:** approve with conditions; C-1 fixed, C-2 to C-5 done or recorded; ADR 0010 Accepted.
- **Code:** pass, nothing blocking; S1–S5, S7, S8 fixed; S6 accepted (§29.C PG = I).
- **Security:** no blocking finding; S7-1, S7-2, S7-4, S7-6, S7-7, S7-8, S7-10 fixed; S7-3 needs an AfroLandTech decision (Q-104, interim alert); the rest recorded.
- Requirement verification by requirements-traceability-analyst: `requirement-verification.md`.

External gates honoured:
- No price, provider term, legal answer or approval invented.
- EV-02 (holds stay off in production) is untouched: the hold permissions exist, segregated and in no template.
- Feature state, geographic assignments and guardian links fail closed until their prompts.
- Q-075 and Q-077 safe defaults applied, not marked answered.

ADRs written: **ADR 0010** — authorization domains, catalogs, scope, maker-checker (Accepted).

Deviations / open issues / questions for AfroLandTech:
- **Notes N7-1 to N7-6** (`docs/decisions/2026-11-27-prompt-07-decisions.md`):
  - central table names;
  - Prompt 06 fixture;
  - one Prompt 06 acceptance-test call (`create` → `firstOrCreate`, assertion unchanged, approved in session);
  - Prompt 06 domain-switch feature test, now 403 plus session check;
  - ADR number 0010;
  - domain-check middleware priority.
- **Questions:**
  - **Q-100:** review the template contents.
  - **Q-101:** who administers governance accounts; nobody, until granted.
  - **Q-102:** the self-escalation rule.
  - **Q-103:** who prepares governance reports.
  - **Q-104:** segregation per person; recommended (a), maker-checker for segregated grants, which extends D-60.
  - **Q-075** (support limits) and **Q-077** (§29.C versus module rules): still open, safe defaults applied.
- **Follow-ups** (register): P07-F1 to P07-F10.
- **Manual check (§13)**, DEO pastes a `/platform` URL → 403: **PASS**. The automated equivalent passes. On 1 December 2026, AfroLandTech signed in as a local test DEO with MFA, and `/platform`, `/platform/sessions` and `/platform/login` each showed 403 with no platform menu (`ACCEPTANCE_CHECKLIST.md`).

Next prompt readiness: **yes**. Prompt 08 (feature activation) replaces `FailClosedFeatureGate` behind the existing `FeatureGate` interface and reconciles the catalog feature keys (P07-F6). Its dependency is Prompt 07 Passed; it needs no answer from the open questions above.
