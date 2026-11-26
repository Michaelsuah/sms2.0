# PROMPT 08 — Central feature catalog and activation framework

## 1. Purpose
Build central feature management (D-04) so that every later module is "born feature-gated" (§33.1). That means the catalog, plan entitlements, per-school activation states, overrides, schedules, dependency checks, impact preview, data-preserving deactivation, and runtime evaluation in every authorization decision.

## 2. Architecture sections to review
§8.7, §8.7.1–§8.7.4, §29.A.6, §29.B, §10 intro, §11 intro, §21.1 ("Central feature activation"), §12.6 (feature activation notices), D-04, D-49, D-66.

## 3. Implementation objectives
- A request is allowed only when the feature is released, the school is entitled, the activation state permits the action, the role holds the permission, and the scope covers the record (§8.7.3).
- Inactive modules show no menus and run no background jobs.
- Deactivation never deletes data.

## 4. Detailed tasks
1. **Catalog model (central).**
   - `features`: key, name, description, level (module/submodule/capability), parent, release status (in development, pilot, generally available, retired), deactivatable flag, default permissions introduced, background jobs list, plans.
   - `feature_dependencies`.
   - Seed the **complete** catalog now, using §29.A (A.1–A.4) and §10–§11. Entries for modules not yet built have release status `in development`. Separate entries: Online Learning and Live Classroom (Live depends on OL, §10.11.13); Assessment Components; Descriptive Assessment; Financial Holds (capability, production-gated); Emergency SMS; Parent grade-change SMS; Payroll; and so on.
   - The base school record set is marked `base` (D-49): Dashboard, School Configuration, Users & Roles, Students, Parents/Guardians, Academic Year, Classes, Subjects, Class-Subject, Timetable, Class Sponsors, HR staff records.
   - Foundations are **not** catalog entries (§8.7.4, §29.A.6).
2. **Plans and entitlements.** `plans`, `plan_features`, and per-tenant overrides (`tenant_feature_overrides`: grant or withhold, reason, optional end date, approved_by).
3. **Activation states (D-66).** `tenant_feature_states`: Active, Scheduled (with activate_at/deactivate_at), Read-only, Inactive, plus a history table. Base-set features are always Active for an Active tenant; they become read-only only through tenant suspension or offboarding.
4. **Controls (§8.7.2).** Actions for activate/deactivate per school, per selection of schools, or for all schools on a plan; schedule future changes; view history and adoption. Dependency blocking shows which features must be activated first.
5. **Impact preview and safeguards (§8.7.4).**
   - Before deactivating, show pending items, dependent modules and affected users (§8.7.4). Collect pending items from module-provided `PendingItemsProvider`s (interface now; modules implement it later). Examples: scheduled SMS, open purchase requests, unposted payroll, scheduled live classes.
   - Each pending item must be completed, cancelled with a reason, or carried into Read-only.
   - Notify the school administrators with a plain-language summary (notification through the Notification Engine; a Fake channel until Prompt 18).
   - Audit everything. Data is never deleted.
6. **Runtime evaluation.**
   - A `FeatureGate` service with per-tenant cache (Redis, tenant-prefixed) invalidated on change.
   - Middleware `feature:<key>,<mode>` (mode = read|write): Read-only allows view, print and export; Inactive returns 404 or a friendly "not active" page, keeps historical records untouched, and allows authorized export on request (§8.7.4 table).
   - Wire `featureAllows()` into the policy base from Prompt 07, replacing the stub.
   - Livewire components declare their feature key.
7. **Background jobs.** A `FeatureAwareJob` contract: the scheduler and queue skip or refuse jobs whose feature is inactive for that tenant. Read-only keeps only retention and export jobs (§8.7.4).
8. **Menus.** A menu builder includes items only for active features plus permissions. The menu is presentation only; the gate is enforced server-side.
9. **Platform UI.** Livewire screens in the platform domain for catalog, plans, per-school states, bulk activation, schedules, history and adoption report. Provisional styling is fine; Prompt 09 restyles it.
10. **School view.** The school sees its active modules and can submit a change request (§8.4.1: "sees its active modules and requests changes").

## 5. Required Claude Code agents
laravel-backend-engineer (lead), chief-architect, multi-tenancy-specialist, security-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, tenancy-isolation, auth-mfa-authorization, pest-testing.

## 7. Required external tools
Redis cache, Pest.

## 8. Expected files and deliverables
`app/Modules/FeatureManagement/**`, the catalog seeder (complete), `FeatureGate`, the middleware, the `PendingItemsProvider` contract, platform UI, ADR 0010, and `docs/modules/feature-management.md` with the full catalog table.

## 9. Database changes
Central: `features`, `feature_dependencies`, `plans`, `plan_features`, `tenant_feature_overrides`, `tenant_feature_states`, `tenant_feature_state_history`, `feature_change_requests`.

## 10. Security requirements
- Only the platform `feature.activate` permission changes states.
- Schools cannot self-activate.
- Every change is audited.
- Feature state is part of every authorization decision.

## 11. Tenant isolation requirements
- States are per tenant.
- Cache keys are tenant-prefixed.
- Isolation test: activating a feature for A doesn't change B.

## 12. Automated tests
- Inactive feature blocks writes and reads as configured.
- Read-only permits view, export and print only.
- Dependency blocks activation.
- Scheduled activation fires at its time (time travel).
- Deactivation keeps all rows (count before = after); reactivation restores full use of the preserved data (§8.7.4).
- Base set can't be deactivated.
- Inactive feature jobs don't run.
- Cache invalidation.
- §33.6 "feature-state tests: inactive and read-only modules block new transactions server-side": write an acceptance test using a sample module stub created only inside the test suite.

## 13. Manual verification
In the platform UI, deactivate a dummy capability for demo1. Check the impact preview and the history. Confirm demo2 is unaffected.

## 14. Acceptance criteria
- AC1: The complete catalog is seeded from §29 with dependencies, release status and base set.
- AC2: Runtime evaluation enforces all five §8.7.3 conditions server-side.
- AC3: Deactivation never deletes data; there is an impact preview; notifications are queued.
- AC4: Inactive modules show no menus and run no jobs.
- AC5: The §33.6 feature-state tests pass.

## 15. Dependencies on previous prompts
07 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Feature management doc, ADR 0010, CHANGELOG and the register. Update agents and skills so `laravel-module-development` references the real middleware name.

## 18. Final report requirements
Protocol section D, plus a catalog summary (count per level and status).
