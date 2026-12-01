# ADR 0011 — Central feature catalog, activation states and runtime feature evaluation

- Status: Proposed (Prompt 08), review findings resolved (docs/evidence/PROMPT_08/REVIEW_RESOLUTION.md). Reviews: docs/reviews/prompt-08-architecture-review.md, prompt-08-code-review.md, prompt-08-security-review.md.
- Every choice in this ADR that the document does not fix is marked **[IMPL-REC]** (implementation recommendation).
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71). It implements D-04 (central activation, never deleting data), D-49 (base school record set) and D-66 (Active, Scheduled, Read-only, Inactive with impact preview), §8.7, §29.A/B and §33.1 ("every later module is born feature-gated"). Session decisions D8-1…D8-4: docs/decisions/2026-12-01-prompt-08-decisions.md.
- **Date:** 1 December 2026 (Prompt 08). The prompt names "ADR 0010"; 0010 is the authorization ADR, so this is 0011 (N8-2).
- Requirements: FEA-01…FEA-06, AUZ-* (feature state in every decision), TEN-06.

## 1. Context

§8.7.3: every request is allowed only when the feature is released, the school is entitled (plan or override), the activation state permits the action (Active everything; Read-only view and export), the role holds the permission, and the assignment or geographic scope covers the record. States are cached per tenant and invalidated on change. §8.7.4 Table 12 fixes what each state means for transactions, history and background jobs. Prompt 07 left a fail-closed stub (`FailClosedFeatureGate`) behind the `FeatureGate` contract.

## 2. Catalog

- **[IMPL-REC] Source of truth in code**, `App\Modules\FeatureManagement\Catalog\FeatureCatalog` (versioned, like the permission catalog), synced to the central `features` and `feature_dependencies` tables by `features:sync` and the database seeder. Keys are permanent; a removed entry is **retired**, never deleted. Release status is managed in the UI after the first sync (a fixed entry, Feature Management itself, keeps its code status).
- **[IMPL-REC] Entries**: one per §29.A module row (A.1 platform, A.2 governance, A.3 school, A.4 public); submodules/capabilities only where the document names a separately activated part or a dependency target (Online Learning / Live Classroom, Assessment Components, Descriptive Assessment, Financial Holds, Emergency SMS, parent grade-change SMS, Fund Management, HR staff records, Enrollment, portals, recordings, automated mobile money, school document portal). 81 entries; the generated table is in docs/modules/feature-management.md.
- **Classes** (§29.A codes): B base (always active for an active school, never deactivatable, D-49), C centrally activated, P platform service (not school-activated; only its release status counts). **Foundations (F) are not entries** (§8.7.4, §29.A.6): `Foundations::KEYS` lists them for permission feature keys, and the gate always allows them.
- **Dependencies**: those of §21, §21.1 and §29.A that name a catalog entry. The Notification Engine, document template engine and file storage are infrastructure, not entries. Conditional links ("only if fees are billed") are not hard dependencies. **[IMPL-REC]** A **platform service depends only on platform services** (N8-5, Q-108): §29.A's mutual links between a platform service and the school module it serves would otherwise be cycles. A base entry never depends on a centrally activated one. Administrators may add their own dependencies (§8.7.2); catalog dependencies cannot be removed in the UI. Validation (also a unit test) refuses unknown references, cycles and these class rules, and refuses any permission whose feature key is unknown (P07-F6).
- **[IMPL-REC] Production gates**: an entry may carry an EV ID (financial holds EV-02, recordings EV-03, automated mobile money EV-09, live classes EV-14). Everywhere except local development and tests (so also on staging or pilot hosts, SEC8-S1) it is refused until the EV is listed in `config('alt.features.closed_external_gates')`, which needs AfroLandTech's closing record.
- **[IMPL-REC] Released** = Pilot or Generally available. Everything starts In development except Feature Management (Pilot). The prompt that builds a module moves it to Pilot (P08-F3).

## 3. Data model (central, §9.2 registry records)

`features`, `feature_dependencies`, `plans` (entitlements only; prices are Prompt 26, D-34/EV-11; no plan is seeded), `plan_features`, `tenant_feature_overrides` (grant/withhold, reason, optional end date, approved_by; revoked, never deleted), `tenant_feature_states` (one row per school and feature; no row = Inactive; schedule columns; version), `tenant_feature_state_history` (append-only, model + triggers), `feature_change_requests` (school user ID only, no personal data). The school is referenced by the internal `tenant_id` and never shown; screens use the school key.

## 4. Runtime evaluation

`RuntimeFeatureGate` implements the Authorization `FeatureGate` contract (bound by the Feature Management provider, replacing the stub). Effective state per school (`FeatureStateResolver`):

- not released, or production-gated in production → Inactive;
- P → Active; B → the tenant ceiling (Active for normal access; Read-only for Suspended/Archived; Inactive otherwise);
- C → the most restrictive of: stored state (Scheduled counts as not yet), entitlement (none → Inactive, D8-4), the parent's and every dependency's effective state, and the tenant ceiling.

Without a school context: a released P service is allowed, a released governance C module is allowed (D8-3), any school module is refused; in both cases everything the feature requires must be released too (code review S5). Platform services also need their own platform dependencies released. Unknown keys are refused for every action (R-2). Actions: view/print/export (Active, Read-only), write (Active only), archive_export (also Inactive; only the export-on-request flow, P08-F4). Unknown action names are treated as write.

