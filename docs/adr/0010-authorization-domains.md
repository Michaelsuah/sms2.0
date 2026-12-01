# ADR 0010 — Authorization: four domains, permission catalogs, assignment and geographic scope, maker-checker

- Status: Accepted. Approved by chief-architect, 1 December 2026: conditions C-1 and C-3 met and R-3 added (review: docs/reviews/prompt-07-architecture-review.md). Code and security review findings resolved: docs/evidence/PROMPT_07/REVIEW_RESOLUTION.md
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71). It implements D-03 (separate governance and platform domains), D-60 (maker-checker list) and D-61 (mandatory MFA, Q-073 "by permission").
- **Date:** 27 November 2026 (Prompt 07)
- **Architecture:** §8.4, §8.4.1, §8.6.4–§8.6.6, §8.7.3, §10.3.1, §11.8, §16 (all), §18.2, §18.4, §18.5, §29.C, D-03, D-60, D-61
- **Requirements:** AUZ-01, AUZ-02, AUZ-03, AUZ-04 (groundwork; scope data in Prompt 10), AUZ-05, AUZ-06; AUT-02 (MFA by permission)
- **Numbering note:** Prompt 07 names this ADR 0009. ADR 0009 is the identity model (Prompt 06), so this is **0010** (N7-4).
- **Notes and adapted tests:** `docs/decisions/2026-11-27-prompt-07-decisions.md`.

## 1. Build in-house, not spatie/laravel-permission

Prompt 07 §7 allows spatie/laravel-permission "only if the ADR shows it supports per-domain catalogs and tenant connections cleanly". It does not fit cleanly:

- Identities live in five guards over two kinds of database (ADR 0009). Spatie keys roles by `guard_name` and expects one permission table per connection with the same schema. Here the platform and governance catalogs are central and the school catalog is copied into every school database.
- The role tables already exist (Prompt 06, ADR 0009 A2). They must be extended, not replaced.
- The rules that matter are not in the package anyway: own-domain-only answers, no implication of segregated permissions, no self-escalation, permission AND assignment, D-61 flag derivation, retired keys. These would all be custom code around it.

The in-house code is small: `Permissions` (≈120 lines), `RoleManager`, `CatalogSync`. It is fully tested (§9).

## 2. Catalogs: data, seeded, versioned

- `App\Modules\Authorization\Catalog\PermissionCatalog` holds the three catalogs as PHP data: platform 32, governance 25 and school 121 permissions at version 1. Each entry has a key (`module.action` within its domain; permanent), a feature key (§8.7.1, evaluated by Prompt 08), a description citing its section, `requires_mfa` and `segregated`.
- `CatalogSync` writes them to `central_permissions` (platform + governance) and, at provisioning, to each school's `permissions` (`alt.tenancy.seeders`). `authorization:sync [--tenants]` updates existing databases. Keys that leave the catalog are **retired** (`retired_at`), never deleted or reused. A retired or unknown key is never honoured, even while still attached.
- `docs/security/permission-catalog.md` is generated (`authorization:catalog-doc`); a unit test fails when it is stale.
- Key names and feature keys are IMPL-REC. Prompt 08 reconciled the feature keys with its feature catalog (catalog version 2, ADR 0011, N8-4).

## 3. Roles and templates (§16, §16.1, §16.1.1, §16.2)

- Teacher holds every grade-sheet permission; the active assignment decides the reach (sponsorship is an assignment, not a role, §10.3.1; architecture review C-1).
- Templates (`RoleTemplates`): platform 4 (Super Administrator, Operator — empty, permissions granted individually, §16.1 — Finance & Billing Officer, Learner Identity Reviewer), governance 4 (Ministry, County, DEO, Principal-reporting), school 23 (§16.1 baseline + §16.1.1 school roles, Student, Parent). Contents follow each role's "typical scope" text and §29.C, with Q-077's safe default: where §29.C and a module rule differ, the module rule wins (School Administrator has no payroll; Principal has no welfare/discipline/clinic).
- An existing template role is never changed by a sync: a school's configuration stands.
- **New roles start empty** (§16.2). Only `RoleManager` creates roles and changes grants. Authority: school roles — school staff with `roles.manage` in the same school; platform roles — `admins.manage`; governance roles — platform staff with `governance.users_manage` (§8.4.1). Governance officers never manage governance users.
- Every change needs a reason and is audited in the role's domain (§16.2): `authorization.role_created`, `permission_granted` / `permission_revoked`, `role_assigned` / `role_removed`.
- **No self-escalation** (IMPL-REC): nobody assigns a role to themselves, and nobody adds a segregated permission to a role they hold.
- The HTTP screens for grants come with Prompt 12 and add `identity.recent` (Q-078).

## 4. The permission check (`Permissions::has`)

- The key is looked up **only in the identity's own domain catalog**. Central roles count only when their domain equals the identity's domain. A governance identity can therefore never hold a platform permission, even with a mis-assigned row (D-03; AC1 test).
- There are no wildcards, no inheritance and no "admin holds everything". Segregated permissions are never implied (§16.2).
- A school identity is answered only inside its own resolved school (TEN-03). Suspended accounts hold nothing.
- Answers are memoised per request/job (scoped binding) and flushed on every grant change.

## 5. D-61 by permission (Q-073)

A permission flagged `requires_mfa` is a D-61-category permission: every central permission; school administration (users, roles, identity administration, configuration, audit, export, device revocation); finance; payroll; HR; financial holds. A school role holding one is MFA-required. `RoleManager` keeps the role flag current, and `MfaRequirement` also checks the permissions directly, so the flag can never switch MFA off. The D-61 baseline keys stay forced on (ADR 0009 A1). Teachers, registrars, students and parents hold no flagged permission. Registrar is **not** added to D-61 (D6-2); a test enforces this.

