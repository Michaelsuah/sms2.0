# Prompt 08 — Architecture review (chief-architect)

- **Subject:** Prompt 08 diff, branch `prompt/08-feature-activation`, `git diff main...HEAD` at `f235747` (commits `bbc7933`, `f235747`; 117 files).
- **Date:** 1 December 2026
- **Authority:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (read only), through the existing extract `storage/app/private/arch.txt` (not re-extracted). Sections read: §8.4.1 (Table 7), §8.7, §8.7.1–§8.7.4 (Table 12, D-49 box), §9.2.1 (Table 15), §10 intro, §11 intro and §11.1–§11.17 dependency rows, §12.6, §21 (Table 95), §21.1 (Table 96), §29.A.1–A.6 (Tables 145–148), §29.B (Table 149), §29.C (feature activation row), §29.D, §33.6, register rows D-04, D-49, D-66.
- **Also read:** `planning/prompts/PROMPT_08_FEATURE_ACTIVATION.md`, `docs/adr/0008-tenancy.md` (§11a), `docs/decisions/open-questions.md`, `docs/modules/feature-management.md`.
- **Code read:** `FeatureCatalog`, `Foundations`, `FeatureCatalogSync`, `ReleaseStatus`, `FeatureStateResolver`, `FeatureState`, `FeatureAction`, `FeatureSnapshot`, `RuntimeFeatureGate`, `Entitlements`, `ActivationService`, `ApplyDeactivation`, `CatalogAdministration`, `EntitlementService`, `Preview/*`, `Jobs/FeatureJobKind`, `Jobs/RequireFeatureForJob`, `Http/Middleware/RequireFeature`, the central migration, the `PermissionCatalog` diff (VERSION 2), `RequirePermission`, `DomainMenu`, `FeatureGate`, `tests/Arch/CentralTableAllowListTest.php`, the Prompt 07 AC3 test diff.
- **Requirements:** FEA-01 to FEA-06. Touched: AUZ-01 to AUZ-05 (feature state in every decision, permission feature-key remap), TEN-06 (tenant-prefixed cache keys), AUD-01 (append-only history).
- **Decisions taken by AfroLandTech in this session, recorded here and not re-opened:** D8-1 (impact preview built by a per-school tenant-aware job, minimal summary only; narrow exception to ADR 0008 §11a, open question for AfroLandTech), D8-2 (Enrollment Management is a base submodule of Students), D8-3 (governance C modules without school context are evaluated on release status only), D8-4 (lost entitlement denies everything, §8.7.3 literal).
- **This review changed no code.**

## Verdict

**APPROVED WITH CONDITIONS.**

The framework follows §8.7 closely. The catalog has every §29.A row (A.1–A.4), excludes the foundations (§8.7.4, §29.A.6), marks the §29.B base set exactly (plus Enrollment per D8-2), and keeps every new table central as §9.2.1 Table 15 allows ("feature catalog, plan entitlements, per-school activation states and history"). Runtime evaluation combines the five §8.7.3 conditions server-side. The D-66 states and the §8.7.4 Table 12 rules for transactions, menus and jobs are implemented and tested. Deactivation deletes nothing. No price, provider term or capacity figure is invented: `plans` has no price column, and the EV gates (EV-02, EV-03, EV-09, EV-14) fail closed in production.

No confirmed decision is changed. The conditions below close paths that reach the same effect as a deactivation, or a D-49 base-set shutdown, without the §8.7.4 safeguards. They also add governance records that the code already cites but that do not exist yet.

**Tests.** I ran the following in a separate test stack (`docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test …`): `tests/Acceptance/Prompt08`, `tests/Isolation/FeatureStateIsolationTest.php`, `tests/Unit/FeatureManagement`, `tests/Feature/FeatureManagement`, `tests/Arch/CentralTableAllowListTest.php`, `tests/Arch/FeatureAwareJobsTest.php`. Result: **77 passed (909 assertions), 0 failed.** I did not run the full `make test` (coverage gate, PHPStan, E2E) or `make scan`.

