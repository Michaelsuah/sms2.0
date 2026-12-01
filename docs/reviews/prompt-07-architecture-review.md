# Prompt 07 — Architecture review (chief-architect)

- **Subject:** Prompt 07 diff, branch `prompt/07-authorization-domains`, `git diff origin/main...HEAD` at commit `dca1851` (includes `7523cc2`, `422ee48` and `dca1851`, which added ADR 0010, `SupportAccessPolicy`, Q-100 to Q-102, the security plan update and CHANGELOG while this review was running).
- **Date:** 27 November 2026
- **Authority:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (read only). I used the existing extract `storage/app/private/arch.txt` and did not re-extract it. Sections read: §8.4, §8.4.1, §8.6.1 to §8.6.6, §8.7.1 to §8.7.3, §9.10.8 (D-21), §10.3.1, §10.4.9, §16, §16.1, §16.1.1, §16.2, §16.3, §16.4, §18.2 to §18.5, §29.C, and the register entries for D-03, D-60 and D-61.
- **Also read:** `planning/prompts/PROMPT_07_AUTHORIZATION_DOMAINS.md`, `docs/decisions/2026-11-27-prompt-06-decisions.md` (D6-1 to D6-5), `docs/decisions/2026-11-27-prompt-07-decisions.md` (N7-1 to N7-6), `docs/adr/0009-identity-model.md`, `docs/adr/0010-authorization-domains.md`, `docs/decisions/open-questions.md` (Q-073 to Q-078, Q-100 to Q-102), `docs/security/security-authorization-plan.md`, the execution register, and `docs/traceability/TRACEABILITY_MATRIX.md` (AUZ rows).
- **Code read:** `PermissionCatalog`, `RoleTemplates`, `PermissionDefinition`, `Permissions`, `RoleManager`, `ScopeEvaluator`, `ScopeTarget`, `ReportType`, `AssignmentService`, `AssistantSponsorGrant`, `GeoScope`, `GeoAssignment`, `GeoScopedRepository`, `EnsureDomain`, `RequirePermission`, `ModulePolicy`, `FeatureGate`, `FailClosedFeatureGate`, `SupportAccessPolicy`, `ApprovalService` (header and rules), `MfaRequirement`, `Role`, `DomainSwitch`, both authorization migrations, `routes/identity.php`, `routes/web.php`, `tests/Authorization/matrix.php`, `tests/Arch/GovernanceGeoScopeTest.php`, `tests/Arch/CentralTableAllowListTest.php`, `tests/Acceptance/Prompt07/Ac1FourDomainsTest.php`, `Ac3PermissionAndScopeTest.php`.
- **Requirements:** AUZ-01, AUZ-02, AUZ-03, AUZ-04, AUZ-05, AUZ-06. Touched: AUT-02 (MFA by permission, Q-073), CLS-02 and RES-02 (sponsor scope groundwork), PAY-03 and DOC-04 (segregation), RPT-04 (D-58 grant as a D-60 operation).
- **This review changed no code.**

## Verdict

**APPROVED WITH CONDITIONS.**