| D-61 category (§18.5) | MFA-flagged permissions |
|---|---|
| AfroLandTech platform staff | every platform permission |
| Education governance officers | every governance permission |
| School administrators, including Principals | `users.manage`, `roles.manage`, `identity.administer`, `devices.revoke`, `config.manage`, `audit.view`, `export.data` |
| Finance users | `finance.*`; `holds.*` (financial holds, §10.6.3) |
| Payroll users | `payroll.process`, `payroll.configure`, `payroll.reports`, `payroll.approve` (not `payroll.own_payslip`) |
| HR users | `hr.view`, `hr.manage`, `hr.disciplinary_view` |

## 6. Domain separation, policies, Livewire

- `authz.domain:<domain>` (`EnsureDomain`) is the first middleware of every domain route group, sign-in pages included. It is in the priority list just before authentication (N7-6) and is persistent for Livewire. A browser signed in to another domain (session guard keys) gets **403** on every route of this domain, typed URL, JSON or Livewire-style.
- `authz.permission:<guard>,<key>` (`RequirePermission`) gates routes that act on a permission (`identity.administer`).
- `DomainMenu` builds menus per guard from permissions. It is presentation only.
- `ModulePolicy::allows()` = feature state (`featureAllows`) AND permission (`permits`) AND scope (`inScope`). `FeatureGate` is bound to `FailClosedFeatureGate`: it **denies** every feature, except an allow-list honoured only in the testing environment. Tracked as "wired in 08".
- `AuthorizesComponent` (Livewire) authorizes in `mount` and in `hydrate` (before every later action). The identity screens' `GuardComponent` uses it; IDs stay `#[Locked]`.

## 7. Scope

- **Assignments (§10.3.1, AUZ-03):** school `assignments` (class-subject, Class Sponsor, Assistant Sponsor; dated; one active sponsor per class and year, under a row lock) and `assistant_sponsor_grants` (report type × action, individually). `ScopeEvaluator::covers()` answers the scope half only; policies require both halves. The Principal/academic administrator's school-wide reach is the explicit permission `academic.school_wide_scope`, never implied by a role name. Class/subject/year references are opaque until Prompts 15/17.
- **Parents (§16.2):** `GuardianLinks`, bound to `NoGuardianLinks` (links nobody) until Prompt 16.
- **Own records:** owner id equality.
- **Geographic (§16.4, AUZ-04):** `GeoScope` from the active `GeoAssignment`s (school/district/county/national; acting scope must have an end date). The query macro `->withinGeoScope($scope, $columns)` is mandatory; governance repositories extend `GeoScopedRepository` (an arch test checks they call it). The scope is empty without an active assignment, and an empty scope or an unmapped level returns no rows. Reassignment takes effect at once. `GeoScope::exportContext()` puts the scope in the export header, and the export is audited by `ReportOutput`. `GeoAssignmentSource` is bound to `NoGeoAssignments` until Prompt 10 creates the assignment records.
- **Support access (AUZ-05):** the gate `platform.support-access` is the `support.access` platform permission; `PlatformContext` (Prompt 05) audits start and end in both logs. Q-075 is open; its safe default is applied: read-only (no school policy honours a platform identity; `SupportAccessPolicy::mayWrite()` is false) and never welfare, clinic, discipline, guidance or HR disciplinary records (`SupportAccessPolicy::mayRead()`). Per-record support reads are audited by the modules that serve them; the school's audit view is Prompt 12.

## 8. Maker-checker (D-60)

`ApprovalService` over `central_approval_requests` / `approval_requests` with child decision tables (unique per approver):

- the requester can never approve (refused, audited `approval.self_approval_refused`, security alert);
- the approver is in the operation's domain and holds the approver permission at decision time;
- the request binds a SHA-256 of the canonical payload (key order ignored);
- it needs N distinct approvers, a rejection ends it, and it expires after `alt.authorization.approval_ttl_hours` (72, IMPL-REC);
- `consume()` marks it executed once;
- with no configured threshold, two people are always required.

Since the reviews: the hash covers an envelope of operation + subject + payload (security S7-1); `consume()` checks operation, subject, the executor's domain and suspension, and an execution window of `alt.authorization.approval_execute_within_hours` (72, IMPL-REC) after approval; each operation has a minimum number of approvers (tenant deletion 2, D-21); the approver permission must exist in the operation's catalog. `open()` does **not** check whether the requester may request: the owning module authorizes the requester first (P07-F9).

The ten operations (`ApprovalOperation`) and their owning prompts are in the execution register ("D-60 maker-checker wiring").

## 9. Tests

- `tests/Acceptance/Prompt07` (AC1–AC6).
- `tests/Authorization/matrix.php` + `PermissionMatrixTest`: 32 roles × 61 routes = 1,952 cells. It fails on an unlisted or stale route.
- `tests/Isolation/AuthorizationIsolationTest.php`, `tests/Arch/GovernanceGeoScopeTest.php`, `tests/Unit/Authorization`, `tests/Feature/Authorization`.

## 10. Consequences and follow-ups

- Every later prompt adds its routes to the matrix and uses `ModulePolicy` + `authz.permission`.
- Prompt 08 binds the real `FeatureGate`, Prompt 10 the `GeoAssignmentSource`, Prompt 16 `GuardianLinks`, and Prompts 15/17 the assignment foreign keys and screens.
- Prompt 12 builds the role/grant and audit screens with `identity.recent`.
- Owning prompts wire the ten D-60 operations.