## §33.2 foundations checklist

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational table in central DB | PASS with condition C-4. The eight new tables are central and on the allow-list with § reasons (§9.2.1 Table 15 row "Feature catalog, plan entitlements, per-school activation states and history"). Previews live in the cache under `t:{tenant_id}:` keys (TEN-06). The persisted history still copies module-provided labels (C-4) |
| Learner IDs generated only centrally | n/a |
| Codes/IDs permanent strings | PASS. Feature and plan keys are permanent strings. A key removed from the code is retired, never deleted or reused (`FeatureCatalogSync`) |
| Append-only histories | PASS. `tenant_feature_state_history` is append-only in the model and through DB triggers (UPDATE/DELETE signal). Every change is audited with the school key (§8.7.4 "audit records are always retained") |
| Exactly three grade sheets | n/a (unchanged) |
| Authorization server-side | PASS. `RuntimeFeatureGate` replaces `FailClosedFeatureGate` behind the Prompt 07 `FeatureGate` contract. `authz.permission` is now feature-aware (GET needs view, other methods need write), `feature:<key>,<mode>` is persistent Livewire middleware, and `ModulePolicy::featureAllows()` uses the same gate. Unknown keys fail closed |
| Four separate domains | PASS. Platform screens are behind `authz.permission:platform,…`. The school sees its modules and requests changes through `features.request` (school domain), which can never change a state (§8.4.1 Table 7, §29.C "Feature activation: PA O; PR/SA I") |
| Billing separation (D-71) | PASS. Plans hold entitlements only. See R-1 on the `plans.manage` remap |
| No live media via PHP/MySQL | n/a. `live_classes` is gated by EV-14 |
| No binary files in MySQL; no float money | PASS (no money or files here) |
| Governance from snapshots with suppression | n/a |
| Deactivation never deletes data | PASS for the D-66 path (AC3 counts rows before and after). C-2 and C-3 close the paths that bypass it |
| No invented prices, agreements, legal answers; EV gates | PASS. `closed_external_gates` is empty, so every EV gate is open. Production refuses gated entries until an AfroLandTech closure record is listed |

## Catalog fidelity (§29.A, §21, §21.1, §11)

**Completeness.** All 11 P rows of §29.A.1 (Multi-Tenant Database & Resolver and Platform Monitoring are F and correctly excluded), all 7 rows of §29.A.2, every grouped row of §29.A.3 split into named entries, and all 6 rows of §29.A.4 are present. That gives 81 entries: 11 B modules, 2 B submodules, 37 C modules (31 school, 6 governance), 9 C submodules, 4 C capabilities, 16 P modules, 1 P capability, and Feature Management (P, pilot). The separate entries the prompt asks for exist: Online Learning, and Live Classroom depending on it (§10.11.13); Assessment Components (§10.4.11); Descriptive Assessment (§10.4.12); Financial Holds (capability, EV-02); Emergency SMS (§12.5, D-31); parent grade-change SMS (§10.4.9); Payroll (§11.8). No invented module exists. The added capabilities (automated mobile money EV-09, live-class recordings EV-03) are named in §13.4/§33.5 and §10.11.12/D-55.

**Base set.** It matches §29.B Table 149 exactly (12 items, with HR staff records as a B submodule under the C module HR, as in §29.A.3 "C (records B)"), plus Enrollment (D8-2). Base entries are not deactivatable, cannot depend on C entries (validated), and their effective state is the tenant ceiling (Read-only only through Suspended or Archived status, D-49 and §9.10).

**Foundations.** The ten §29.A.6 items are `Foundations::KEYS`, not catalog rows. The sync validator refuses a foundation key as an entry. Foundation permissions are always allowed.

**Dependencies.** Every hard dependency traces to §29.A, §21, §21.1 or §11. My checks:

- Literal and correct: Timetable→Class-Subject, Attendance→Timetable, Assessment→academic structure plus Timetable (Examinations, §21), Results→Assessment + Class Sponsors + Guardians (Grade Change Alerts, §21), Promotion→Results/Subjects/Classes, Documents→Results, Transfers→Documents/Students/Attendance/Finance/Transfer Verification (§21), Payroll→HR+Finance, Funds→Finance (parent), Procurement→Finance/Funds/Inventory, Feeding, Infrastructure, Grants, Alumni, Extracurricular, Guidance, ID Cards→Students+Enrollment (§21, §11.7), Transport→Students/HR/Finance (§11.3 and §21.1 both list Finance unconditionally), Live→Online Learning, SMS→SMS Credit Allocation, Admissions→Website (§29.A.3; see C-5).
- Conditional dependencies correctly omitted: Hostel→Finance (§11.2 "if hostel fees are billed"), Inventory→Expenditure (§11.4 "if purchase costs are recorded there"), Hostel/Transport fee billing (§21).
- Infrastructure dependencies correctly omitted as non-catalog: Notification Engine, document template engine, file storage, Authentication, Resolver.
- Omitted to avoid cycles, which is acceptable as IMPL-REC but must be written down (C-1): Graduation→Academic Documents and Academic Documents (expanded)→Graduation/Transfers (§21; would cycle with Documents→Results/Transfers→Documents), and the P↔school links Learner Identity↔Student Management, Transfer Verification↔Transfers, Learning Service Allocation→Online Learning, Public Document Verification→Documents, Public Transfer Status→Transfers, Billing→Student snapshot.
- Derived, not literal (harmless because B entries ignore dependencies at run time, but they should be labelled; R-4): Guardians→Students, Classes→Academic Year, Class-Subject→Classes/Subjects, Enrollment→Classes/Academic Year (literal in §21), Tenant Export→Tenancy ("tenant registry", §21).

