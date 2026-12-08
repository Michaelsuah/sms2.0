# Security and Authorization Plan — AfroLandTech SMS 2.0

| | |
|---|---|
| Prompt | 01, task 6 |
| Owner | security-engineer |
| Source of truth | `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (v1.4, 24 Nov 2026, SHA-256 `4a06202e…62e3`) |
| Audience | Engineers implementing Prompts 04–42 |
| Requirement IDs | AUT-01…04, AUZ-01…06, AUD-01, SEC-01…09, FEA-03, VER-01/02, TRF-01…04, RPT-04, OFF-06, EXP-01, LID-04, MAP-01, ACS-05, FIN-05/06, SUB-05, DEV-01, IR-01, IR-03 |
| Status | Plan written in Prompt 01. **Sections 1–3 and 5 (framework) implemented by Prompt 07: see ADR 0010 and `docs/security/permission-catalog.md`**; section 4 by Prompt 06 (ADR 0009). Where the code differs from this plan, the ADRs are current. |

**How to read this file**
- **DOC** means the architecture document states it, with the § given.
- **IMPL-REC** means an implementation recommendation from this plan. It is not a product decision and must be recorded in an ADR before it is built (governance rule 2).
- **"Not specified: configuration value, AfroLandTech to set"** means the document is silent. Never hardcode a number in that case. Read it from configuration; the safe default is listed only where a fail-closed default exists.
- N-numbers (N1–N44, F1–F9) are the lead reviewer's candidate questions in the Prompt 01 review notes. New items from this plan are **SN-01…** (section 9). All of them go to `docs/decisions/open-questions.md` through the lead.

## Implementation status (Prompt 07, 27 Nov 2026)

| Plan item | Implemented as | Notes |
|---|---|---|
| §1 domains, §1.4 negative route tests | `authz.domain` middleware, guards (Prompt 06), `tests/Authorization/matrix.php` (32 roles × 61 routes) | 403 for a session of another domain on every route, sign-in pages included |
| §2.2 evaluation order, steps 1, 11, 12 | `EnsureDomain`; `Permissions`; `ScopeEvaluator` / `GeoScope` | Steps 8–10 (feature state): `RuntimeFeatureGate`, Prompt 08 (ADR 0011) |
| §2.3 / SN-03 fail-closed feature stub | `FailClosedFeatureGate` denied everything until Prompt 08, which replaced it with `RuntimeFeatureGate` (unknown keys still refused) | Resolved |
| §3 catalog skeleton | `PermissionCatalog` (key names differ slightly, e.g. `support.access`, `tenant.export`, `payroll.process`; domain is a column) | Generated catalog: `docs/security/permission-catalog.md` |
| §3.5 scope types | Assignments, assistant grants, own record, linked student (fails closed until 16), geographic (assignments in 10), support session | Named designees, D-58 grants: Prompts 34/35 |
| §3.6 segregated | `segregated` flag; no administrator template holds one; no self-grant (Q-102) | |
| §4.1 D-61 by permission (SN-05) | `requires_mfa` on permissions; role flag derived; `MfaRequirement` checks permissions too | Registrar and clinic/welfare not added (D6-2) |
| §5 maker-checker | `ApprovalService`; wiring table in the execution register | Each owning prompt adds its tests (§5.4) |
| SN-07 / Q-075 support access | Safe default: `SupportAccessPolicy` | Q-075 still open |

---

## 1. The four authorization domains (§16.3, Figure 3, D-03, §8.4, §8.4.1, §8.6.5)

### 1.1 Domain table

| # | Domain (DOC) | Users (DOC) | Dashboards (DOC §16.3, §30.2) | Never reachable from this domain (DOC) | Route group / guard label (IMPL-REC, see P06 task 2) | Identity store (IMPL-REC, P06 ADR 0008) |
|---|---|---|---|---|---|---|
| 1 | AfroLandTech Platform Administration | AfroLandTech staff: Platform Super Administrator, Platform Operator (granular permissions), Finance & Billing Officer, Learner Identity Reviewer (§16.1, §16.1.1) | Platform Administrator Dashboard; finance and support consoles | School data without audited support access; governance review actions (§16.3) | `/platform/*`, guard `platform`, route names `platform.*` | CDB `central_users` |
| 2 | Education Governance | Principal (reporting), DEO, County Education Officer, Ministry-level (§16.3) | Principal/School Reporting, DEO, County Education Officer, Ministry/National | Any Domain 1 function; identifiable records without a D-58 grant (§16.3, §8.6.6) | `/governance/*`, guard `governance`, `governance.*` | CDB `central_users` |
| 3 | School Tenant Operations | School staff, students, parents (§16.3) | Role dashboards (§30.2: Principal, School Administrator, Finance Officer, Registrar, Teacher, Class Sponsor, Student, Parent) | Other schools; Domains 1 and 2, except the Principal's reporting functions (§16.3) | `/school/*`, guard `school` (with separate student and parent guards if ADR 0008 chooses them), `school.*` | SDB `users` per tenant |
| 4 | Public Services | Anyone (§16.3) | Public pages | Any authenticated function (§16.3, §16.2) | `/`, `/verify/*`, `/transfer-status/*`, `/apply/*`, school host sites; no guard; `public.*` | none |

Labels in the last two columns are **IMPL-REC**. The document requires only that each domain have "its own permission catalog, route group, menus, and policy checks" (§16.3).

### 1.2 What is never reachable (expanded from DOC)

| From | Must never reach | Source |
|---|---|---|
| Governance (any role, including Principal-reporting) | Create or delete platform admins; subscription plans, pricing or revenue; SMS credit allocation or provider configuration; provision or delete tenant DBs; view DB credentials; global platform settings; module activation; internal support tools; private platform operational records; any other commercial or infrastructure function | §8.6.5, D-03 |
| Governance | Identifiable student, guardian, staff or financial records, except under an active D-58 grant; live school DBs (snapshots only) | §8.6.6, §17.3 |
| Governance | Editing a lower level's figures | §8.6.1, §8.6.3 |
| D-58 grant holder | Platform administration or school administration functions | §8.6.6 |
| Platform staff | A school's data, except through audited support access; governance review actions | §8.4, §16.2, §16.3 |
| Platform staff | Confirming a payment by reference alone | §13.11 |
| School users | Other schools' data; Domain 1; Domain 2 (except the Principal's reporting) | §16.3 |
| School users | Marking a subscription payment as received; changing a confirmed allocation or settlement records | §13.9 |
| School users | Changing their own SMS balance | §12.5 |
| School users | Generating Learner IDs | §8.4.1, §10.2.2 A |
| Students and parents | Records of other students; another parent's child | §16.2, §13.7 |
| Public | Any authenticated portal; searching or browsing students or transfers | §16.2, §18.6, §15.9 |
| Tile container | Any database, secrets, Docker socket | §8.8.3, §18.8 |

### 1.3 Domain switching (§16.3)
- **DOC:** One account may hold roles in more than one domain "only where defined". The only defined case is the Principal (school + governance). The switch is explicit in the UI and recorded in the audit log.
- **IMPL-REC:** Use a separate session context per domain. The switch requires the user to be MFA-verified in the target domain (both domains require MFA for a Principal under D-61). Write the audit entry to **both** the platform audit (CDB) and the school's audit (SDB). Menus are rebuilt from the target domain's catalog.
- Identity linkage between a tenant user and a central identity is unspecified (N30). P06 ADR 0008 proposes a verified link record; that is IMPL-REC.
- Delegated school officers who "prepare report" (§8.6.3) appear to need governance-domain access, but §16.3 names only the Principal → **SN-01**.

### 1.4 Negative route tests (required; P07 AC1/AC2, §33.6)

| Test | Expected | Owner |
|---|---|---|
| Every governance role × every `platform.*` route, including direct URL and Livewire update endpoints | 403; no platform menu rendered | P07 (matrix), re-run P41 |
| Every school role × every `platform.*` and `governance.*` route (except a linked Principal after an audited switch) | 403 | P07 |
| Platform roles × `school.*` routes with no active support session | 403 | P07 / P12 |
| Platform roles × governance review actions (return/validate/approve) | 403 | P07 / P34 |
| Unauthenticated × every authenticated route | redirect to login or 401; never data | P06 |
| School A user × school B record IDs (HTTP, Livewire payload, signed URL, queued job) | 403/404, no data | P05 isolation suite (`--group=isolation`) |
| Session issued for tenant A replayed against tenant B | rejected | P06 AC5 |
| Matrix generator: a named route missing from `tests/Authorization/matrix.php` | test fails | P07 AC6 |

---

## 2. Decision rule per request (§8.7.3, §16.2, §18.5 "Permission-scoped access", §10.3.1)

### 2.1 The rule (DOC)
A request is allowed only when **all** of these hold (§8.7.3):
- the feature is released for production
- the school is entitled (by plan or override)
- the activation state permits the action
- the role holds the permission
- the assignment or geographic scope covers the record

The checks run on the server for every request, including PDF and download generation and offline caching (§10.3.1). Hiding a menu is never the control.

### 2.2 Evaluation order (IMPL-REC; the document lists the conditions but no order)
Figure 12 gives an order only for activation (availability → entitlement → dependency → impact), not for request evaluation.

| Step | Check | Fails with (IMPL-REC) | Source |
|---|---|---|---|
| 0 | TLS, CSRF (state-changing), request ID, rate limiter for the endpoint class | 419 / 429 | §18.5 |
| 1 | Domain resolution from the route group; reject a user without a role in that domain | 403 | §16.3 |
| 2 | Authentication; account not suspended | 401 / login | §18.3, §14.6.3 |
| 3 | **MFA gate:** if the user holds any D-61-flagged role and has no verified factor in this session → only enrolment/challenge routes allowed | 403 (redirect to enrol/challenge) | §18.5, D-61 |
| 4 | Device status: Blocked/Revoked installation → reject and send a clear-data instruction | 403 | §14.6.3 |
| 5 | Session timeouts (idle/absolute); re-authentication window for sensitive actions | re-auth | §18.5 |
| 6 | Tenant resolution (school domain and school sites) through the resolver; fail closed; no fallback DB | 404 | §9.9, §18.1 |
| 7 | Tenant lifecycle status gate (Suspended/Archived/Pending Deletion/Deleted) with the documented exceptions (view and pay subscription §13.5; public verification §13.5/D-26; unexpired transfer codes D-27) | 403 / holding page | §9.10.1, §13.5 |
| 8 | Feature released (release status) | 404 / "not active" | §8.7.3 |
| 9 | School entitled (plan + override with end date) | 404 / "not active" | §8.7.2–8.7.3 |
| 10 | Activation state: Active → all; Read-only → view, print, export only; Inactive/Scheduled → none | 403 / "read-only" | §8.7.3, §8.7.4 |
| 11 | Permission held by one of the user's roles in this domain (segregated permissions never implied) | 403 | §16.2 |
| 12 | Scope: assignment (class-subject, sponsor, assistant grant, own linked student, own record) **or** geographic scope (school/district/county/national; acting scope with end date) **or** D-58 grant (purpose, category, expiry) | 403 | §10.3.1, §16.2, §16.4, §8.6.6 |
| 13 | Record-state and workflow rules (grade status, locked structure, locked payroll period, issued document immutability, hold) | 409/422 | §10.4.6, §9.11.4, §11.8, §10.6.3 |
| 14 | Maker-checker: approver ≠ requester and holds the approver permission | 403 | §18.5, D-60 |
| 15 | Audit: write the action audit; for sensitive reads, write the read audit | — | §18.5 |

- Steps 8–10 do not apply to the never-deactivatable foundations (§8.7.4, §29.A.6).
- For the base school record set (D-49), steps 8–10 apply only through tenant suspension or offboarding.
- How feature state applies to **governance** modules, which are class C "per school" (§29.B) while a DEO spans many schools, is undefined → **SN-02**.

### 2.3 Fail-closed rule (DOC spirit §9.9, §18.1; specifics IMPL-REC)
- **Deny** on any of these: unknown feature key, unknown permission key, missing scope evaluator, unresolved tenant, cache miss followed by a DB error, a missing assignment end date where one is mandatory (acting scope, D-58 grant), an exception inside a policy, or a queued job without tenant context.
- **No stub may return "allow".** P07 task 7 plans `featureAllows()` as a stub "returning true until Prompt 08". That is fail-open. **Recommendation:** return `false` for every feature key except an explicit test-only allow-list until P08 lands, or land P07 and P08 together → **SN-03**.
- **Queued jobs** (PDF compile, exports, notifications) re-authorize the requesting user at run time (§10.3.1; P21 task 6).
- **Livewire:** every action is a public endpoint. Authorize in `mount()` and in every action. Lock IDs (`#[Locked]`). Never trust client-sent IDs without a policy check.
- **Offline sync** uses the same chain; offline is a queue, not a bypass (§14.3.3).

---

## 3. Permission catalog skeleton (§16, §16.1, §16.1.1, §16.2, §29.C, named permissions throughout)

**Naming:** `domain.module.action`. The naming scheme is **IMPL-REC** (ADR 0009). The document fixes only that the catalog is platform-level and that roles are school-configurable within it (§16, §22).

Prompts use short keys (for example `location.verify`, `tenant.approve_deletion`, `support.access`, `sms.emergency`). **IMPL-REC:** store `domain` as a column and treat the short key as `module.action` within that domain, so the two are the same key.

Columns:
- **"Holders (DOC)"** gives default holders only where the document states them. "—" means not stated: nobody holds it until granted (least privilege, §16.2).
- **Seg** = segregated: never implied by any administrator role or template (§16.2, §11.8).
- **MC** = maker-checker (section 5).
- **MFA** = holding it makes the holder a D-61 user (section 4); "R" = recommended (SN-05).

### 3.1 Platform domain (Domain 1)

| Permission (IMPL-REC name) | Named in DOC as | § | Holders (DOC) | Seg | MC |
|---|---|---|---|---|---|
| platform.admins.manage | manages platform administrators | 16.1.1 | Platform Super Administrator | | |
| platform.keys.manage | key management | 16.1.1, 18.5 | Platform Super Administrator; "named AfroLandTech roles" | Y | |
| platform.tenant.provision | school provisioning | 16.1, 16.1.1, 8.4 | Platform Operator (granted individually) | Y | |
| platform.onboarding.approve | "authorized AfroLandTech platform role approves the onboarding record" | 8.5, 15.7 | — | | |
| platform.tenant.lifecycle | suspend, cancel, reactivate (D-23 platform approval) | 8.2, 9.10.3, 13.5 | — | | |
| platform.tenant.approve_deletion | "approve tenant deletion" | 9.10.8 | Second approver alongside a Super Admin (D-21) | Y | Y |
| platform.tenant.retention_agreement | non-default retention approval | 9.10.6, D-25 | Platform Super Administrator | | |
| platform.tenant.export | "Export tenant database" | 19.1, 16.1, 16.2 | Individually granted; never school users | Y | Y (D-45) |
| platform.tenant.export_approve | approver of a manual export | 19.1, D-45 | — (different person from the requester) | Y | Y |
| platform.registry.manage | geographic administration: counties, districts, schools | 8.5, 16.1 | Platform Operator; "only platform administrators" | | |
| platform.features.activate | feature activation | 8.7.2, 16.1.1 | Platform Operator | | |
| platform.plans.manage | subscription plans and pricing | 8.4.1, 13.5 | "authorized AfroLandTech administrators" | | |
| platform.sms.allocate | SMS credit allocation / top-up | 12.5, 16.1 | Platform Operator | Y (never implies export) | |
| platform.sms.adjust | adjustment ± with mandatory reason | 12.5 | "authorized" | | |
| platform.sms.emergency_allowance | set the emergency allowance (central config) | 12.5, D-31 | "authorized AfroLandTech platform administrators" | | |
| platform.sms.providers | SMS gateway, sender IDs | 8.2, 8.4 | — | | |
| platform.devices.control | device block/revoke (any school) | 14.6.3, 16.1, 16.2 | Platform Operator | Y | |
| platform.devices.lookup_name | audited name lookup from opaque reference | 14.6.1 | — | | |
| platform.support.access | support access to a school's data | 8.4, 16.1, 16.2 | Platform Operator | Y | |
| platform.location.verify | "verify school location" / location verifier permission | 8.8.2, 8.4.1 | Platform Operator | | Y |
| platform.directory.moderate | directory moderation; publish profile fields | 15.6, 16.1.1 | Platform Operator | | |
| platform.public.content_edit | "public content editor" | 15.5, 16.1.1 | Platform Operator | | |
| platform.governance.users_manage | create governance users; assign scope; Ministry accounts only with authorization reference (D-70) | 8.2, 8.6.1, 8.6.4 | Platform Administrators (29.C PA=O) | | |
| platform.governance.report_definitions | report definitions and calendars | 8.6.2, 22.1 | AfroLandTech | | |
| platform.governance.grant_records | grant identifiable-record access (D-58) | 8.6.6 | "authorized AfroLandTech platform role" (unnamed: N37) | Y | Y |
| platform.learner_identity.manage | "manage learner identity" | 10.2.2 G | Learner Identity Reviewer | | Y |
| platform.learner_identity.review | review possible duplicates | 16.1.1, 12.6 | Learner Identity Reviewer | | |
| platform.billing.verify | "finance verification permission"; confirm payment received | 8.4.1, 13.11 | Finance & Billing Officer | Y | Y (above amount) |
| platform.billing.allocate | allocation | 13.11 | Finance & Billing Officer | Y | |
| platform.billing.reconcile | reconciliation | 13.11 | Finance & Billing Officer | Y | |
| platform.billing.refund | refunds, reversals | 13.11 | Finance & Billing Officer | Y | Y |
| platform.billing.adjust | controlled credits/adjustments | 13.6, 13.12 | — ("approved and audited") | | (approved) |
| platform.billing.rates | AfroLandTech exchange rates; per-student rate entry | 13.5, 13.6 | "authorized AfroLandTech finance user" | | |
| platform.billing.report | reporting | 13.11 | Finance & Billing Officer | | |
| platform.backup.manage | backup/restore orchestration | 8.2, 19 | — | | |
| platform.maps.release | map data releases | 22.1, D-62 | AfroLandTech only | | |
| platform.learning.allocation | live-service config, storage quotas | 8.2, 10.11.11 | — | | |
| platform.audit.view | platform audit view | 8.2 | — (not specified → SN-11) | | |
| platform.statistics.publish | "publishes after Ministry-level approval" | 8.4.1 | Platform | | |

All Domain 1 roles are MFA (D-61 "AfroLandTech platform staff").

### 3.2 Governance domain (Domain 2)

| Permission | Named in DOC as | § | Holders (DOC) | Scope |
|---|---|---|---|---|
| governance.report.prepare | "prepare report" | 8.6.3 | School officers (29.C SA, RG, FO, OS = O) | school |
| governance.report.submit | submit (Principal, or delegated "on behalf of") | 8.6.3, 29.C | Principal | school |
| governance.report.respond | respond to returns/clarifications | 8.6.1 | Principal | school |
| governance.review.claim / return / clarify / validate | reviewer actions | 8.6.3 | DEO, County Education Officer, Ministry | assigned level |
| governance.review.approve / reject | "reviewer with approval authority" | 8.6.3 | per level | assigned level |
| governance.consolidate.submit | consolidate and submit upward | 8.6.1 | DEO → County; County → Ministry | district/county |
| governance.dashboard.view | dashboards, comparisons, compliance | 8.6.1, 17.1 | all four | own scope |
| governance.statistics.approve_publication | approve statistics for the public website | 8.6.1, 15.5 | Ministry-level | national |
| governance.communicate | communicate with assigned Principals/DEOs | 8.6.1 | DEO, County Education Officer | scope |
| governance.map.view | governance maps within scope | 8.8.1 | all four | scope |
| governance.inspection.record | inspection visits and findings | 11.13 | DEO, County Education Officer (within scope) | scope (N23) |
| governance.records.read_under_grant | identifiable records under a D-58 grant | 8.6.6 | grant recipient only | grant scope + category + expiry |
| governance.scope.acting | temporary acting scope (end date mandatory) | 8.6.4, 16.4 | next-level officer | as granted |

Any wider scope "needs a separate, explicitly granted permission" (§8.6.4). All governance officers are MFA (D-61).

### 3.3 School domain (Domain 3)
Roles are school-configurable. Baseline roles in §16.1 are **templates**, and new roles start empty (§16.2). The table lists permissions; "Holders" are the document's stated defaults. Under the 29.C codes, O = owns/performs, A = approves, V = views within scope, I = initiates/requests.

| Permission | Named in DOC as | § | Holders (DOC) | Seg / MC / Scope |
|---|---|---|---|---|
| school.users.manage, school.roles.manage | Roles & Permissions; Admin Management | 10.1 | School Administrator | grants audited §16.2 |
| school.config.manage | school configuration, branding, terminology | 8.3, 22 | School Administrator | |
| school.academic.structure_manage | Academic Year & structure | 9.11, 10.3 | School Admin | |
| school.academic.structure_correction_approve (Prompt 15, D15-2) | correction of a locked structure | 9.11.5 | "Authorization" (role unnamed) | MC |
| school.academic.manage_rules | "manage academic rules" (grading formulas, promotion rules) | 10.4.8, 16.2 | — | school approval before activation |
| school.academic.approve_rules | school approval of rule set | 10.4.8 | "authorized school role" | |
| school.sponsor.assign | designate Class Sponsors/Assistants; set assistant grants | 10.3.1 | School Administrator | |
| school.gradesheet.{master,periodic,final}.{view,compile,print,download} | grade-sheet access | 10.3.1, 10.4.4 | Sponsor (all, own class); subject teacher (master, own subjects); assistant (only as granted); Principal/academic admin (school-wide) | permission AND assignment |
| school.grades.enter | grade entry | 10.4.2, 29.C | Teachers (TE=O), own class-subject | assignment |
| school.grades.review | review (where configured) | 10.4.6 | "authorized reviewer" | |
| school.grades.finalize | finalize/lock | 10.4.6 | "authorized role" | |
| school.grades.authorized_correction | "Authorized Correction" | 10.4.9, 16.2 | Principal/VP approve corrections (16.1) | reason mandatory; Seg (P20) |
| school.grades.receive_change_alerts | "receive grade change alerts" | 10.4.9 | "typically the Principal and academic administrators" | |
| school.promotion.approve, school.promotion.override | promotion list approval; override with reason | 10.4.8, 10.4.13 | Principal (16.1; 29.C PR=A, SA=O) | |
| school.graduation.approve | graduation approval | 10.4.10 | Principal (16.1) | |
| school.students.register | registration and identity checks | 10.2.2 C, 16.1 | Registrar | |
| school.students.register_offline | "register students offline" | 14.4.1 | Registrar (16.1 "including offline") | registered, non-blocked device |
| school.students.resolve_offline_duplicates | resolve held registrations | 14.4.3 | "authorized user" | |
| school.admissions.manage | applications, offers | 10.2 | Admissions officer | |
| school.documents.issue / approve / reissue / revoke | document issuance and approval | 10.4.10 | per §10.4.10 table (e.g. transcript Registrar + Principal) | MC (section 5) |
| school.documents.templates_manage | templates, numbering | 10.4.10 | School (8.3) | |
| school.documents.signature_images | signature/seal images | 16.2, 18.2 | — | **Seg** |
| school.documents.portal_credentials | Document Access ID + PIN issue/revoke | 15.4.2, 16.1 | Registrar | |
| school.holds.enable_type | enable hold per document type (+ compliance confirmation) | 10.6.3, 16.2 | "authorized school administrator" | dedicated |
| school.holds.place / review / release / exception | holds | 10.6.3, 16.2 | "authorized school administrators" | dedicated |
| school.transfers.initiate | initiate a transfer | 10.9.7 | Registrar, School Admin | separate |
| school.transfers.record_consent | record consent | 10.9.7 | — | separate |
| school.transfers.approve_packet | approve packet | 10.9.7 | "authorized role" (29.C PR=A) | separate |
| school.transfers.manage_codes | issue, renew, reissue, revoke codes | 10.9.7 | "authorized administrators only" | separate |
| school.transfers.verify_accept | verify/accept incoming | 10.9.7 | Registrar | separate |
| school.finance.* (fees, billing, payments, income, expenditure) | Finance | 10.6, 18.2 | Bursar/Finance (29.C FO=O, PR=A, SA=V) | MFA |
| school.finance.categories_assign | assign/change financial category | 10.6.1 | "authorized finance/admin permission" | approval where configured |
| school.finance.category_view | view financial category | 10.6.1, 18.2 | finance roles + authorized administrators | |
| school.finance.exchange_rates | dated rates | 10.6.2 | "authorized finance role" | |
| school.finance.funds_spend | charge restricted funds | 10.6.5 | "users with fund permissions" | |
| school.finance.fund_transfer | move money out of a restricted fund | 10.6.5 | — | MC |
| school.finance.payment_prepare / payment_approve | expenditure payment authorization | 10.6.4 | preparer ≠ approver above school threshold | MC |
| school.finance.budget_approve | budget approval | 10.6.4 | "authorized role" | |
| school.finance.subscription_expense | D-71 manual expenditure line | 10.6.8 | Bursar | |
| school.subscription.view / initiate | AfroLandTech subscription area | 13.9 | "authorized school users" (29.C PR, SA, FO = I) | never confirm |
| school.payroll.process | payroll processing | 11.8, 16.2 | Payroll Officer | **Seg** |
| school.payroll.configure | "payroll-configuration permission" | 11.8, 16.2 | — | **Seg** |
| school.payroll.reports | payroll reports | 11.8 | — | Seg (separate payroll permission) |
| school.payroll.approve | payroll run approval | 11.8 | "authorized role" | |
| school.payroll.own_payslip | own payslips | 11.8, 10.8 | staff (where enabled) | own record |
| school.hr.manage | HR records | 10.10 | HR Officer | MFA |
| school.hr.disciplinary_view | HR disciplinary records | 10.10 | "designated HR/Principal roles" | restricted; read audited |
| school.sms.send | individual/class SMS | 12.3 | — | |
| school.sms.send_bulk / send_schoolwide | bulk or school-wide SMS | 12.5 | "controlled by permissions" | |
| school.sms.emergency | "Emergency SMS permission" | 12.5, D-31 | — | dedicated (segregated in P07/P18) |
| school.memos.issue / address_all_staff / issue_on_behalf | memo permissions | 10.7.1 | Principal; authorized staff "on behalf of" | |
| school.devices.manage_own_users | own users' devices | 8.4, 14.6.3, 18.3 | School admins "where permitted" | see SN-06 |
| school.export.structured | structured self-service export | 8.4, 9.10.5 | School | read audited |
| school.website.manage / publish | school website content | 15.1, 8.3 | School Admin | |
| school.profile.request_change / location.propose_correction | profile change requests; location correction | 8.5, 8.8.2 | School Admin (29.C SA=I, PR=I) | |
| school.recording.enable / record / download / delete | live-class recordings | 10.11.12 | School admin; session teacher; teachers/admins | EV-03 gate |
| school.learning.* | lessons, materials, assignments | 10.11 | Online Learning Teacher/Student (16.1.1) | assignment |
| school.discipline.* | Discipline | 11.5, 16.2 | Discipline/Guidance Staff | restricted; read audited |
| school.clinic.* | Clinic/Health | 11.6 | Clinic Staff (+ "admin roles": N39) | stricter audit |
| school.welfare.* | Welfare & Safeguarding | 11.12 | "named designated roles only" | strictest; every read audited |
| school.guidance.notes | Career & Guidance | 11.17 | Guidance counsellor | restricted |
| school.transport.*, library.*, hostel.*, inventory.*, feeding.*, procurement.*, alumni.*, idcards.* | extended modules | 11.x | respective officer (16.1, 16.1.1) | role-scoped; procurement MC (11.10) |
| school.audit.view | school audit view incl. support access log and D-58 access | 8.6.6, P12 | — (SN-11) | |

### 3.4 Public domain (Domain 4)
There are no permissions. Access is by possession of a credential or code: verification code, Access ID + PIN + DOB (+ OTP), transfer reference + DOB, onboarding status code (§15.4, §15.7–15.9). See section 6.

### 3.5 Assignment and scope types

| Scope | Applies to | Rule | § |
|---|---|---|---|
| Class-subject assignment (active, by academic year) | subject teacher: grade entry, master sheet, attendance, lessons | permission AND assignment | 10.3.1, 16.2 |
| Class Sponsor (primary; exactly one active per class/year) | all three grade sheets for the class | permission AND assignment; no grade-edit rights for subjects not taught | 10.3.1 |
| Assistant Sponsor | only the individually granted report type × action | default none | 10.3.1 |
| Own linked student(s) | parents | formal link only | 16.2 |
| Own record | students; staff own payslips; drivers own trips | | 16.1, 11.3, 11.8 |
| Named designee | welfare lead; HR disciplinary; clinic | assignment to named users | 11.12, 10.10 |
| Geographic (school / district / county / national) | governance; mandatory server filter on every query, export, map, widget; export header carries scope | | 8.6.4, 16.4 |
| Acting scope | governance vacancy cover | end date mandatory | 8.6.4, 16.4 |
| D-58 grant | identifiable-record read | grantor, recipient, purpose, school + category, start, mandatory expiry, auto-revoke | 8.6.6 |
| Support session | platform staff in one tenant | audited in both logs, visible to the school; duration, read/write and approval not specified (SN-07) | 8.4, 16.2 |

### 3.6 Segregated permissions (never implied by any admin role or template)
- **DOC (§16.2):** payroll processing; payroll configuration; signature/seal images; tenant database export; device revocation.
- **DOC (§16.1):** holding one platform operator permission never implies another (for example SMS allocation does not imply DB export).
- **DOC (§11.8):** the general Finance and School Administrator roles do not include payroll unless explicitly granted.
- **Dedicated (DOC §16.2):** financial holds (enable type, place, review, release, exception); transfer permissions (initiate, consent, approve, codes, verify); Authorized Correction; manage academic rules; Emergency SMS.
- P07 and AUZ-06 also treat holds and transfers as "never in admin templates". That is stricter than the text, which gives holds to "authorized school administrators" (§10.6.3). This is acceptable as least privilege, but templates must say so (SN-06).

---

## 4. D-61 mandatory MFA (§18.5, §16.2, §22.1, §26.0 D-61, §33.6)

### 4.1 The six categories mapped to concrete roles

| D-61 category (DOC) | Concrete roles (§16.1, §16.1.1) | Domain | Notes |
|---|---|---|---|
| 1. AfroLandTech platform staff | Platform Super Administrator, Platform Admin, every Platform Operator permission holder, Finance & Billing Officer, Learner Identity Reviewer | 1 | All Domain 1 accounts |
| 2. Education governance officers | DEO, County Education Officer, Ministry-level; Principal (reporting) | 2 | Acting-scope holders included |
| 3. School administrators, including Principals | School Administrator, Principal, Vice Principal (Academics)? | 3 | VP is not named explicitly → SN-05 |
| 4. Finance users | Bursar / Finance Staff; any custom role holding a `school.finance.*` write permission | 3 | "finance users" is undefined by permission → SN-05 |
| 5. Payroll users | Payroll Officer; holders of `school.payroll.*` | 3 | |
| 6. HR users | HR Officer; holders of `school.hr.*`, `school.hr.disciplinary_view` | 3 | |

**IMPL-REC (P06/P07):** a permission-level `requires_mfa` flag. A user is a D-61 user if **any** held role contains a flagged permission. This catches custom roles. Removing the flag is a platform-only configuration change that cannot be made for these categories (§22.1).

### 4.2 Enforcement points

| Point | Rule | § |
|---|---|---|
| Login | Server refuses access until a second factor is enrolled and verified; "enforcement on every login" | 18.5, 26.0 D-61 |
| Every request | MFA gate middleware before any non-enrolment route (step 3 in section 2.2) | 18.5 |
| Role grant | Granting a flagged permission to an existing user forces enrolment at the next request | IMPL-REC |
| Domain switch | Verified state required in the target domain | IMPL-REC |
| Sensitive actions | Re-authentication (the document does not list which actions → SN-08) | 18.5 |
| Remember-device | Not allowed for D-61 roles ("every login") | 26.0 D-61; P06 |
| School/user opt-out | Impossible: "neither the user nor a school can switch it off" | 18.5, 22.1 |

### 4.3 Factors and recovery

| Item | DOC | IMPL-REC / gaps |
|---|---|---|
| Primary | TOTP authenticator app | Secret encrypted at rest (§18.5) |
| Fallback | SMS one-time code "where a smartphone is not available" | Via the Notification Engine. Who pays the credits, and what happens at zero school credits, is N29. Governance SMS is on the platform allocation (§12.6). |
| Recovery | Recovery codes issued once | Store hashed, single use. Count: not specified, configuration value, AfroLandTech to set (P06's "10" is an IMPL-REC default). |
| Reset | Only by an authorized administrator other than the user; audited | Who may reset whom across domains (school admin resets a Principal? platform resets school admin?) is not specified → SN-09. Require a reason. Notify the user. |
| Self-service disable | Not allowed | — |

### 4.4 Optional
MFA is optional for teachers "and other roles" (§18.5): Teacher, Class Sponsor, Registrar, Librarian, Transport, Clinic, Welfare, Discipline, students and parents. The parent portal phone OTP (P29) is not MFA.

**Ambiguities:**
- Registrar (issues documents, portal credentials, identity data) and Clinic/Welfare staff (highest-sensitivity data) are not D-61 categories. Recommend AfroLandTech consider adding them → SN-05.
- Delegated report preparers in the governance domain → SN-01.

### 4.5 Tests (P06 AC1/AC2, §33.6)
For each of the six categories:
- access refused before enrolment
- enrolment works
- challenge works
- a recovery code works once
- an admin reset by another user is audited
- self-reset is refused
- remember-device is ignored

Also: a teacher's optional MFA can be skipped.

---

## 5. D-60 maker-checker (§18.5, D-60) and other two-person rules

### 5.1 Common rule (applies to every row)
- **DOC:** "the preparer can never be the approver" (§10.6.4); "requester plus a different approver" (§19.1); "the requester cannot be one of the approvers" (§9.10.8); "the person who captured a location cannot verify it" (§8.8.2).
- **IMPL-REC (P07 `ApprovalRequest`):**
  - approver ≠ requester, compared by person identity across domains and linked accounts
  - the approver holds the approver permission at approval time
  - the approver is MFA-verified and re-authenticated
  - the request is bound to a hash of the exact payload, so any change invalidates the approval
  - the request expires (TTL not specified: configuration value, AfroLandTech to set)
  - both actions are audited
  - a self-approval attempt is a security event
- **Unset threshold:** where the document says "above a threshold" and none is configured, the safe default is that **every** case requires two people (fail closed).

### 5.2 The ten D-60 items (§18.5 text)

| # | Operation | Detail (DOC) | Owning prompt | Prompt really implements it? | Test in owning prompt? |
|---|---|---|---|---|---|
| 1 | Tenant deletion | Super Admin + holder of "approve tenant deletion"; requester is neither (§9.10.8, D-21) | 13 | Yes (task 10) | Yes. Gap: the request is "raised by the system" on the scheduled date, so who is the requester? → SN-10 |
| 2 | Manual tenant export | requester + different approver; scheduled/pre-deletion exports automatic (D-45); raw export also two-person (D-47) | 13 (pipeline 11) | Yes (task 9) | Yes |
| 3 | Learner identity merge/correction | "manage learner identity" + second approver; on school request; evidence + reason (§10.2.2 G) | 16 | Yes (task 3) | Yes. Gap: is **unmerge** also two-person? Not stated → SN-10 |
| 4 | Subscription refunds, reversals and manual payment verification above a threshold | §13.11: refunds/reversals maker-checker (no threshold stated there); manual verification needs a second approver above a configured amount | 26 | Yes (tasks 4, 6) | **Partial:** tests cover verification above threshold only; **no refund/reversal self-approval test** → add to P26 §12 |
| 5 | Restricted-fund transfers | reason + maker-checker (§10.6.5) | 24 | Yes | Yes |
| 6 | School payments above a threshold | preparer ≠ approver above the school threshold (§10.6.4) | 24 | Yes (procurement payments) | Yes. Gaps: (a) P23 student-payment **reversal** "maker-checker above the threshold set in Prompt 24" is a forward dependency (P23 precedes P24) and is not a D-60 item; (b) payroll payments and the D-71 line "follow normal expenditure approval rules" but P25/P24 have no requester≠approver test; (c) §11.10 says "Maker-checker on approvals **and** payments" for Procurement, but P24/P35 test payments only. F7 (Figure 11 shows maker-checker for all expenditure) |
| 7 | Transcript, diploma and transfer-certificate issuance and reissue | §10.4.10 table: transcript Registrar + Principal; diploma Principal + signatories; TC Registrar + Principal; corrections/reissues of transcripts, diplomas, certificates, TCs are maker-checker | 27 (TC called from 28) | Yes (task 4) | **Partial:** P27 test is "Maker-checker for transcripts" only → add diploma, TC and reissue tests. Conflict: §10.4.10 also says a school "**may** require a second approval for transcripts and diplomas" (optional) vs D-60 (mandatory) → SN-12. N43 (29.C SA=O) |
| 8 | Location verification | capturer cannot verify; "verify school location" (§8.8.2) | 14 | Yes | Yes |
| 9 | Grants of identifiable-record access to governance users | D-58 grant (§8.6.6) | 34 | Yes ("Maker-checker (D-60)", task 7) | **No self-approval test** in P34 §12 → add |
| 10 | Changes to locked academic structures | §9.11.5 workflow | 15 | Yes | Yes |

**Same workflow by reference (DOC):**

| Operation | Source | Owning prompt | Status |
|---|---|---|---|
| Formula changes after results exist | §10.4.3 | P20 ("structure-correction-style") | No requester≠approver test → add |
| Corrections of approved promotion outcomes | §10.4.8, §10.4.13 | P22 | Test "locked outcomes immutable except through correction", but no requester≠approver assertion → add |

**P38** (AC2) re-verifies all ten. P38 is a backstop and does not replace the owning-prompt tests (rule: "Write tests with the code").

### 5.3 Other two-person or approval rules in the document (not in the D-60 list)

| Operation | Rule (DOC) | § | Prompt |
|---|---|---|---|
| Permanent deletion approval content | approval screen shows lifecycle, exports, backup, classification | 9.10.8 | 13 |
| Raw DB export to a school at offboarding | written request + two-person approval + contract (EV-16) | 19.1, D-47 | 13 (disabled until EV-16) |
| Reactivation after final warning | platform approval + settlement of cause | 9.10.6, D-23 | 13 |
| Non-default retention | Super Admin approval, written agreement | D-25 | 13 |
| Over-budget commitment | blocked or second approval (school setting) | 10.6.4 | 24 |
| Financial category change | approval where the school configures it | 10.6.1 | 23 |
| Grade correction | approval "where required" (school setting) | 10.4.6, 10.4.9 | 20 |
| Billing corrections/adjustments | "controlled, approved and audited" | 13.6, 13.12 | 26 |
| Unallocated funds allocation/refund | under §13.11 controls | 13.7 | 26 |
| Packet approval before release | authorized staff review | 10.9.1–10.9.2 | 28 |
| Ministry account creation | written authorization reference (D-70) | 8.6.1 | 10/34 |
| Statistics publication | Ministry-level approval, then platform publishes | 8.4.1, 15.5 | 34 |
| Profile publication | school chooses, AfroLandTech moderates | 15.6 | 33 |
| Recording shared outside class | administrator approval | 10.11.12 | 32 |
| Payroll run | review → approval by authorized role (different person not stated) | 11.8 | 25 → SN-13 |
| Memo | approval where the school requires it | 10.7.1 | 29 |

### 5.4 Test pattern (every row)
1. The requester tries to approve their own request → 403 plus a security event.
2. A user without the approver permission tries to approve → 403.
3. A different, authorized, MFA-verified user approves → success, with both actions audited.
4. The payload is changed after approval → the approval is invalid.
5. Threshold rows: an amount at, below and above the threshold, plus an unset threshold, which must require two people.

---

## 6. Public endpoint protections (§15.4.3, §15.7, §15.8, §15.9, §18.1, §18.5, §18.6)

### 6.1 Baseline for every public endpoint (DOC)
- reveal minimal data
- high-entropy codes stored only as hashes
- rate limiting with increasing delays and temporary lockout
- bot challenge after repeated failures, "presented to the person, never solved by automation" (§15.8)
- identical failure messages
- enumeration monitoring feeding platform security monitoring
- no searching or browsing of students (§18.6)
- HTTPS
- no personal data in URLs; short, single-purpose sessions (§15.4.3)
- schools may tighten but never weaken the minimum parameters (§22)

**Numeric limits:** the document gives **none** for rate limits, delay curves, lockout thresholds or durations, or credential lifetimes. All are **configuration values, AfroLandTech to set** (platform-standard per §22, §22.1). Engineers must read them from configuration and must not hardcode them.

**Hashing (IMPL-REC, ADR 0018):**
- HMAC-SHA256 with a server-held pepper for lookup codes (verification codes, transfer codes and references, onboarding status codes).
- password-hash (argon2id/bcrypt) for PINs.
- constant-time comparison.
- the pepper is held in secrets (section 7).

### 6.2 Endpoint table

| Endpoint | Inputs (DOC) | Code entropy / storage (DOC) | Rate-limit keys (DOC) | Lockout / delay / bot | Disclosure on success (DOC) | Owner | Key tests |
|---|---|---|---|---|---|---|---|
| School-site document verification `/verify` (host → tenant) | document number + verification code, or QR | code random, ≥ 16 chars, unambiguous alphabet, never derived; doc number alone verifies nothing; registry stores code (hash: IMPL-REC) | per IP and per Access ID/code (§15.4.3) | increasing delays, temporary lockout, bot challenge after repeated failures | status (Valid/Superseded/Revoked/Not found), type, number, issue date, school, name (optionally masked by school setting) | 27 | brute force → delay/lockout/challenge; identical failures; no download offered |
| Central document verification | QR, or document number + code | index holds hash of code and hash of doc number, type, date, school, status, masked name only (D-51) | per IP and per code (§15.8) | same + identical messages | status, type, number, date, school, masked name; "newer version exists"; offboarded school stated (D-26); never grades/DOB/guardian/document | 27 | index schema = allowed columns only; minimal output |
| Document portal sign-in | Access ID + PIN + DOB (+ SMS OTP if enabled) | Access ID and PIN random, server-generated, stored only as hash; length not specified: configuration value, AfroLandTech to set; PIN never in the same SMS as the Access ID (D-43) | per IP and per Access ID | delays, lockout, bot challenge; "never reveal which field was wrong" | list of eligible issued documents; download stored PDF, stamped; logged; use counted; validity period and max uses school-configured | 27 | all factors required; use limit; expiry; revoke; PIN never in any SMS payload |
| Public transfer status | transfer reference + learner DOB (or the transfer code: N44, F3) | reference entropy not specified (N28): configuration value; hash in central index | DOC: "same protections" (§18.6) | delays, lockout, bot | status only + sending school + receiving school where known + last update date (D-57) | 28 | status only; no enumeration; where DOB is checked (N15) |
| Transfer Verification Service (authenticated school user, cross-tenant) | transfer code + student DOB | random, high-entropy, check character, never derived; 30 days; hash in central index; completed/expired/revoked never reusable | per receiving school and per user (§10.9.5) | lockout after repeated failures | packet preview only if valid + consent; otherwise "consent pending" | 28 | single packet row read (spy); audit in both schools + platform (N7) |
| Onboarding application submit | application form | — | "rate-limited and protected against automated submission" (§15.7) | bot protection | reference number + secure status code | 33 | never creates a tenant |
| Onboarding status check | reference + status code | status code "secure" (entropy not specified: configuration value), hash | DOC §18.5/§18.6 | delays, lockout, bot | status only (Received … Declined) | 33 | identical failures |
| Login (all domains) | credentials (+ school identification, N30) | passwords hashed | DOC §18.5 | lockout/alerting on repeated failures (§18.3); values not specified: configuration | none on failure; enumeration-safe | 06 | lockout, enumeration-safe |
| Password reset | identifier | token single-use (P06 IMPL-REC) | DOC §18.5 | — | identical response whether or not the account exists (IMPL-REC; consistent with §18.6 intent) | 06 | expiry, single use |
| MFA challenge / SMS OTP send | code | — | IMPL-REC: per account and per IP; SMS send throttled (cost: N29) | lockout | — | 06/18 | OTP send flood blocked |
| School-site admissions online application and contact form | form | — | **not explicitly covered** by §15.7 (onboarding only); §18.5 "all public endpoints" → **SN-14** | IMPL-REC: same as onboarding | — | 33 | add to P33 tests |
| Provider webhooks (SMS DLR, Mobile Money, Jitsi) | signed payload | — | per source | signature + replay protection (P18/26/32 IMPL-REC; §18.1 edge rate limiting) | — | 18/26/32/40 | forged and replayed webhooks rejected |
| Public map GeoJSON | bbox, filters | — | IMPL-REC | — | approved schools/fields only (§8.8.1); disabled until EV-12 | 14/33 | payload fields per role |
| Tile service | tiles | — | §18.8 | — | base map only | 14 | no DB reachability |

### 6.3 Other public-service rules
- **Identical errors:** one message and one HTTP status for every failure class (wrong code, wrong DOB, expired, revoked, locked). Responses must also be timing-safe.
- **Enumeration monitoring (§15.4.3, §18.5):** many distinct codes from one source raises an alert to platform security monitoring (P38).
- **Verifier privacy (§15.8):** verification history keeps time, outcome and a coarse source only, with no verifier personal data. Per-IP rate limiting needs the IP transiently. IMPL-REC: keep the IP only in the short-TTL rate-limiter store, as a keyed hash; §14.6.1 says IPs appear only in security logs → **SN-15**.
- **Lockout DoS:** per-Access-ID lockout lets a third party lock out a graduate. The document accepts lockout; recommend time-bounded lockout plus school-side unlock (configuration) → SN-15.
- **QR codes:** a QR "linking to the school's verification page" (§10.4.10) is an HTTP GET. If the code goes in the query string, it lands in server logs and Referer headers. P27 says "use POST". IMPL-REC: put the code in the URL fragment (never sent to the server) and have the page POST it. After cancellation the QR must still resolve (D-22 vs D-26: N16).
- **Suspended or cancelled schools:** public verification continues (§13.5, D-26) through the central index. School sites go offline at Cancelled (D-22).

---

## 7. Encryption, key management, secrets, sessions, files, offline data

### 7.1 Encryption (§18.5, §19, §19.1)

| Item | Requirement (DOC) | Implementation note (IMPL-REC unless stated) | Prompt |
|---|---|---|---|
| Transport | TLS for all traffic | HSTS in production; tile service behind Nginx HTTPS (§8.8.3) | 43, 38 |
| Backups | encrypted before leaving the VPS; separate provider/location | restic/borg (P11 ADR 0012) | 11, 39 |
| Tenant exports | encrypted at rest, checksummed, single-use short-lived links | — | 13 |
| DB volumes/backups at rest | "encryption at rest for database volumes/backups" | disk/LUKS or MySQL keyring; ADR in P38 if Hostinger lacks disk encryption | 38, 43 |
| Sensitive fields | identity documents, payment details, MFA secrets (DOC) | plus tenant DB passwords (§9.3 "never exposed"), supplier bank details (§10.6.4), provider credentials: Laravel encrypted casts | 04, 05, 06, 24, 38 |
| Codes and credentials | stored only as hashes (§15.4.3, §18.6, §9.2) | section 6 | 27, 28, 33 |

### 7.2 Key management (§18.5)
- **DOC:**
  - Application and backup encryption keys are stored **outside the code repository and outside backups**.
  - They are rotated **on a schedule** and **on staff departure**.
  - Access is limited to **named AfroLandTech roles**; the Platform Super Administrator handles key management (§16.1.1).
- **Not specified:** the rotation interval and the named key custodians. Both are configuration/organisational values for AfroLandTech to set.
- **Key inventory (P38 runbook):** APP_KEY (+ previous keys), backup repository keys, code-hash pepper(s), VAPID, Jitsi JWT secret, provider API secrets, tenant DB credentials.
- **Restore dependency:** because keys are outside backups, a restore needs the separately held key. P39 must drill key recovery as part of the RTO (§19.3).
- **Rotation of the code pepper invalidates all stored code hashes.** IMPL-REC: version the pepper and keep old versions for lookup only.

### 7.3 Secrets
- `.env` and secret files are never committed and never read by agents (governance rule 10).
- Use Docker secrets in production.
- Gitleaks runs pre-commit and in CI (R-15).
- No credentials in code (§9.3), logs, audit payloads or URLs (§24, §18.5).

### 7.4 Sessions (§18.3, §18.5)

| Control | DOC | Value |
|---|---|---|
| Cookies | secure, HTTP-only | SameSite (IMPL-REC: Lax) |
| Idle and absolute timeouts | required; shorter for privileged roles | Not specified: configuration value, AfroLandTech to set. P06's 30 min/12 h and 15 min/8 h are IMPL-REC defaults pending AfroLandTech (SN-16) |
| Re-authentication | for sensitive actions | Window not specified (P06 10 min = IMPL-REC); action list not specified (SN-08) |
| Log out other sessions | required | — |
| Device visibility | staff/admin at minimum | — |
| Tenant binding | IMPL-REC: session bound to tenant and domain; rejected elsewhere | P06 AC5 |
| Offline session | "survives offline periods without exposing credentials in local storage" (§14.1) | ADR 0019 |
| Public portal session | short and single-purpose (§15.4.3) | — |

### 7.5 File access (§10.11.4, §10.4.10, §18.3, §19.1)
- **No binary data in MySQL.** The FileStore keeps tenant-prefixed paths (P04).
- **Downloads:** short-lived signed URLs only, issued **after** a server-side permission check. URLs are bound to the tenant and user (IMPL-REC). No public URLs (§10.11.4). P04's "5 minutes" is an IMPL-REC default; the document says only "short-lived".
- **Uploads:** extension + content-type + size limit (school-configurable within platform maximums), filename sanitisation, malware scan, quarantine on failure (§10.11.4; ClamAV IR-04).
- **Signature and seal images:** used only inside document generation, never downloadable alone (§10.4.10, §18.2).
- **Issued PDFs:** immutable with SHA-256 (§10.4.10).
- **Tenant export downloads:** single-use, short-lived, authorized platform users only (§19.1).
- **Minors' photographs:** restricted roles, tenant-scoped (§11.7). ID card QR encodes only the student ID number.
- **Every download is a sensitive read** and is audited (§18.5) — see section 8.

### 7.6 Offline device data (§14.3–§14.4.4, §14.7, §18.3)
- Personal data captured offline, including minors' photos, is held **only** in protected local storage, **encrypted by the application**, never in plain browser storage. It is removed once the server confirms acceptance (§14.4.4, §18.3).
- No credentials in local storage (§14.1).
- Caches are cleared on sign-out and on device revoke; cached learning material is cleared on sign-out/revoke (§14.7).
- A Blocked/Revoked device is told to clear data at next contact, and its pending records are refused and logged (§14.4.4, §14.6.3).
- The prerequisite cache respects assignment and sponsor scope (§10.3.1, §14.3.1).
- **Never offline:** finance and subscription payments, document issuance, identity matching and Learner ID creation, promotion finalization, report submission, feature administration (§14.7, §14.2).
- The device registry holds no IMEI, serial, phone number, contacts or precise location (§14.6.1). Records are anonymized after 12 months (D-41).
- The offline roster index (names, DOB, guardian phones) on a device is a minimisation concern (N40).
- IMPL-REC: WebCrypto AES-GCM with a per-session/device key (P30 ADR 0019). Key derivation is not specified in the document.

---

## 8. Audit

**Owning databases:**
- **Platform audit** = CDB `audit_events` (§8.2 "Platform-Level Audit"; F9).
- **School audit** = SDB `audit_events` (§18.2).

Both are append-only (§33.2). **"Both"** means a row is written to each.

### 8.1 Audit of sensitive reads (§18.5 table row, listed exactly)

| Sensitive read (DOC) | Owner DB | Also | § | Prompt |
|---|---|---|---|---|
| Views of welfare records (every read) | School | — | 18.5, 11.12 | 36 |
| Views of discipline records | School | — | 18.5, 11.5 | 36 |
| Views of clinic records ("stricter audit logging") | School | — | 18.5, 11.6 | 36 |
| Views of payroll records | School | platform audit if AfroLandTech support access (§11.8) | 18.5, 11.8 | 25 |
| Views of HR disciplinary records (every read) | School | — | 18.5, 10.10 | 25 |
| All exports and downloads | School (school exports, PDFs, portal downloads, recordings, materials); Platform (tenant DB exports, platform reports, governance exports) | export headers carry scope (§16.4) | 18.5, 17.4, 19.1 | 04 (logger), each module |
| Governance access under grants (D-58) | Platform | School: "visible to the school" (§8.6.6) | 18.5, 8.6.6 | 34 |
| Administrative actions | Platform or School by domain | — | 18.5 | all |

### 8.2 Other events the document requires to be audited

| Event | Owner DB | § |
|---|---|---|
| Cross-tenant / support access to school data | Both; visible to school | 8.4, 16.2, 18.1 |
| Permission grant/revoke; role changes | School or Platform | 16.2, 18.2, 24 |
| Domain switch (Principal) | Both (IMPL-REC; DOC says "audit log") | 16.3 |
| Tenant offboarding, deletion (immutable deletion audit + verification) | Platform | 9.10.7, 9.10.8, 18.1 |
| Tenant DB export: request, approval, every download, expiry deletion | Platform | 19.1 |
| Registry create/edit/deactivate (counties, districts, schools) | Platform | 8.5 |
| Redistricting assignments | Platform | 8.5 (D-39) |
| Profile name corrections | Platform | 8.5 |
| Governance assignments and acting scope | Platform | 8.6.4 |
| Report workflow transitions (user, role, scope, time, comment) | Platform | 8.6.3 |
| Feature activation/deactivation, overrides, history | Platform | 8.7, 29.A.1 |
| Location capture/verify/reject history | Platform | 8.8.2 |
| Learner identity: service calls, review, merge, unmerge, corrections | Platform | 9.2.1, 10.2.2 G |
| Four cross-tenant services, per job | Platform (+ both schools for transfers) | 9.2.1 |
| Transfer: code generation, consent record/withdrawal, every verification attempt, packet access, renew, reissue, revoke, completion | Both schools + platform (N7 for unknown codes) | 10.9.5, 10.9.7 |
| Device block/revoke (+ school device view); name lookup | Platform (+ school view) | 14.6.1, 14.6.3 |
| SMS credit allocations, adjustments, emergency use | Platform ledger + audit | 12.5, D-31 |
| Subscription: initiation, verification, allocation, adjustment, reversal, refund | Platform | 13.11 |
| Billing snapshot corrections/adjustments | Platform | 13.6 |
| Statistics publication; profile publication/unpublish | Platform | 15.10 |
| Grade changes (append-only) and parent notification deliveries | School | 10.4.9, 18.2 |
| Offline grade discards | School (linked to grade audit) | 14.3.4 |
| Grading/promotion rule changes; overrides; approvals | School | 10.4.8, 10.4.13 |
| Structure correction requests/approvals | School | 9.11.5 |
| Sponsor and assistant views, compiles, prints, downloads | School | 10.3.1 |
| Sponsor assignment and permission history | School | 10.3.1 |
| Financial category assignment/changes | School | 10.6.1 |
| Exchange rates entered | School | 10.6.2 |
| Hold policy, place, review, release, exception | School | 10.6.3, 18.2 |
| Budget, approval, commitment, payment actions | School | 10.6.4 |
| D-71 entry reversal | School | 10.6.8 |
| Payroll rule and individual deduction changes | School | 11.8 |
| Memo withdraw (original retained) | School | 10.7.1 |
| Document issue, approval, supersede, revoke; portal downloads | School | 10.4.10, 15.4.2 |
| Offline duplicate review decisions | School | 14.4.3 |
| Recording session creation, joins, recordings, downloads, deletions | School | 10.11.12, 18.7 |
| Learning material deletion | School | 10.11.4 |
| Graduation overrides; promotion approvals | School | 10.4.10, 10.4.13 |
| Login history, failed logins | Security log (Platform/School by identity store) | 18.3 |
| Signature images used only in rendering | School | 10.4.10 |

### 8.3 Audit rules
- **Fields (IMPL-REC per P04):** actor, domain, tenant, action, subject, before/after with redaction, reason, request ID, IP hash, `sensitive_read` flag.
- **Retention:** not defined (N27; §14.6.3 refers to "audit-log retention").
- Audit entries are Category 2-like and are never deleted while EV-01 is open (IMPL-REC).
- Who may **read** audit logs is not specified → SN-11.
- **IMPL-REC:** if the audit write fails for a sensitive read, deny the read (fail closed).

---

## 9. Conflicts and gaps

### 9.1 Existing N-items that affect security (for the lead's log)
- **N2:** single Suspended status vs D-22/D-27/§13.5 exceptions. Lifecycle gate in section 2.2, step 7.
- **N5:** "only cross-tenant read path" vs four services; also D-58 grant reads and support access.
- **N7:** attempts with an unknown code cannot be logged at a sending school.
- **N14:** guardian fields used for matching but not held centrally. P16 says the service reads "only the registry plus calling tenant", so guardian matching cannot work as written.
- **N15:** DOB check for public transfer status.
- **N16:** QR resolution after cancellation.
- **N17:** full vs masked name on school vs central verification.
- **N21/N22:** 29.C payroll and welfare holders vs §11.8/§11.12.
- **N23:** inspection is a cross-tenant write.
- **N27:** audit retention.
- **N28:** transfer code and reference entropy.
- **N29:** SMS credits for MFA/OTP/reset.
- **N30:** identity linkage and tenant identification at login.
- **N37:** grant approver role unnamed.
- **N39:** clinic "admin roles".
- **N40:** offline roster index.
- **N43:** document issuance holders vs maker-checker.
- **N44 / F3:** transfer status inputs.
- **F7:** Figure 11 maker-checker for all expenditure.

### 9.2 New items from this plan

| ID | Issue | § | Options | Proposed safe default |
|---|---|---|---|---|
| SN-01 | Delegated school officers with "prepare report" (29.C SA/RG/FO/OS = O) need governance-domain access, but §16.3 allows multi-domain only for the Principal | 8.6.3, 16.3, 29.C | (a) preparation happens inside the school domain, and only submission is in governance; (b) delegated officers get governance accounts | (a): prepare in Domain 3; Principal submits in Domain 2 |
| SN-02 | Governance modules are class C, "per school" activation (§29.B), but governance users span many schools; how feature state applies is undefined | 8.7.3, 29.A.2, 29.B | activate per school (affects which schools' data feeds) vs platform-wide | Platform-wide gate for the governance module plus per-school participation flag; deny if unset |
| SN-03 | P07 task 7 stubs `featureAllows()` as "return true" until P08: fail-open | 8.7.3 | stub true / stub false / merge 07+08 | stub returns **false** except a test-only allow-list; amend P07 |
| SN-04 | P05 allows "exactly four" cross-tenant connections, but the document also needs: audited support access (§8.4), D-58 grant reads (§8.6.6), device name lookup (§14.6.1), tenant export/backup/provisioning/migration (§19.1), inspection (N23) | 9.2.1, 8.4, 8.6.6, 14.6.1 | extend the registry with "platform operations" class vs refuse | Registry: 4 normal-operation services + an explicit, audited "platform operation" class (support, export, backup, migrate, provision, D-58 read, name lookup). AfroLandTech to confirm D-58 reads and name lookup |
| SN-05 | D-61 category edges: Vice Principal (Academics), Registrar, custom roles with finance/HR permissions, Clinic/Welfare leads (highest sensitivity) not named | 18.5, 16.1 | strict reading vs permission-based flag | Permission-based `requires_mfa`; VP treated as school administrator; ask whether Registrar and Welfare/Clinic should be added |
| SN-06 | Device revocation is "segregated, never implied by general administrator roles" (§16.2), yet "school administrators manage their own users' devices" (§14.6.3, §8.4 "where permitted") | 16.2, 14.6.3, 8.4 | admin template includes own-user device control vs explicit grant | Not in template; explicit grant (`school.devices.manage_own_users`) |
| SN-07 | Support access: duration, read vs write, approval, school consent, and whether it may reach welfare/clinic/HR disciplinary ("named designated roles only", §11.12) are unspecified | 8.4, 16.2, 11.12, 18.1 | — | Time-limited, reason mandatory, read-only by default, write needs a second platform approver; welfare/clinic/HR-disciplinary excluded unless AfroLandTech decides otherwise |
| SN-08 | "Re-authentication for sensitive actions": no list | 18.5 | — | All D-60 approvals, exports, MFA resets, role grants, deletion, key operations, emergency SMS, payment verification |
| SN-09 | MFA reset authority across domains (who resets a Principal, school admin, Super Admin) | 18.5 | — | School admin resets own school users (not self); platform resets school admins and governance users; Super Admin resets platform staff; Super Admin reset needs a second Super Admin |
| SN-10 | Requester identity for system-raised deletion (§9.10.8) and whether unmerge (§10.2.2 G) is two-person | 9.10.8, 10.2.2 G | — | Deletion: the user who confirms the scheduled request is the requester and is excluded as an approver (3 distinct people). Unmerge: two-person |
| SN-11 | Who may view platform and school audit logs (and the support/D-58 access history) is unspecified; audit retention N27 | 8.2, 8.6.6, 16.2 | — | Platform: Super Admin + an explicit `platform.audit.view`; School: School Administrator + Principal; school always sees support and grant access to its own data |
| SN-12 | §10.4.10 "a school **may** require a second approval for transcripts and diplomas" vs D-60 mandatory maker-checker for transcript/diploma/TC issuance and reissue | 10.4.10, 18.5 | optional vs mandatory | Mandatory (D-60 is the confirmed decision); P27 "configurable second approval" must not be able to switch it off |
| SN-13 | Payroll run approval and D-71 line: "authorized role"/"normal expenditure rules"; is a different person required? | 11.8, 10.6.4, 10.6.8 | — | Treat payroll payment as an expenditure payment: maker-checker above the school threshold; add tests to P25/P24 |
| SN-14 | School-site admissions online application and contact form are public endpoints not named in §15.7/§18.6 | 15.2, 15.3, 18.5 | — | Apply the onboarding-form protections (rate limit, bot protection) in P33 |
| SN-15 | Per-IP rate limiting and enumeration monitoring need source data, but §15.8 forbids storing verifier personal data and §14.6.1 limits IPs to security logs; per-Access-ID lockout enables DoS of graduates | 15.4.3, 15.8, 14.6.1 | — | Keyed-hash IP in a short-TTL limiter store only; time-bounded lockout with school-side unlock |
| SN-16 | No numeric values anywhere for: session idle/absolute timeouts, re-auth window, lockout thresholds and durations, delay curve, password length, reset token lifetime, recovery code count, signed URL lifetime, approval request TTL, Access ID/PIN length, status-code entropy. P04/P06 contain invented defaults (5 min, 10 chars, 30 min, 10 codes, 15 min, 30 min/12 h, 15 min/8 h, 10 min) | 18.3, 18.5, 15.4.3, 22 | — | Keep them as clearly labelled IMPL-REC configuration defaults in ADRs, flagged for AfroLandTech to confirm; do not cite them as requirements |
| SN-17 | P23 task 5 makes student-payment reversals "maker-checker above the threshold set in Prompt 24": a forward dependency, and not a D-60 item | 10.6.4, 18.5 | — | P23 defines the threshold setting itself, fail closed (two people) when unset |
| SN-18 | §11.10 "Maker-checker on approvals and payments" (Procurement) vs P24 testing payment maker-checker only | 11.10, 10.6.4 | — | Purchase request approver ≠ requester; add test in P24/P35 |
| SN-19 | Owning-prompt tests missing for D-60 items: P26 refunds/reversals; P27 diploma, TC, reissue; P34 grant self-approval; P20 formula correction; P22 outcome correction | 18.5 | — | Amend those prompts' §12 (proposed patch for the user, P01 task 12) |
| SN-20 | §10.4.10 QR "linking to the school's verification page": a GET carrying the code puts a secret in logs/Referer; P27 requires POST | 10.4.10, 15.4.3 | — | QR carries the code in the URL fragment; page POSTs it; QR target is a central URL so it survives D-22 (see N16) |

### 9.3 Workspace observation
`planning/tool-assessment/docker-reference/docker/secrets/mysql_root_password.txt` is untracked and not git-ignored. It is 1 byte, and it was not read. Recommend adding `docker/secrets/*.txt` (except `*.example`) to `.gitignore` for that reference tree so a real value can never be committed (R-15).