**[IMPL-REC] Cache**: a per-school snapshot of every feature's effective state in the default cache store (Redis in production), key `t:{tenant_id}:features:{catalog stamp}:{school generation}`, 10 minutes, and no longer than the next override start/end. The key is taken before the snapshot is computed, so a snapshot read before a change is never stored under the key current after it (S2). A school-level change (state, override, schedule, and the school's status or plan through a model listener after commit, S3) starts a new generation for that school; a catalog-wide change (release status, dependency, plan, plan status, catalog sync) replaces the stamp, invalidating all schools at once. The in-memory copy is request/job scoped.

## 5. Where it is enforced

- `ModulePolicy::featureAllows()` (every policy decision, Prompt 07).
- Route middleware `feature:<key>,<mode>` (read|write). Inactive → 404 with a friendly "not active" page; Read-only write → 403 "read-only"; problem+json for JSON. Persistent for Livewire.
- `authz.permission` is feature-aware (P07-F4): GET/HEAD need view, other methods write, using the permission's feature key.
- Livewire: `FeatureGatedComponent` (declare `featureKey()`; view checked on mount and every request; `requireWritable()` before a change).
- Menus: `DomainMenu` hides entries whose feature does not permit viewing (presentation only).
- Jobs: `FeatureAwareJob` + `FeatureAware` trait → `WithTenantContext` then `RequireFeatureForJob` (skips: Regular needs Active; Retention/Export also run in Read-only; nothing runs in Inactive/Scheduled). Scheduled per-school work uses `ForEachTenantWithFeature`. An arch test checks every feature job.

## 6. Changes and safeguards

- `ActivationService` is the only writer of states. Every change: `features.activate` checked in the service (not only on the route), row lock, history row, platform audit event with the school key, cache invalidation, notice queued after commit. Plans need `plans.manage`.
- Activation needs: released, normal tenant access, entitlement, and every parent/dependency Active for that school; otherwise it lists what must be activated first. Scheduled activation re-checks at its time; a refusal is recorded as blocked.
- **[IMPL-REC] Deactivation is two-step (D8-1).** `requestPreview` queues `BuildImpactPreview`, a tenant-aware job resolved for that one school, which runs the modules' `PendingItemsProvider`s and counts users holding the feature's permissions; it stores only counts, short labels and opaque references, keyed `t:{tenant_id}:feature-preview:{id}`. Blocking dependents (other C features that would be degraded) are refused until changed first. The administrator decides each pending item: cancel (with a reason) or carry (Read-only target only); items completed in the school drop out. `ApplyDeactivation`, again inside the school, re-reads the items: undecided new items block the change (recorded), except for a scheduled run, which carries them into Read-only instead (an Inactive target becomes Read-only, recorded). Then the cancellations run through the modules and the new state is recorded. A duplicate job does nothing; a failing cancellation stops the change and is recorded with what was already cancelled (S4). The preview request is audited in the platform log and the preview build in the school's own log (SEC8-S2). Only item references, actions and the administrator's reasons are persisted centrally, never the module's labels (C-4); labels appear only in the short-lived preview. **This is a narrow exception to ADR 0008 §11a**: a school job returns a minimal, non-personal summary of its own school to the central change record. It reads only its own school; it is not one of the §9.2.1 cross-school readers (Q-107).
- **Schedules**: one pending schedule per feature and school (B1); due schedules are claimed under the row lock, so a cancelled or already-applied schedule never runs (S1). **[IMPL-REC] Accepted behaviour (SEC8-N10):** a due schedule is applied by the system; the scheduling administrator's `features.activate` is checked when the schedule is made, not again at its time. The history keeps who scheduled it, and an administrator who loses the permission can have the schedule cancelled by another administrator.
- **[IMPL-REC] Bulk deactivation** builds one preview per school and shows them combined before confirmation (C-3); to Read-only every pending item is carried, to Inactive a school with pending items is refused and done on its own page.
- **[IMPL-REC] Changes that would cut access without the safeguards are refused while a school uses the feature** (Active, Read-only or activation scheduled; C-2, SEC8-S4): taking a released centrally activated entry back to In development/Retired, a withhold override, removing it from a plan or making the plan not active (unless a grant override covers the school), moving a school to a plan without it, and adding a dependency that is not Active where it is used. A released base entry is never taken back (D-49, Q-110). Deactivate per school first, with the preview.
- **Livewire writes**: every public action of a feature-gated component calls `requireWritable()` (or the platform screens' `attempt()`); an architecture test enforces it (SEC8-S3).
- **No data is ever deleted**: deactivation changes only the state row; history and audit are append-only; reactivation restores full use.
- Notices: `SendFeatureNotice` (tenant-aware) with a plain-language summary; delivered through `FeatureNoticeChannel`, interim `LogFeatureNoticeChannel` until Prompt 18 (P08-F1).
- Schools: `features.request` lets the School Administrator and Principal see their modules and submit a request; a platform administrator approves or declines, then acts through `ActivationService`. Schools never change a state.

## 7. Consequences

- A module is born gated: until its prompt releases it, its routes answer 404 and its jobs do not run anywhere.
- Tests must make the features they rely on usable (`tests/Fixtures/FeatureManagement/Features::enable`); Prompt 08's own tests use the real services.
- Long dependency chains follow the document (Q-109).

## 8. Alternatives considered

- Laravel Pennant: per-scope boolean flags, no states, entitlement, dependencies, schedules or impact preview; it would still need everything above. Not used.
- Catalog only in the database (no code catalog): loses review of catalog changes and the generated document. Rejected.
- A fifth cross-tenant service for the preview: changes a §9.2.1 rule; AfroLandTech chose the per-school job (D8-1).