**The P-only-on-P rule.** It does not change a decision. §29.A marks P as "platform service (not school-activated)" and §29.B says AfroLandTech controls it. A per-school state for P makes no sense, so only release status applies, and a P→school-module hard dependency would mean nothing at run time and would create cycles. The mutual links stay in the descriptions. This is an implementation choice and must be in ADR 0011 (C-1).

## Runtime rule (§8.7.3)

| Condition | Implementation | Result |
|---|---|---|
| 1. Released for production | `released()`: Pilot or GA, and no open EV gate in production | PASS. "Pilot counts as released" is an IMPL-REC (C-1) |
| 2. School entitled (plan or override) | `Entitlements`: plan ∪ grant − withhold, time-bounded; C entries only; none ⇒ Inactive (D8-4) | PASS |
| 3. Activation state permits the action | Stored state, combined (most restrictive) with parent, dependencies and tenant ceiling; Active = all, Read-only = view/print/export | PASS. §8.7.3 says "viewing and export", Table 12 adds print, and both are honoured |
| 4. Role holds the permission | Prompt 07 `Permissions` in `RequirePermission` and `ModulePolicy` | PASS |
| 5. Scope covers the record | Prompt 07 `ScopeEvaluator` in policies | PASS |
| Cached per tenant, invalidated on change | `FeatureStateCache` per tenant, a catalog version bump, `valid_until` from override boundaries | PASS (tested) |

Without a school context, P is allowed on release and governance C is allowed on release only (D8-3, recorded). School modules are refused.

## §8.7.4 Table 12 and safeguards

| Item | Result |
|---|---|
| States Active, Scheduled, Read-only, Inactive (D-66) | PASS. Scheduled behaves as Inactive ("not yet"). No row = Inactive |
| New transactions blocked in Read-only and Inactive | PASS (AC5 with a test-only sample module) |
| Inactive hidden from menus; Read-only still listed | PASS (`DomainMenu::featureVisible`) |
| Jobs: Read-only keeps retention and export only; Inactive and Scheduled run nothing | PASS (`FeatureJobKind`, `RequireFeatureForJob`, arch test that feature jobs use it) |
| Impact preview: pending items, dependent modules, affected users | PASS for single-school deactivation. Bulk is FAIL (C-3) |
| Pending items completed, cancelled with a reason, or carried into Read-only | PASS. Scheduled runs carry new items and fall back to Read-only, so nothing is dropped |
| Dependency blocking shows what must be activated first (§8.7.2) | PASS. Active dependents block deactivation |
| School administrators notified in plain language (§12.6) | PASS for the D-66 path, through a log channel until Prompt 18. FAIL for the entitlement and release paths (C-2) |
| Never delete; reactivation restores full use | PASS (AC3) |
| Base set never deactivated (D-49) | PASS for activation controls. FAIL through release status (C-2) |

## Conditions (must be fixed before merge)

**C-1 — Missing governance records (governance rules 1–3).** The code and migration cite `ADR 0011 §2/§3/§4/§6`, `docs/decisions/2026-12-01-prompt-08-decisions.md` (D8-1 to D8-4), Q-105 and Q-106, and none of these exist on the branch. Write:
- ADR 0011 (feature activation). Label every one of these as IMPL-REC: the P-only-on-P rule; the cycle-avoiding omissions listed above; the omitted conditional and infrastructure dependencies; "Pilot counts as released"; the EV-gate mapping and `closed_external_gates`; most-restrictive combination with parent and dependencies; two-step queued deactivation; the 30-minute preview TTL; the base-ceiling mapping (Suspended/Archived ⇒ Read-only); and `ArchiveExport` in Inactive.
- The Prompt 08 decision record with D8-1 to D8-4 as AfroLandTech took them.
- Open questions: Q-105 (D8-3), Q-106 (D8-2), and the D8-1 question (exception to ADR 0008 §11a, §9.2.1).

