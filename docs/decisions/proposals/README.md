# Proposed prompt amendments (Prompt 01, task 12)

Status: **approved by AfroLandTech and applied on 2026-11-26** (`docs/decisions/2026-11-26-prompt-01-closure.md`). Applied with:

```bash
git apply docs/decisions/proposals/PROMPT_01_prompt-amendments.patch
```

The patch was checked with `git apply --check` against the prompts at commit 61a16ab. It changes 34 prompt files. Each edit corrects a statement against architecture v1.4 or adds a requirement the prompt omitted; style was not touched. Findings that depend on an open question were **not** amended; they point to `docs/decisions/open-questions.md`.

Reviewers: project-orchestrator (Prompts 00–22 and 23–47), security-engineer (Prompt 07 fail-closed stub). Full findings, including unamended ones: `docs/evidence/PROMPT_01/prompt-review.json`.

## Amendments in the patch

| Prompt | Severity | Change | § |
|---|---|---|---|
| 04 | omission | SEC-01 (assigned 04/38): there was no task or AC for encrypting sensitive fields (MFA secrets, identity documents, payment details), although Prompt 06 stores MFA secrets encrypted. Added task 10 and AC8. | ['§18.5 Encryption', 'SEC-01'] |
| 04 | omission | Exports were not audited in ReportOutput. §17.4 and §18.5 require all exports and downloads to be audited. Added. | ['§17.4', '§18.5'] |
| 05 | omission | The status gate omitted Cancellation Requested (normal access; suspension starts at Cancelled) and Pending Deletion (denied, access remains suspended). Added. | ['§9.10.1', '§9.10.7'] |
| 06 | wrong | The device user reference was specified as a hash of tenant and user ID. §14.6.1 requires an opaque identifier that the school DB can resolve for an audited name lookup, which a one-way hash prevents. Amended. | ['§14.6.1'] |
| 06 | omission | 'Active days and sessions' was missing from the device fields. Added. | ['§14.6.1 table'] |
| 07 | omission | Role templates came only from §16.1. The §16.1.1 school-domain roles (HR Officer, a D-61 MFA role, plus Transport, Feeding, Welfare, Guidance, Inspection follow-up and Online Learning) were missing. Added. | ['§16.1.1', 'D-61'] |
| 07 | omission | §16.3 allows multi-domain role holding only where defined (the Principal). There was no rule rejecting other multi-domain accounts. Added. | ['§16.3'] |
| 07 | omission | Exports carry scope but auditing of exports was not stated. Added. | ['§16.4'] |
| 08 | omission | The Inactive state lacked 'records preserved; authorized export on request'. Added. | ['§8.7.4 table'] |
| 08 | omission | The impact preview listed only pending items. Dependent modules and affected users were added, plus a reactivation-restores test. | ['§8.7.4'] |
| 10 | omission | §8.5 requires warnings as any parent approaches its limit and supports at most 99 counties and 999 schools per district. Only the district warning existed. Added county and school limits and warnings, with tests. | ['§8.5'] |
| 11 | omission | §19 says frequency, retention and destination are operational configuration, never hard-coded. Added. | ['§19', '§19.3'] |
| 11 | omission | Building the export pipeline core here without Prompt 13's two-person approval could expose manual exports that violate D-45. Added: no manual trigger until Prompt 13. | ['§19.1', 'D-45', '§29.A.1', 'N33'] |
| 12 | omission | The §9.9 artefact 'default academic-structure configuration' was in the objectives but missing from the provisioning steps. Added as a hook step, with no invented content. | ['§9.9'] |
| 12 | omission | PLT-01 and §8.2 require plans, platform configuration, monitoring views and the platform-level audit in the console. They were missing. Added. | ['§8.2', 'PLT-01'] |
| 14 | omission | 'Navigation to an authorized school profile' was missing from the map UI. Added. | ['§8.8.1'] |
| 14 | omission | Operations docs must cover deployment, HTTPS, firewall, limits, monitoring, health, updates, backup, rollback and incident handling. Only release update and rollback were listed. Added. | ['§8.8.5'] |
| 14 | omission | Tile health and latency monitoring was not wired. Added. | ['§18.8', '§19.2.4'] |
| 17 | wrong | '§10.10 rows 1–4' includes Qualifications (row 3), but the tasks don't build it, and §27 places qualifications and contracts in Phase 3 HR expansion. Corrected to rows 1, 2 and 4. | ['§10.10', '§27 Phase 3'] |
| 17 | omission | Phase 1 exit 'onboard a pilot school' vs §33.6 'must pass before the first school is onboarded' (Prompt 41). Clarified that the exit uses a test school (N24 remains open). | ['§27 Phase 1', '§33.6', 'N24'] |
| 18 | omission | Plan allocation must happen automatically each billing cycle where the plan includes credits. Added, with the trigger in Prompt 26. | ['§12.5 table', '§13.5'] |
| 18 | omission | The wired callers omitted identity-review requests, onboarding status notices and manual-export notices. Added. | ['§12.6', 'D-46'] |
| 18 | omission | SMS reporting must include cost and delivery rate. Added. | ['§12.3'] |
| 20 | omission | Examination Management includes scheduling (§10.4 table; depends on Timetable per §21). Only entry was covered. Added. | ['§10.4 module table', '§21'] |
| 20 | omission | Formula changes require the 'manage academic rules' permission and an audited previous/new rule. This was missing from the tasks. Added. | ['§10.4.8', '§16.2'] |
| 20 | wrong | 'School B weighting examples' as golden tests: the document gives no School B weighting, and the §10.4.4.B averages are not reproducible (N4). Amended to School A only, plus a labelled test-only fixture. | ['§10.4.3', '§10.4.4.B', 'N4'] |
| 20 | omission | The offline grade sync endpoint should be limited to period grades (§14.2 lists only period/term entry). Added. | ['§14.2', '§14.3'] |
| 21 | omission | Every export and download must be audited, not only those by sponsors. Added. | ['§18.5'] |
| 22 | wrong | Locked outcome corrections were labelled 'a D-60 item', but D-60's list doesn't include promotion outcomes. §10.4.8 points to the §9.11.5 workflow. Amended. | ['§10.4.8', '§18.5', 'D-60'] |
| 22 | wrong | The prompt assumed outcome history can be shared through the Learner Identity Registry, whose fields are fixed by §10.2.2.A. The assumption was removed and replaced with an open question. | ['§10.2.2 A', '§10.4.13', '§9.2.1'] |
| 23 | omission | Every monetary record must also store the converted amount in the operating currency on that date, plus the rate reference and value where a conversion occurred. The prompt only required the original amount, currency and rate. | ['§10.6.2 Transaction recording', 'FIN-03'] |
| 23 | omission | Category separation was incomplete. A financial category is not an input to document eligibility or portal access, and it never creates a balance or a hold by itself. The prompt only said 'academic module'. | ['§10.6.1 Separation from academics', '§21 Table 95 last-but-one row', 'FIN-02'] |
| 23 | ambiguity | The 'oldest first' default for allocating fee payments is not in the document, which is silent on it. Amended to record the bursar's choice and to label any default as an IMPL-REC in an ADR. Raised as new question Q-052. | ['§10.6.7', '§10.6.2'] |
| 23 | ambiguity | Maker-checker on fee-payment reversals is asserted without a source. D-60/§18.5 lists 'school payments above a threshold', and §10.6.4 applies that to expenditure payments. Labelled as an IMPL-REC; raised as Q-052. The prompt also forward-referenced the Prompt 24 threshold. | ['§18.5 Table 89', '§10.6.4', 'D-60'] |
| 24 | omission | §10.6.4 requires an audit of every budget, approval, commitment and payment action. This was not stated in the prompt. | ['§10.6.4 Audit trail', 'FIN-05'] |
| 25 | omission | Missing optional §11.8 feature: pay per period or per hour taught for part-time teachers, with quantities entered manually. | ['§11.8 Table 70', 'PAY-01'] |
| 25 | omission | Missing §11.8 notification: an approval-pending notice to approvers. | ['§11.8 Table 70'] |
| 25 | omission | The analytics exclusion covered payroll only. §10.10 also excludes HR data (especially disciplinary and performance records) from cross-tenant analytics; governance gets aggregate staff indicators only. | ['§10.10 Rules', 'HR-02'] |
| 25 | minor | §10.10 places 'leaving to another school' under Transfers, but the prompt recast it as a separation reason. Wording aligned. | ['§10.10 Table 56'] |
| 26 | wrong | Dependency error. Task 15 (the Phase 3 exit) includes the Prompt 23–25 scenarios, and Phase 3 includes HR/Payroll, but Prompt 25 was missing from the dependencies. | ['§27 Phase 3', '§29.A'] |
| 26 | omission | §13.5: discounts and penalties are configurable commercial details (never hard-coded or invented). They were missing from the configuration task. | ['§13.5', 'SUB-03'] |
| 26 | omission | §13.2 capability 'Payment requests (AfroLandTech requests payment for outstanding charges)' was not in the tasks. | ['§13.2'] |
| 26 | omission | §13.10: subscription money never goes into a school's ordinary fee account unless an explicitly approved collection arrangement exists. | ['§13.10'] |
| 26 | minor | The retention rule was stated as an absolute 'never deleted'. Per §9.10.6 row 4, records are kept as Category 2 for at least the accounting retention period; 'never deleted' is the interim rule until EV-17 closes. | ['§9.10.6 row 4', '§26.2 row 17', 'EV-17'] |
| 27 | wrong | The diploma default approval was wrong. §10.4.10 Table 42 gives diploma/graduation certificate as 'Principal + configured signatories (maker-checker)'; the prompt said Registrar + Principal. | ['§10.4.10 Table 42'] |
| 27 | wrong | 'Configurable second approval' let transcript, diploma and transfer-certificate issuance drop to one person. D-60/§18.5 makes issuance and reissue of these always maker-checker. §10.4.10 'a school may require a second approval' and §22.1 configurable approvers are read as subject to D-60. | ['D-60', '§18.5 Table 89', '§10.4.10 Approval', '§22.1'] |
| 27 | wrong | The prompt forced a masked name on the school-site verification result. §15.4.1 shows the student's name 'optionally partially masked, per school setting'. The central page shows the masked name as configured (§15.8; lead item N17 covers the remaining tension). | ['§15.4.1', '§15.8', 'D-51', 'N17'] |
| 27 | wrong | The manual verification step 'verify it via QR on the central page' contradicts §10.4.10, where the QR links to the school's verification page. Amended to follow the text. Where the QR should resolve after offboarding is still lead item N16. | ['§10.4.10', '§15.4', 'N16'] |
| 28 | wrong | Invented limit. 'The verified transfer certificate copy can be downloaded once'. §10.9.5 sets no download limit. Amended to the document wording, which also adds the receiving school's transfer-in acceptance record. | ['§10.9.5'] |
| 29 | omission | The Student Portal must show AfroLandTech subscription status where activated (§10.8 Version 1.3 note; §13.7 A says a student may pay their own charge; §29.C ST=I). | ['§10.8', '§13.7', '§29.C', 'POR-01'] |
| 30 | omission | The never-offline enforcement omitted §14.2 'No' rows: grade approval and review, examination result publishing, bulk SMS and Mobile Money sending, graduation approval, transfer verification and payroll processing. | ['§14.2 Table 77', '§14.7', 'PWA-04'] |
| 30 | wrong | D-41 retention dropped 'whichever is later' (12 months after last server contact or the user's departure, whichever is later). | ['§14.6.3', 'D-41'] |
| 30 | omission | §14.4.4: school configuration decides whether accepted offline registrations go directly into Student Management or into an approval queue. | ['§14.4.4', 'PWA-03'] |
| 30 | minor | §14.6.3: Blocked is reversible by an authorized administrator; Revoked re-registers as a new installation. Added. | ['§14.6.3'] |
| 31 | omission | The §10.11.12 controls for lightweight learning were missing from the security list: rate limiting, session expiry, and audit of downloads and deletions. | ['§10.11.12', '§18.7'] |
| 33 | omission | Public statistics are published only after Ministry-level approval of the underlying aggregated figures. The prompt said 'placeholder until Prompt 34 publishes'. | ['§15.5', '§8.6.1', 'D-70'] |
| 34 | omission | The aggregation exclusions did not cover HR performance records (§10.10 excludes disciplinary, performance and payroll). | ['§10.10 Rules', '§17'] |
| 35 | omission | §11.2 hostel notifications: incident notices where configured. | ['§11.2 Table 64', 'EXT-02'] |
| 36 | wrong | Dependency error. Infrastructure (§11.9) and School Feeding (§11.11) depend on Inventory, which Prompt 35 delivers, yet the prompt allows running fully in parallel with 35. | ['§11.9–§11.17 Table 72', '§21.1'] |
| 36 | minor | 'Every read logged with purpose' adds a purpose-capture requirement that is not in §11.6 or §18.5. Labelled as an IMPL-REC. | ['§11.6', '§18.5'] |
| 37 | omission | GEO-05/§8.5: platform search and filtering by category, level, tenant status and subscription status, with school counts and estimated vs actual enrollment by county and district. Only county/district was covered. | ['§8.5', 'GEO-05'] |
| 37 | omission | SMS-05/§12.5: low-balance and unusual-consumption alerts and reconciliation against purchased capacity were not covered (the row is assigned 18/37). | ['§12.5', 'SMS-05'] |
| 41 | minor | All 12 §33.6 bullets are covered. Bullet 7 now states the testable assertion and the role list: 'login refused server-side without a verified second factor' for platform, governance, school administrator, finance, payroll and HR. | ['§33.6 bullet 7', 'D-61', 'OPS-01'] |
| 43 | omission | The production EV-gate list was incomplete. Added: EV-05 (district statistics unpublished), EV-08 (statutory wording blocked), EV-13 (boundary checks), EV-16 (raw exports off), EV-17 (subscription history kept), EV-18 (index not purged). | ['§26.2 Table 144', '§33.4', '§33.7'] |
| 43 | minor | The disposable production test tenant is deleted 'through the governed process'. The §9.10 D-20 timings apply (earliest day 120); shorter periods need D-25 written agreement. | ['§9.10.2', 'D-20', 'D-21', 'D-25'] |
| 44 | omission | §9.10.6 row 2: the school service agreement must state the §9.10 lifecycle, export rights and deletion, and this blocks signing pilot agreements (EV-23). Only EV-22 was a condition. | ['§9.10.6 row 2', 'EV-23'] |
| 45 | wrong | The prompt said a new decision needs 'an updated architecture document version'. The document requires a written architecture decision approved by AfroLandTech and an updated decision record. | ['§32', '§33.2', '§33.3'] |
| 45 | wrong | Dependency too strict. D-28 allows the second SMS provider earlier than Phase 7 when its trigger fires, but the prompt required Prompt 44 (pilot complete) first. | ['D-28', '§26.0 Issue 3', '§27 Phase 7'] |
| 46 | wrong | The prompt told docs/architecture/ to hold the digest as well. That conflicts with governance rule 1 and the guard-files hook, which denies any write under docs/architecture/. The digest stays at planning/architecture-review/ARCHITECTURE_REFERENCE.md and is linked from the index. | ['CLAUDE.md', '.claude/rules/00-governance.md rule 1', '.claude/hooks/guard-files.sh'] |
| 47 | omission | The V1.4 spot-check list omitted D-22 (website offline / directory Inactive) and D-67 (Active-on-snapshot eligibility), both in the §33.3 V1.4 confirmed list. All other decisions are covered by task 3 (D-01–D-71); all prerequisites by task 8 (every EV item, EV-01–EV-26, covering §26.2, §33.4 and §33.7). | ['§33.3', 'D-22', 'D-67', '§33.7'] |
| 47 | omission | No check of the open-questions register (docs/decisions/open-questions.md; governance rule 1) before acceptance. Added to task 8. | ['.claude/rules/00-governance.md rule 1'] |
| 07 | wrong | The `featureAllows()` stub fails closed (denies) until Prompt 08, instead of returning true (security plan SN-03) | 8.7.3 |

## Security-plan amendments not yet in the patch

These need an answer first (see the question) or are additions to acceptance tests that AfroLandTech should approve explicitly, because acceptance tests are mandatory gates:

| Prompt | Proposal | Question |
|---|---|---|
| 05 | Allow-list the audited platform-operation paths beside the four services | Q-005 |
| 20, 22 | Requester ≠ approver tests for formula and outcome corrections | — (D-60, §9.11.5) |
| 26 | Two-person refund and reversal tests | Q-050 |
| 27 | Maker-checker tests for diploma, transfer certificate and reissue (the patch already makes the second approval mandatory, per D-60) | Q-037 |
| 34 | Grant self-approval refused | Q-067 |
| 23, 24, 25 | Reversal threshold fails closed; purchase approver ≠ requester; payroll payment maker-checker | Q-052, Q-053 |
| 33 | Admissions and contact forms get onboarding-form protections | Q-079 |
| 04, 06 | Numeric security values become configuration defaults labelled IMPL-REC | Q-072 |