The design follows §16.3 and D-03 (four domains, own-domain-only permission answers, a 403 on another domain's routes before authentication), §16.2 (least privilege, no implied segregated permission, audited grants), §10.3.1 (permission AND assignment), §16.4 (mandatory geographic filter that fails closed, acting scope end date, export header) and D-60 (all ten §18.5 operations, requester never approver, no invented thresholds). It changes no confirmed decision. The Principal's two-domain case is the linked governance identity agreed in D6-1 / Q-074. `principal_reporting` can only be assigned when a verified link exists.

One finding contradicts a confirmed decision in what is seeded by default. It must be fixed before merge (C-1). C-2 and C-3 are documentation and evidence items, also needed before merge. C-4 and C-5 go to open questions or the register. The R items are carried to the named prompts and do not block the merge.

**Tests.** I ran the following in a separate test stack (`docker compose -p sms20review -f compose.yaml -f compose.test.yaml run --rm app php artisan test …`): `tests/Acceptance/Prompt07`, `tests/Arch/GovernanceGeoScopeTest.php`, `tests/Arch/CentralTableAllowListTest.php`, `tests/Authorization`, `tests/Unit/Authorization`, `tests/Feature/Authorization` and `tests/Isolation/AuthorizationIsolationTest.php`. Result: **107 passed (4,762 assertions), 0 failed.** That run used the working tree just before `dca1851` (its `SupportAccessPolicy` and test change were present, uncommitted). I did not run the full `make test` (coverage gate, PHPStan, E2E).

## §33.2 foundations checklist

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational table in central DB | PASS. Central: `central_permissions`, `central_role_permissions`, `central_approval_requests`, `central_approval_decisions` (platform and governance catalogs and grants, central D-60 operations), all on the allow-list with § reasons (§9.2, §16). Tenant: `permissions`, `roles`, `role_permissions`, `user_roles`, `assignments`, `assistant_sponsor_grants`, `approval_requests`, `approval_decisions`. No table name is shared between central and tenant (N7-1) |
| Learner IDs generated only centrally | n/a |
| Codes/IDs permanent strings | PASS. Permission keys are permanent; removed keys are retired and never reused. Class, subject and year references are opaque strings until Prompts 15/17 |
| Append-only histories | PASS for this scope. Assignments end with an effective date. Assistant grants are revoked by timestamp, and the row is kept (§10.3.1 history). Grants and revokes are audited |
| Exactly three grade sheets | PASS. `ReportType` has Master, Periodic and Final only (§10.3.1, §10.4.4) |
| Authorization server-side (role + permission + scope + feature state) | PASS with conditions. `ModulePolicy::allows()` combines feature state, permission and scope. The feature gate fails closed until Prompt 08. See C-1 and R-5 |
| Four separate domains | PASS. Separate guards, route groups, catalogs, menus and policies. `Permissions` answers only from the identity's own domain catalog. The Public domain has no permissions and, so far, no route group of its own (C-4) |
| Billing separation (D-71) | PASS. Platform `billing.*` is central. School `finance.subscription_expense` is the D-71 line. `subscription.initiate` only initiates, never confirms (§8.4.1, §29.C) |
| No live media via PHP/MySQL | n/a |
| No binary files in MySQL; no float money | PASS. The approval `amount` and `threshold` are `decimal(19,4)` with a `currency` column (ADR 0005) |
| Governance from snapshots with suppression | n/a here. The export header uses `ReportLevel::AboveSchool` through `ReportOutput`; suppression comes in Prompt 34 |
| Deactivation never deletes data | n/a. Catalog keys are retired, never deleted |
| No invented prices, agreements, legal answers; EV gates | PASS. No D-60 threshold is invented: a null threshold means two people are always required. The approval TTL of 72 h is labelled IMPL-REC. Holds stay off and segregated (§10.6.3 gate) |

## Findings

### Domain separation (§16.3, D-03, §8.6.5): PASS

- `EnsureDomain` runs first in every domain group, sign-in pages included, and has priority before `auth:*` (N7-6). A session of another domain gets 403 on every route. The matrix (32 roles × 61 routes) shows governance = 403 on every `platform.*` route (§33.6, AC2).
- The second control is independent: `Permissions::has` looks the key up only in the identity's own domain catalog and counts only central roles of that domain. A mis-assigned platform row therefore grants a governance identity nothing.
- The governance catalog contains none of the functions §8.6.5 forbids. The only administrative entry is governance `identity.administer`, which nobody holds and which is the subject of Q-101.
- Governance roles are managed only by platform staff holding `governance.users_manage` (§8.4.1, §29.C "Governance user assignment: PA O").
- Principal: `RoleManager::requireSameDomain` rejects any second-domain role and allows `principal_reporting` only for a governance identity with a VERIFIED `GovernanceIdentityLink` (D6-1, Q-074). This is legitimate because AfroLandTech answered Q-074. The literal §16.3 wording ("a user account can hold roles in more than one domain") was already recorded in the Prompt 06 review. See R-1 on link revocation.

### Catalogs and templates (§16, §16.1, §16.1.1, §16.2, §29.C): PASS with conditions

- The catalogs are platform-defined (§16): platform 32, governance 25, school 121. They are versioned, seeded centrally and copied into each school at provisioning. All items the prompt names are present, and a test checks this.
- **Segregation (§16.2, §11.8, AUZ-06).** The School Administrator template holds none of `payroll.*`, `documents.signature_images`, `export.data`, `devices.revoke` or `holds.*`. The Platform Super Administrator holds none of `tenant.export`, `devices.control`, `tenant.approve_deletion` or `governance.grant_records`. Platform Operator is empty: each permission is granted individually (§16.1 "holding one … never implies another"). Payroll Officer has `payroll.process` and `payroll.reports` but not `payroll.configure`, which is a separate grant (§11.8). This matches the document.
- **MFA flags (D-61, D6-2/Q-073 "by permission").** Every central permission requires MFA. School M flags cover administration, finance, payroll, HR and holds. Registrar, Teacher, Student, Parent and the module-only roles hold no M permission. Registrar is not made a D-61 role, and a test enforces this. No template adds a role to D-61. Holds count as finance (R-3).
- **Least privilege:** `createRole` creates an empty role (§16.2).
- **Template contents are IMPL-REC.** They are presented as such in ADR 0010 §3 and Q-100. I found no template that contradicts the document, with the exception of C-1.

**C-1 (must fix before merge): Class Sponsor access does not work with the seeded templates. §10.3.1 CONFIRMED DECISION, §16.1, CLS-02, RES-02.**

§10.3.1 says "Sponsorship is an assignment, not a separate role" and "The Class Sponsor has access to all grade-sheet and reporting functions for the assigned class … view, compile, print, and download". §16.1 says the same: "Class Sponsor (an assignment, not a separate role) | A Teacher assigned to a class … views, compiles, prints, and downloads" all three sheets.

The Teacher template holds only `gradesheet.master.view/print/download`. `ModulePolicy::allows()` requires the permission as well as the assignment. A teacher assigned as Class Sponsor through `AssignmentService` therefore cannot view a Periodic or Final sheet and cannot compile any sheet. The school has to create and grant an extra role first. `Ac3PermissionAndScopeTest` does exactly that ("The teacher template lacks the periodic/final permissions: give the sponsoring teachers a role with them"). In practice this turns sponsorship into a role, which contradicts the confirmed decision. It also blocks Assistant Sponsor grants for Periodic/Final unless the extra role exists, so the assistant's grant is no longer the only gate the school sets.

*Smallest compliant fix:* add all twelve `gradesheet.*` permissions to the Teacher template. Scope still limits them, because `ScopeEvaluator::coversGradeSheet` gives a teacher with no sponsor assignment only the Master sheet of their own subject (view/print/download, never compile), and an assistant only the individually granted report type × action. Then change the AC3 sponsor test to use only the seeded Teacher template, and add a negative test: a plain teacher holding all twelve permissions but no sponsor assignment can still reach only the own-subject Master sheet. This does not weaken the test; it tests the document's model. (Alternative: if the team prefers to keep the Teacher template as it is, the conflict must go to AfroLandTech as an open question. It cannot stay as it is silently.)

**C-5 (open question, not blocking): who prepares governance reports, and in which domain. §8.6.3, §8.4.1, §29.C, §16.3.**

§8.6.3 says "Draft | School officers with 'prepare report' permission" and §8.4.1 says "Principal submits; officers prepare". §29.C gives SA, RG, FO and OS "O" for preparation and the Principal "A". The catalog has `reports.prepare` only in the **governance** catalog, held by `principal_reporting`. School officers have no governance identity (D6-1), so they cannot hold it. The school catalog has no prepare permission. §16.3 domain 3 allows school users to reach Domain 2 only through "the Principal's reporting functions". So it is unclear whether drafts are prepared in the school domain (school permission, school DB) and frozen into a snapshot on submission, or prepared centrally. I recommend raising this as an open question for AfroLandTech, with owning prompt 34. Proposed safe default: drafts are prepared in the school domain under a new school permission (for example `governance_reports.prepare`, school catalog); the governance `reports.prepare` stays with the Principal only. §8.6.3 also mentions "an officer the Principal has delegated, recorded as 'on behalf of'". The delegation permission is a Prompt 34 item.

### Assignment scope (§10.3.1, §16.2, §18.2): PASS, subject to C-1

- Both halves are required (permission via `Permissions`, scope via `ScopeEvaluator`), as §10.3.1 says ("Both conditions must hold").
- A subject teacher gets only the Master sheet of their own subject: view/print/download, never compile, never class-wide.
- A class has exactly one active Class Sponsor per year, enforced under a row lock. Mid-year changes end the assignment with a date. Assignments are made only by holders of `sponsors.assign`, and everything is audited with user, class, year and reason.
- Assistant Sponsors start with nothing and receive grants one at a time per report type × action, and each grant is audited (§10.3.1).
- The Principal/academic administrator row is the explicit `academic.school_wide_scope` permission, held by School Administrator, Principal and VP Academics. It is never implied by a role name.
- Sponsor report activity audit ("every view, compilation, print and download"): the modules that serve the reports must write it (Prompt 21). It is not built here, and the traceability row correctly says Partial.
- "Own linked students" fails closed (`NoGuardianLinks`) until Prompt 16. "Own records" uses id equality.

### Geographic scope (§16.4, §8.6.4): PASS (framework), with R-2

- `GeoScope` is built from active assignments. An empty scope or an unmapped level gives `1 = 0`. National scope adds no filter (§8.6.4 "Ministry-level users national aggregates").
- `GeoAssignment` refuses acting scope without an end date (§8.6.4, §16.4). The scope is read at request time, so reassignment takes effect at once.
- `exportContext()` puts the scope in the header, and `ReportOutput` audits the export (§16.4).
- Scope data arrives with Prompt 10. Until then `NoGeoAssignments` is bound (fails closed), and the register records this honestly.

### Maker-checker (D-60, §18.5): PASS

The register lists exactly the ten §18.5 operations. Each has an owning prompt that is plausible against the index: 13, 13, 16, 26, 24, 24, 27, 14, 34, 15. The rules are sound: the requester is never an approver, the approver needs the approver permission at decision time, the payload is hash-bound, approvers must be N distinct people, the request expires, it can be consumed once, and a missing threshold means two people are always required. No threshold or amount is invented. See R-4 on D-21.

### Support access (AUZ-05, §8.4, §16.2): PASS (interim)

The gate is the individually granted `support.access` permission. `PlatformContext` (Prompt 05) writes to both audit logs. Q-075 is still open, and its safe default is applied (read-only; welfare, clinic, discipline, guidance and HR disciplinary records excluded). Q-075 is correctly still shown as open. The school-facing history view is Prompt 12.

### Fail-closed stubs: PASS (honest), with C-4

`FailClosedFeatureGate` denies everything outside the testing environment (§8.7.3). `NoGeoAssignments` and `NoGuardianLinks` fail closed. All three are in the register table "Prompt 07 fail-closed stubs ('wired in NN')" and are not presented as done.

## Conditions

| ID | Condition | § / decision | Blocks merge |
|---|---|---|---|
| C-1 | Add the twelve `gradesheet.*` permissions to the Teacher template so that a Class Sponsor *assignment* alone gives sponsor reporting (scope still limits it), or raise the conflict with AfroLandTech. Update the AC3 sponsor test to use only seeded templates, and add the plain-teacher negative test | §10.3.1 (confirmed decision), §16.1, CLS-02, RES-02 | Yes |
| C-2 | Store the Prompt 07 evidence in `docs/evidence/PROMPT_07/` (the folder does not exist at `dca1851`). The traceability matrix already marks AUZ-01, AUZ-02 and AUZ-06 **Done** and cites `docs/evidence/PROMPT_07/ACCEPTANCE_CHECKLIST.md`. A row is Done only with stored evidence (governance rule 6) | Governance 4 and 6 | Yes (before the prompt is reported Passed) |
| C-3 | Q-100 (template review) must name the template choices that go beyond the document's literal text, so AfroLandTech reviews them knowingly: (a) school `export.data` and `holds.*` are segregated and excluded from the School Administrator template, although §16.2's list names "tenant database export" and §8.4 gives the School Admin "Yes" for self-service export and for holds (the result is stricter but still grantable, and follows Prompt 07 task 2); (b) `holds.*` are MFA-flagged as finance, so anyone granted them, including a Registrar, becomes MFA-required (D6-2 by permission); (c) the §29.C omissions listed in R-6 | §16.2, §8.4, §29.C, D6-2 | Yes (documentation only) |
| C-4 | Add three rows to the register's stub/follow-up table: the Public domain route group with `authz.domain:public` and a test that public routes never carry `auth:*` (Prompt 33; AC1 currently checks only the platform, governance and school prefixes); the school-facing support-access history view (Prompt 12); and the D-21 approver-qualification gap (R-4, Prompt 13) | §16.3 domain 4, AUZ-05, D-21 | No (documentation only) |
| C-5 | Raise "who prepares governance reports and in which domain" as an open question (for example Q-103) with the safe default above. Owning prompt 34 | §8.6.3, §8.4.1, §29.C, §16.3 | No |

## Recommendations carried forward (IMPL-REC, non-blocking)

| ID | Recommendation | § | Prompt |
|---|---|---|---|
| R-1 | `principal_reporting` is checked against a verified link only when it is **assigned**. If the link is later revoked (the Principal leaves the school), the role remains and the governance identity can still sign in directly. The geographic scope fails closed once the Principal-of-school assignment ends (§8.6.4), which limits the effect. Even so, `Permissions` should ignore `principal_reporting` without a currently verified link, or revoking the link should remove the role in the same transaction | §16.3, §8.6.4, D6-1 | 10 at the latest |
| R-2 | `GovernanceGeoScopeTest` is lexical: a single `->scoped(` anywhere in a file satisfies it. When the real repositories arrive, strengthen it so that every public query method goes through `scoped()`, or add a runtime assertion on the query log that every governance query has the scope predicate | §16.4, AUZ-04 | 14 / 34 |
| R-3 | Holds and other non-D-61-named permissions with an M flag: record in ADR 0010 §5 which D-61 category each M flag maps to (holds → finance; audit and config → school administrator). This keeps "by permission" from becoming a silent widening of D-61 | D-61, D6-2 | 07 (ADR text) |
| R-4 | D-21 needs **two different qualifications**: a Platform Super Administrator plus a second user holding `tenant.approve_deletion` (§9.10.8). `ApprovalService` has one approver permission plus N approvers. Prompt 13 must add per-slot approver qualification, not just `requiredApprovals = 2` | §9.10.8, D-21, D-60 | 13 |
| R-5 | `authz.permission` (`RequirePermission`) does not check feature state. That is fine for the foundation (identity) routes, which can never be deactivated (§8.7.4). Prompt 08 should either make the middleware feature-aware (foundation exempt) or add an arch rule that every module route also goes through a `ModulePolicy`, so a later prompt cannot open a route on permission alone | §8.7.3 | 08 |
| R-6 | Minor §29.C items for the Q-100 review or the owning prompts. Student has no `subscription.initiate` (§29.C ST = I). Parent has no `subscription.view` (PG = V). The school catalog has no permission for requesting feature changes (§8.4.1; PR/SA = I), requesting learner identity corrections (PR/SA/RG = I) or proposing promotions (TE = I) | §29.C, §8.4.1 | 08, 16, 22, 26 |

## Items for AfroLandTech (not resolved by this review)

- Q-100 (template contents), Q-101 (who administers governance accounts), Q-102 (self-escalation rule): already raised by the team, correctly as questions.
- Q-075 and Q-077: still open. Prompt 07 applies their safe defaults and does not mark them answered.
- New: C-5 (where governance reports are prepared). If the team chooses the alternative in C-1, also the Class Sponsor template conflict.

## ADR 0010

ADR 0010 is correctly labelled an implementation recommendation and changes no confirmed decision. It can move to **Accepted** when C-1 and C-3 are done and R-3 is reflected in its §5. Approval of the Prompt 07 pull request by AfroLandTech remains the final step.