**C-2 — Paths that cut a school's access outside the D-66 safeguards (§8.7.4, D-49, D-66).** Each of these administrator actions makes a feature that is Active or Read-only for a school unusable at once. None of them shows an impact preview, resolves pending items, checks dependents, or notifies the school administrators:
1. `CatalogAdministration::setReleaseStatus` moves a released entry back to In development or Retired. For a **base** entry this makes the base record set Inactive for every school, which contradicts D-49 ("they become read-only only through tenant suspension or offboarding, never through ordinary feature deactivation"). Only Feature Management is protected (`isFixed`).
2. `EntitlementService::override` with Withhold, `setPlanFeatures` removing a feature, `setPlanActive(false)`, and `assignPlan` to a different plan or to none.

D8-4 decides the **runtime result** of lost entitlement, and this condition does not re-open it. What it adds is that a deliberate administrator action with the effect of a deactivation must not skip the §8.7.4 safeguards. Smallest compliant fix: (a) refuse to move a released B entry to an unreleased status; (b) refuse a release rollback of a C entry, a withhold, a plan-feature removal, a plan deactivation or a plan reassignment while any affected school has that feature stored Active or Read-only. The refusal lists the schools, so the administrator first goes through the preview path (single or bulk, see C-3). Add tests for each refusal. Automatic expiry of a grant override's `ends_at` stays under D8-4 (see R-3).

**C-3 — Bulk deactivation without an impact preview (§8.7.4 "Before deactivation the administrator sees an impact preview"; D-66 "with impact preview").** `ActivationService::deactivateMany` queues `ApplyDeactivation` with `impact = null` and shows the administrator no pending items or affected users. It does not drop data (Read-only carries everything, Inactive is blocked when there are pending items, dependents block), but the preview requirement is literal. Smallest fix: the bulk screen requests per-school previews (`BuildImpactPreview` for each selected school) and shows an aggregate (pending items per school, blocking dependents, affected-user counts) before confirmation, and the confirmed preview summary is stored with each school's history row. Add a test.

**C-4 — Module labels persisted centrally go beyond D8-1 "minimal summary" (§9.2.1 Table 15: the feature-activation records "never contain school data of the module").** `ImpactPreview::summary()` correctly keeps counts only. But the `resolutions` stored in `tenant_feature_state_history` (from `validResolutions` and `ApplyDeactivation` `$outcome`) contain each module's `label`, and `recordBlocked` puts the unresolved labels into the persisted `reason` text. Smallest fix: persist only type, opaque reference, action and the platform administrator's cancel reason. Keep labels only in the short-lived tenant-prefixed preview cache. Add an assertion to the existing preview test.

**C-5 — Unlogged conflict in the architecture document (governance rule 1).** §29.A.3 says Admissions depends on Website. §21 Table 95 says the reverse ("School Public Website — Admissions page | Applicant & Admissions Management"). The catalog follows §29.A.3, so a school cannot activate Admissions without the Website module. That is a reasonable interim reading, but the conflict must go into `open-questions.md` for AfroLandTech. No code change is needed unless AfroLandTech answers otherwise.

**C-6 — Evidence and register (governance rule 6).** `docs/evidence/PROMPT_08/` does not exist, and the register says "In progress". The prompt can be reported complete only after the full `make test` and the evidence (catalog summary per level and status, test logs, manual verification on demo1/demo2 from prompt §13) are stored. CHANGELOG and the agent and skill updates (prompt §17, real middleware name `feature:<key>,<mode>`) are also still due.

## Recommendations (do not block the merge)

