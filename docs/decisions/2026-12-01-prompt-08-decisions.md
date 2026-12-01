# Prompt 08 — decisions, implementation notes and follow-ups (1 December 2026)

Written by Claude Code during Prompt 08 (central feature catalog and activation framework). Implementation recommendations are in ADR 0011. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (1 December 2026)

Each was asked with a recommended option; AfroLandTech chose the recommended option every time.

| ID | Question | Decision | Open question |
|---|---|---|---|
| D8-1 | **Impact preview vs §9.2.1.** §8.7.4 requires the administrator to see a school's pending items and affected users; that data is in the school's database, and §9.2.1 allows only four cross-tenant readers. | A tenant-aware job runs **inside that one school** (normal job resolution, not a cross-tenant reader): `BuildImpactPreview` collects the modules' pending items and counts affected users; only a minimal summary (counts, short labels, opaque references, no personal data) goes back, kept in the cache (school-prefixed key) and copied into the history row on confirmation. Cancelling items runs as a job in the school too (`ApplyDeactivation`). Recorded as a narrow exception to ADR 0008 §11a in ADR 0011 §6 | Q-107 |
| D8-2 | **Enrollment Management** is not named in the §29.B base set | Base submodule of Student Management (`students.enrollment`, always active) | Q-106 |
| D8-3 | **Governance modules without a school context** (District/County/National Reporting, Analytics are class C) | Evaluated on release status only when there is no school context; a per-school state applies when the request concerns a school. All start in development, so in practice they stay blocked until Prompt 34 | Q-105 |
| D8-4 | **Lost entitlement while Active** | Deny everything (§8.7.3 literal); data untouched; the platform screen shows "not entitled" | — |

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N8-1 | **Prompt 07 acceptance test, beforeEach and one test changed.** `tests/Acceptance/Prompt07/Ac3PermissionAndScopeTest.php` used the test-only allow-list of the removed `FailClosedFeatureGate`. It now makes the modules under test really usable through the real gate (`Features::enable`), which is stricter. The test "until Prompt 08 the feature check fails closed" became "the feature check is part of the decision": the same principal is allowed where Results is active and refused in a school where it is not. Same intent, against the real gate; nothing weakened |
| N8-2 | **ADR number.** The prompt names ADR 0010; 0010 is the authorization ADR (Prompt 07), so this is **ADR 0011** |
| N8-3 | **Permission name.** The prompt writes `feature.activate`; the Prompt 07 catalog key is `features.activate` (same meaning). Kept as is: keys are permanent |
| N8-4 | **Permission catalog v2 (P07-F6).** Every permission's feature key is now a feature catalog key or a foundation key (`foundation.*`, §29.A.6). Notable remaps: platform administration/keys/identity/audit/backup/support → foundations; `plans.manage` → `platform.features` (§29.A.1 "Feature Management: catalog, plans, activation"; pricing stays Prompt 26); school `foundation` group split into `users_roles`, `school_configuration`, `class_sponsors`, `portals.student`/`portals.parent`, `platform.billing`, `platform.mapping`, `platform.tenancy`, `platform.devices`, `platform.tenant_export`; `holds` → `finance.holds`; budgets/funds → `finance.funds`; governance reporting split by level. New school permission `features.request` (School Administrator and Principal templates; §8.4.1, §29.C "PR I, SA I"; Q-100 item 4). Existing databases: run `authorization:sync --tenants` |
| N8-5 | **Platform services depend only on platform services.** §29.A lists mutual links (Learner Identity ↔ Student Management; Transfer Verification ↔ Student Transfers) that would be dependency cycles. Platform services are never activated per school (only their release status counts), so their links to school modules are named in the description instead. Validation enforces it. See Q-108 |
| N8-6 | **Notices.** Queued `SendFeatureNotice` with the plain-language summary (kept in the history). Delivery uses `LogFeatureNoticeChannel` until the Notification Engine (Prompt 18): **no notice reaches a person yet** (recorded deferral P08-F1) |
| N8-7 | **Bulk deactivation** has no per-school preview: to Read-only, every pending item is carried into Read-only; to Inactive, a school with pending items is blocked (recorded in its history) and must be done on its own page with its preview |
| N8-8 | **No extra table.** The impact preview lives in the cache (`t:{tenant_id}:feature-preview:{id}`, 30 minutes) and its summary is copied into `tenant_feature_state_history.impact`. History is append-only (model + database triggers); "notice sent" is its own history row |
| N8-9 | **Dev database incident (local only).** The first run of the new migration failed half-way (an index name over MySQL's 64 characters; MySQL DDL is not transactional) and left seven empty tables of this migration. They were checked empty and dropped, the index names were shortened, and the migration ran cleanly. No other table was touched |
| N8-10 | **Released = Pilot or Generally available.** Every entry starts In development except Feature Management (Pilot). The prompt that builds a module moves its entry to Pilot. In local development an administrator can change a release status on the catalog screen (audited) |
| N8-11 | **Prompt 08 acceptance tests changed during review (code review R3, `.claude/rules/50-testing.md`).** The tests were written in this prompt and are not yet merged. `Ac2RuntimeEvaluationTest` "condition 2" first revoked the grant override to show lost entitlement. Revoking a grant that a school depends on is now refused (architecture review C-2a), so the test asserts that refusal **and** shows lost entitlement through the grant's end date passing, which is the D8-4 case the condition covers. The production-gate test restores the environment in `finally` (SEC8-N11). Nothing asserted before is dropped or loosened: every request is still refused without entitlement, and a plan still entitles again |

## Follow-ups

| ID | Follow-up | Owner prompt |
|---|---|---|
| P08-F1 | Bind the Notification Engine as `FeatureNoticeChannel` (in-app first; SMS by configuration, §12.6) and resolve the school administrators as recipients | 18 |
| P08-F2 | Modules implement `PendingItemsProvider`: scheduled SMS (18), unposted payroll runs (25), scheduled live classes (32), open purchase requests (35) | 18, 25, 32, 35 |
| P08-F3 | Each module prompt moves its catalog entry to Pilot, declares `feature:<key>,<mode>` on its routes, `featureKey()` on its Livewire components and `FeatureAwareJob` on its jobs | 09–36 |
| P08-F4 | Export on request for Inactive modules uses `FeatureAction::ArchiveExport` | 13 |
| P08-F5 | Usage reports beyond adoption counts (§8.7.2 "usage and adoption reports") | 37 |
| P08-F6 | Restyle the feature screens with the component library; add them to the Playwright + axe suite | 09 |
| P08-F7 | Governance requests that concern a specific school evaluate that school's state (D8-3) | 34 |
| P08-F8 | Manual §13 check (demo1/demo2) by a person: `docs/evidence/PROMPT_08/MANUAL_CHECK.md` | AfroLandTech |