- **R-1 — `plans.manage` remap (IMPL-REC).** Moving it from `platform.billing` to `platform.features` fits entitlements (§29.A.1 "Feature Management: catalog, plans, activation"). Its description still says "and pricing", though, and §29.C and §13 put subscription pricing under Billing. When Prompt 26 adds prices, split the permission (entitlements under `platform.features`, pricing under `platform.billing`) so pricing stays inside the billing boundary (D-71 separation). Both are P, so there is no runtime effect today.
- **R-2 — `ArchiveExport` fails open on unknown keys.** `FeatureSnapshot::state()` returns Inactive for an unknown key, and Inactive permits `ArchiveExport`. Before Prompt 13 uses it: refuse unknown keys, and apply the §9.10 lifecycle rules for tenants whose ceiling is Inactive.
- **R-3 — Grant override expiry.** Tell the school administrators before an `ends_at` passes (§12.6), and write a history row when it passes. Otherwise the feature stops silently under D8-4.
- **R-4 — Label derived dependencies.** Mark the B-to-B derived dependencies and Tenant Export→Tenancy as "derived" in ADR 0011 or in a `source` value, so later readers can tell them apart from literal §21/§29 rows.
- **R-5 — Release status of built P modules.** `platform.tenancy` (Prompts 04–05) and others are "In development" while partly built. Feature Management (pilot) lists a dependency on it. There is no runtime effect, because P dependencies are not evaluated, but the catalog display is inconsistent. State the release process in ADR 0011: the prompt that builds a module moves it to Pilot after its gate.
- **R-6 — Literal hard dependencies with product impact.** Transfers→Finance/Attendance (§21) and Transport→Finance (§11.3, §21.1) mean a school without Finance cannot use Transfers or Transport. This is compliant as written. It is worth telling AfroLandTech when plans are defined, as information only, not as a question.
- **R-7 — §8.7.1 example "bulk SMS".** No catalog entry exists (`sms.send_bulk` sits under `sms`). Prompt 18 may add it as a capability if AfroLandTech wants it activated separately. Not required now.
- **R-8 — Prompt 07 AC3 test change.** The fail-closed assertion was replaced with an equivalent assertion against the real gate (allowed where Results is Active, refused in a school where it is not). This is not a weakening (governance rule 6). Recorded only.

## Items for AfroLandTech

- D8-1 open question (preview exception to ADR 0008 §11a) and C-5 (Admissions↔Website direction): to be filed in `open-questions.md` under C-1 and C-5.
- No other new product decision is needed. Every other choice above is IMPL-REC for ADR 0011.

## Sign-off

The chief-architect can sign off once C-1 to C-5 are fixed and re-reviewed. C-6 is required before the prompt is marked Passed in the register.

## Addendum: working-tree changes during the review

This review covers commit `f235747`. While it was being written, uncommitted changes appeared in the working tree: `docs/adr/0011-feature-activation.md`, `docs/decisions/2026-12-01-prompt-08-decisions.md`, additions to `open-questions.md`, and edits to `ActivationService`, `ApplyDeactivation`, `EntitlementService`, `FeatureCatalog` (Feature Management no longer depends on `platform.tenancy`, which partly addresses R-5), `FeatureStateResolver`, `RuntimeFeatureGate`, `FeatureStateCache`, `ImpactPreview` and others. I did not review them. They may address C-1 and parts of C-2 to C-4. Once they are committed, they need a re-review against the conditions above.

## Re-verification (e7358eb)

- **Scope:** `git diff f235747..e7358eb` (commits `c72ce9e`, `e7358eb`). I read `UsageGuard`, and the diffs of `CatalogAdministration`, `EntitlementService`, `ActivationService`, `ApplyDeactivation`, `ImpactPreview`, `FeatureStateResolver`, `RuntimeFeatureGate`, ADR 0011, `docs/decisions/2026-12-01-prompt-08-decisions.md` and Q-105 to Q-111. No code was changed by this review.
- **Tests at `e7358eb`:** in a separate compose project (`-p sms20archrev`), I ran `tests/Acceptance/Prompt08`, `tests/Isolation/FeatureStateIsolationTest.php`, `tests/Unit/FeatureManagement`, `tests/Feature/FeatureManagement` and the arch tests `CentralTableAllowList`, `FeatureAwareJobs` and `FeatureGatedComponents`. Result: **92 passed (961 assertions), 0 failed.**
- **Collision with a parallel run.** My first attempt used the shared test project (`sms20-test`) while another run was using it. The AC1 tests failed on "table already exists" because of the shared database, not because of the code. The `down` in my cleanup trap may also have stopped that parallel run. If a `make test` for C-6 was running at about the same time, it should be run again.

| Condition | Status | Evidence |
|---|---|---|
| C-1 governance records | **MET** | ADR 0011 labels every choice the document does not fix as [IMPL-REC]: P-only-on-P, the EV gates, "Pilot counts as released", two-step deactivation, cache, bulk preview, UsageGuard. The decision record holds D8-1 to D8-4. Q-105 to Q-111 are filed. The D8-1 question (Q-107) asks AfroLandTech to confirm in writing that the preview is not a fifth cross-school reader |
| C-2 access cut outside the D-66 safeguards | **MET, with one residual path (C-2a)** | `CatalogAdministration::setReleaseStatus` never un-releases a released B entry (D-49, Q-110). It refuses to un-release a C entry while a school uses it. `addDependency` refuses a new requirement that is not Active where the feature is used. `EntitlementService` refuses a withhold, a plan-feature removal, a plan deactivation or a plan change while a school uses the feature (grant overrides counted correctly). Tests are in `ReviewFixesTest` and `ActivationRulesTest`. **Residual C-2a:** `revokeOverride` on a **Grant** override has no `UsageGuard` check. Revoking the grant of a school that uses the feature, when its plan does not include it, cuts access at once with no preview, pending-item decisions or notice. This is the same class as the withhold path |
| C-3 bulk preview | **MET** | `requestPreviews` builds one preview per school. `deactivateMany` requires a current preview per school with matching feature and target, and stores its summary in the history. The bulk screen shows the previews combined. Inactive with pending items is refused and sent to the school's own page |
| C-4 no module labels persisted centrally | **MET** | Resolutions and outcomes now hold only reference, action and the administrator's reason. `recordBlocked` lists references only. Labels stay in the tenant-prefixed preview cache (D8-1, §9.2.1 Table 15) |
| C-5 Admissions/Website conflict | **MET** | Q-109 records the §29.A.3 and §21 contradiction. §29.A.3 is the interim reading |
| C-6 evidence, full gates, register, manual check | **OPEN (in progress)** | `docs/evidence/PROMPT_08/` does not exist at `e7358eb`, although ADR 0011's header cites `docs/evidence/PROMPT_08/REVIEW_RESOLUTION.md`. The register still says "In progress" |
| R-2 unknown keys and archive export | **DONE** | `RuntimeFeatureGate::permits` refuses unknown keys before any state lookup |

**Judgement: removal of the Feature Management → `platform.tenancy` dependency.** This is acceptable and changes no decision. §29.A.1 gives Feature Management's dependency as "Tenant registry", and §21.1 as "Feature catalog and tenant registry". The document uses "tenant registry" for the §9.3 registry and resolver. §21 phrases Tenant Database Export's dependency as "Tenant registry and resolver (Section 9.3)", and §29.A.1 gives the same dependency as "Resolver", which belongs to the F row "Multi-Tenant Database & Resolver". So reading it as the tenancy foundation (§29.A.6 "tenant isolation and resolution") is supported, and a foundation is never deactivatable. The removal was also necessary: `c72ce9e` now evaluates P→P dependencies at run time (code review S5), so a dependency on `platform.tenancy`, which is In development, would have made Feature Management itself Inactive. Follow-up **R-9**: `platform.tenant_export` still depends on `platform.tenancy`, derived from the same "tenant registry" phrase in §21. Under the new P→P rule it stays unusable until Tenant & School Management is released. Either align it with the Feature Management reading or record in ADR 0011 why it differs. This does not block the merge.

**Other notes.**
- ADR 0011 §4's bullet "P → Active" should read "P → Active when it and its platform dependencies are released", to match the paragraph below it. This is editorial.
- `e7358eb` also commits `docs/evidence/PROMPT_16/requirement-verification.md`, which is outside Prompt 08's scope. Confirm that it belongs on this branch, or move it to its own prompt branch.
- The security-related changes do not affect the architecture conditions: EV gates are now closed everywhere except local and testing, the cache key is taken before compute, there is one pending schedule per feature, and schedules are claimed under the row lock. I checked them for consistency with §8.7.3 and §8.7.4 and they are consistent.

### Final verdict (e7358eb)

**APPROVED WITH CONDITIONS. The merge may proceed once C-2a is fixed.**
- **C-2a (must fix before merge):** put the `UsageGuard` check in `EntitlementService::revokeOverride` for Grant overrides (refuse while the school uses the feature and its active plan does not include it), with a test. This is the same rule as C-2 (§8.7.4, D-66).
- **C-6 (must be done before the prompt is marked Passed):** full `make test` (re-run it if it overlapped the collision above), `docs/evidence/PROMPT_08/` including REVIEW_RESOLUTION.md, the register update, and the demo1/demo2 manual check.

The chief-architect signs off on the architecture of Prompt 08 once C-2a has its test and C-6 is complete.
