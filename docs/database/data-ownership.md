# Data Ownership and Tenancy Plan — AfroLandTech SMS 2.0

| | |
|---|---|
| Status | Prompt 01 deliverable (task 5). Planning artefact; no migrations or code. |
| Authority | `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (SHA-256 `4a06202e…62e3`). Section numbers (§) refer to it. Where this file and the document differ, the document wins. |
| Audience | Engineers implementing Prompts 04–36 (and 37–39 for reporting, security and DR). |
| Owner | database-architect. Placement changes need chief-architect review (§9.2.1). |
| Requirements addressed | TEN-01, TEN-02, TEN-06, OFF-04, GEO-01, GEO-02, GEO-03, LID-01, LID-03, LID-04, DOC-02, VER-01, TRF-01, TRF-02, TRF-04, SMS-01, SMS-02, SUB-01, SUB-02, SUB-07, FIN-03, AUD-01, FS-01, PUB-05, RPT-03, RPT-04, DEV-01, EXP-01, OLL-02, IR-01, IR-03, IR-05 |

**Labels used in this file**
- **[DOC]**: the document states this. A § reference is always given.
- **[REC]**: an *implementation recommendation*. The document does not fix it. It must be recorded in an ADR (`docs/adr/`) by the implementing prompt and must not be presented as a product decision (governance rule 2).
- **Silent**: the document does not decide. The question is listed in §8 of this file and is not resolved here.
- **N-nn / F-n**: candidate ambiguities and figure findings from the Prompt 01 lead reviewer's list. They are to be transcribed into `docs/decisions/open-questions.md`. **DQ-nn**: new questions raised by this file (§8).

---

## 1. Placement rules

### 1.1 The two database categories and file storage

| Store | What belongs there | Source |
|---|---|---|
| **CDB**: Central Platform Database (one, shared) | Tenant registry, tenant identity and status, connection/assignment info, subscription information, platform configuration, geographic registries and code sequences, onboarding profiles, SMS credit ledger, device registry, tenant export history, transfer verification index, and the §9.2.1 additions (governance assignments and reports, aggregated snapshots, feature catalog and states, Learner Identity Registry, document verification index, public transfer status records, subscription ledger, publication store, Online Learning service allocation) | §9.2 Table 14, §9.2.1 Table 15 |
| **SDB**: one Individual School Database per school | Every school-owned table: students, guardians, staff, classes, academic data, grades, attendance, school finance, admissions, issued documents and portal credentials, transfer packets and consents, holds, memos, payroll, ID cards, website/CMS, Online Learning records, extended-module records, the school-facing subscription copy | §9.2 Table 14, §9.2.1 Table 16, §9.9, §10.11.11 |
| **FS**: file storage (local disk first, object storage later, behind the storage abstraction) | All binary content: photos, signature/seal images, scans, issued PDFs, attachments, learning materials, recordings, tile assets. MySQL holds metadata only | §10.11.4, §10.11.15, §19.2.2, §29.A.6 |
| **Backup storage** (off-server, encrypted) | DB dumps, binlogs, file backups, tenant exports, pre-deletion backups | §19, §19.1, §19.3 |

"Exactly two categories of database" [DOC §9.2]. There is no shared operational DB, no shard key and no shard registry [DOC §9, §9.1].

### 1.2 Rules (what never goes where)

| # | Rule | Source |
|---|---|---|
| P1 | Every school-owned table lives in that school's SDB, never in the CDB. The CDB never holds academic, financial or communication records of a specific school, only registry/metadata. | [DOC §9.2] |
| P2 | Every central record is justified by a platform-level or cross-school need. Table 15 also lists what each central record must **never** contain (e.g. learner registry: no grades/attendance/finance/health/discipline; verification index: no PDFs, DOB, grades or guardian data). | [DOC §9.2.1] |
| P3 | The SDB stores the Learner ID only as a read-only **copy**. It is never generated locally. | [DOC §9.2.1 Table 16, §10.2.2] |
| P4 | School finance (SDB) and AfroLandTech subscription billing (CDB) never mix. The only school-side entry is the manual D-71 expenditure line, which never writes to the CDB. | [DOC §10.6.8, §13.13, D-09, D-71] |
| P5 | SMS ledger in the CDB holds credit **quantities** only. Message content and recipient history stay in the SDB. | [DOC §9.2, §12.5] |
| P6 | Transfer verification index holds only a one-way code hash, issuing tenant reference, status, issue date and expiry. The packet stays in the sending SDB. | [DOC §9.2, §10.9.5] |
| P7 | School coordinates are central only, never authoritative in the SDB. | [DOC §8.5 location update, §8.8.3] |
| P8 | Governance dashboards read central snapshots, never school DBs live. Student-level records are never centralised for reporting. | [DOC §17.3] |
| P9 | No binary files in MySQL. Files go to FS; the DB stores metadata, owner, permissions, checksum and lifecycle. | [DOC §10.11.4, §10.11.15] |
| P10 | The map tile container has no DB connection. There is no PostGIS and no mapping DB. | [DOC §8.8.3, §18.8] |
| P11 | Public pages read only from the publication store (plus the verification/transfer indexes for those services). | [DOC §15.10, §15.8, §15.9]; see F6 for school microsites |
| P12 | Foreign keys only within one DB. A cross-DB reference is an opaque string (tenant_id + row ULID) with no FK. | [REC] (consequence of §9.1 and §9.7, since DBs may move hosts) |
| P13 | The internal `tenant_id` is separate from the school code and never shown to users. | [DOC §8.5] |
| P14 | Laravel framework tables in the CDB (`jobs`, `failed_jobs`, `job_batches`, `cache`, `sessions`) must not carry school data. Job payloads carry tenant_id and record IDs only; failed-job payloads are redacted; cache and sessions are tenant-prefixed or tenant-bound. | [REC] (P1 applied to infrastructure; Prompt 00 created these default migrations in the default connection) |

---

## 2. Entity families → placement

### 2.1 Isolation rule codes (used in the table)

| Code | Rule | Test obligation |
|---|---|---|
| **T** | Tenant-only. The model extends `TenantModel`; access only through the Tenant Database Resolver; no cross-tenant read except §3 services [DOC §9.9, §18.1] | A-vs-B isolation test per route, Livewire action, job, file, export (TEN-06) |
| **T+A** | T, plus permission **and** active assignment (class-subject, sponsor, assistant sponsor) [DOC §10.3.1, §16.2] | Both-conditions tests |
| **T+O** | T, plus own/linked records only (parent → linked students; student → self; staff → own payslips) [DOC §16.1, §11.8] | Linked-vs-unlinked tests |
| **T+R** | T, plus a restricted permission, with **every read audited** [DOC §18.5 "Audit of sensitive reads", §10.10, §11.5, §11.6, §11.12] | Read-audit tests; never in portals, packets or analytics where §11.12 says so |
| **T+F** | T for metadata. File path is tenant-prefixed; signed, expiring URL bound to tenant and user [DOC §10.11.4, §10.11.11, §18.3] | Cross-tenant URL replay fails |
| **C** | Central, platform domain only. Governance and school roles get 403 [DOC §8.6.5, §16.3, D-03] | Domain route tests |
| **C/t** | Central row keyed by tenant reference. A school sees only rows of its **resolved** tenant through a server-side filter, never via a tenant ID supplied in the request [DOC §18.4] | School A cannot read B's rows by ID or parameter |
| **C/g** | Central, governance; geographic scope is a mandatory server filter [DOC §8.6.4, §16.4] | Scope-leak tests per role |
| **X** | Reached across tenants only by a §3 service | §3 tests |
| **P** | Public read via publication store or index only; rate-limited [DOC §15.10, §18.6] | Field-allow-list and enumeration tests |

### 2.2 Retention codes

`1`, `2`, `3` = §9.10.4 categories, where the document names the family as an example. `EV-01` = undetermined until legal retention periods are known; interim: never permanently deleted in production ([DOC §9.10.2, §9.10.6]; register EV-01). `NT` = not tenant data (platform record); its retention is stated or "silent". `Cfg` = school-configured retention stated by the document.

### 2.3 Placement table

Abbreviations: AO = append-only; IM = immutable once in the stated state; H = history kept (dated rows, never overwritten).

**A. Platform, tenancy and audit**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| A1 | Tenant registry (tenant_id, status, plan ref, lifecycle fields of §9.10.7, archive status, per-tenant periods + agreement ref) | CDB | §9.3, §9.10.7, D-25 | C (school sees own status banner via C/t) | Status history H | NT, silent | 05, 13 / TEN-02, OFF-01 |
| A2 | Tenant DB connection/credentials | CDB (credentials encrypted) | §9.3, §18.1 | C, never rendered | — | NT | 05 / TEN-02, IR-01 |
| A3 | Platform configuration (supported currencies, emergency allowance value, security minimums, suppression threshold, lifecycle defaults) | CDB | §8.2, §22, §22.1 | C | Changes audited | NT | 04+ |
| A4 | Platform & governance user accounts, roles, permission catalogs, MFA factors, login events, sessions, reset tokens | CDB (`central_users`, `central_roles`, `central_user_roles`, `central_mfa_factors`, `central_recovery_codes`, `central_login_events`, `central_user_sessions`, `central_password_resets`) | §16.1.1, §16.3, §18.5. Placement implied by "other platform-level records" (§9.2) | C / C/g | Login events AO (model + triggers) | NT, silent | 06 (ADR 0009), 07 / AUT-*, AUZ-* |
| A5 | Platform audit log (incl. support access, cross-tenant service calls, exports, deletions) | CDB | §8.2, §18.1, §16.2 | C | AO [DOC §33.2] | silent (N27) | 04 / AUD-01 |
| A6 | Platform maker-checker requests | CDB | §18.5 (D-60) | C | Decisions AO [REC] | NT | 07 |
| A7 | Idempotency keys | CDB + SDB | IR-03 [REC]; needs from §13.7, §14.3.4 | per side | Expiring | — | 04 / IR-03 |
| A8 | Tenant export history, downloads; deletion requests, approvals, **deletion audit log**, deletion verification | CDB | §19.1, §9.10.7, §9.10.8 | C | Deletion audit IM [DOC §9.10.7]; export history H | NT, silent | 13 / EXP-01, OFF-06 |
| A9 | Data classification registry (table → Cat 1/2/3) | CDB | Required by §9.10.4, §18.1; placement [REC] | C | H | NT | 13 / OFF-04 |
| A10 | Backups, binlogs, tenant exports, pre-deletion backups | Backup storage | §19, §19.1, §19.3, §9.10.5 | C (two-person manual export, D-45) | IM | **3** | 11, 13 / BAK-01, EXP-01 |
| A11 | School audit log (admin actions, sensitive reads, sponsor report activity, consent/code events) | SDB | §18.2, §9.10.9, §10.3.1 | T (school audit view) | AO [DOC §33.2, §8.7.4 "always retained"] | silent (N27, DQ-12) | 04, 05 / AUD-01 |

**B. Geography, onboarding, mapping, governance**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| B1 | Countries, counties, districts, schools (codes), code counters | CDB | §8.5, §8.8.5, D-39, D-52 | C (schools view own profile; others see name/code/county/district only for transfers) | Codes IM [DOC §8.5] | NT | 10 / GEO-01,02,06 |
| B2 | School current-district assignment history | CDB | §8.5 D-39 | C; governance reads via C/g | H | NT | 10 / GEO-03 |
| B3 | Onboarding profile: category, levels, estimated enrolment, Principal contact (dated history) | CDB (+FS for Principal/school photos, restricted) | §8.5 Table 9 | C; Principal contact restricted | Principal history H | NT, silent | 12 / GEO-04 |
| B4 | School coordinates, location status, correction requests, history | CDB | §8.8.2, §8.5 | C; C/g; public only if published | H (previous kept) [DOC §8.8.2] | NT | 14 / MAP-01 |
| B5 | Map base tiles, style, fonts, sprites | FS (tile container, read-only mount) | §8.8.3, D-62 | No DB access | Versioned releases | NT | 14 / MAP-02 |
| B6 | Governance assignments (Principal, DEO, County Officer, Ministry), acting scope, Ministry authorization references | CDB | §8.6.4, §8.6.1, D-70 | C (assign) / C/g | H | NT, silent | 10, 34 / GOV-01, RPT-05 |
| B7 | Report definitions (versioned), indicators, reporting calendar | CDB | §8.6.2, D-69 | C (define) / C/g | Versions IM once used [DOC §8.6.2] | NT | 34 / RPT-01 |
| B8 | Report submissions, versions, transitions, comments, attachments (FS), consolidated reports + links | CDB (+FS) | §8.6.3, §9.2.1 | C/g (Principal: own school) | Submitted versions IM; transitions AO [DOC §8.6.3] | silent ("history retained", §8.6.3) | 34 / RPT-02 |
| B9 | Aggregated reporting snapshots (counts/rates by dimension; no names) | CDB | §17.3, §9.2.1, D-59 | C/g; written only by aggregation (X) | Per run, IM [REC] | NT, silent (F5) | 34 / RPT-03 |
| B10 | Named-record access grants + grant access log | CDB | §8.6.6, D-58 | C (grant, maker-checker) / C/g | Log AO | silent | 34 / RPT-04 |
| B11 | School Inspection & Supervision (visits, checklists, findings, action plans, follow-up) | **SDB** (+CDB summary) | §29.A.2, §11.13 | T for school; governance access path **open (N23)** | Findings H [REC] | EV-01 | 36 / EXT-13 |

**C. Feature management and authorization**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| C1 | Feature catalog, dependencies, plans, entitlements, overrides, per-school states + history, change requests | CDB | §8.7, §9.2.1, D-66 | C; school reads own states (C/t) | History AO | NT | 08 / FEA-* |
| C2 | School roles, role permissions, user-role links, assignments, assistant-sponsor grants, school copy of the permission catalog | SDB | §16 (catalog platform-level; roles school-level), §10.3.1 | T | Grants/revokes audited | EV-01 | 07 / AUZ-02,03 |
| C3 | School maker-checker requests | SDB | §18.5 | T | Decisions AO [REC] | EV-01 | 07 |

**D. Identity, users and devices**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| D1 | Learner Identity Registry: learners (Learner ID, legal name, name variations, DOB, sex, status), registration history (tenant ref, Student ID, admission/departure), external IDs | CDB (**authoritative**) | §10.2.2.A, §9.2.1 | X (Learner Identity Service); identity reviewers C | Learner ID IM; original + corrected values kept [DOC §10.2.2.G] | NT, **silent** (DQ-17) | 16 / LID-01,04 |
| D2 | Identity review queue, merge events, corrections, unmerge history | CDB | §10.2.2.C, G | C (maker-checker) | AO | NT, silent | 16 / LID-02 |
| D3 | School user accounts (staff, students, parents), MFA factors, recovery codes, login events, sessions | SDB | §29.A.3 "Users & Roles SDB", §18.3 | T | Login events AO [REC] | EV-01 | 06 / AUT-01..03 |
| D4 | Principal dual-domain identity link (school user ↔ central governance identity) | CDB (`governance_identity_links`: central user, tenant reference, the school account's **opaque reference** only) | §16.3; Q-074 answered (D6-1) | C/g | Link requested and verified by two different platform administrators; switch audited in both logs | — | 06 (ADR 0009) |
| D5 | Device registry (installation ID, opaque user ref, tenant, device/OS/browser/app, first/last seen, status + history) | CDB | §14.6.1, D-41, D-42 | C; school sees own users' devices (C/t) | Status history AO | NT: **12 months** after last contact or departure, then anonymised [DOC D-41] | 06, 30 / AUT-04, DEV-01 |
| D6 | Device statistics (aggregates) | CDB | §14.6.2 | C | — | NT, silent | 30 / DEV-01 |

**E. School core (base set and structure)**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| E1 | School configuration, branding, custom field definitions and values | SDB | §10.2.1, §22 | T | Changes audited | EV-01 | 15, 16 / STU-01 |
| E2 | Academic years, structures (versioned), levels, periods, final exams, curriculum versions, structure correction requests | SDB | §9.11, §10.3.2 | T | Locked structures IM; corrections H [DOC §9.11.4–9.11.5] | EV-01 | 15 / ACS-* |
| E3 | Students, guardians, links, School Student ID, Learner ID copy, previous-school refs, external IDs, status history | SDB | §9.2, §10.2, §10.2.2.B, F | T; parents T+O | Student ID IM; Learner ID copy read-only [DOC §10.2.2] | EV-01 (minors' data) | 16 / STU-01,02, LID-03 |
| E4 | Student ID sequences (per admission year) | SDB | §10.2.2.B | T | Monotonic | EV-01 | 16 / LID-03 |
| E5 | Applicants, applicant reviews | SDB | §10.2, §9.10.9 | T, applicant data restricted (§29.A.3) | — | EV-01 | 16 |
| E6 | Offline registrations held on server (pending duplicate review) | SDB (device copy encrypted, deleted on acceptance) | §14.4.3–14.4.4 | T | Review decisions audited | EV-01 | 30 / PWA-03 |
| E7 | Classes, sections, subjects, class-subject assignments, timetable, rooms, enrollments | SDB | §10.3 | T | — | EV-01 | 17 / CLS-01 |
| E8 | Class Sponsor / Assistant Sponsor assignments and per-report permissions | SDB | §10.3.1 | T | H (effective dates) | EV-01 | 17 / CLS-02 |
| E9 | Staff base records, positions, departments, employee-number counters | SDB | §10.10, D-49 (via §29.B) | T | Employee number IM | EV-01 | 17 / HR-01 |

**F. Academic operations**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| F1 | Student and staff attendance; offline attendance conflicts | SDB | §10.5, §14.5 | T+A (teachers) | Conflicts resolved by review, H | **1** (named example) | 19 / ATT-* |
| F2 | Period grades, exam grades, component marks, descriptive assessments; formulas and grading rules (versioned) | SDB | §10.4.1–10.4.3, §10.4.11, §10.4.12 | T+A | Finalized IM except Authorized Correction [DOC §10.4.6] | 1 ("day-to-day academic records") **but** production deletion of academic records gated by EV-01 | 20 / ASM-* |
| F3 | Grade change records, alerts, notification deliveries and attempts | SDB | §10.4.9 | T | **AO** [DOC §10.4.9, §18.2] | EV-01 | 21 / RES-04 |
| F4 | Calculated results, ranks, report-card fields | SDB | §10.4.3–10.4.5 | T+A | Recalculated only through recorded dependent recalculation | EV-01 | 21 / RES-01,03 |
| F5 | Grade-sheet view/compile/print/download log | SDB | §10.3.1 | T | AO | silent (N27) | 21 / RES-02 |
| F6 | Promotion rule sets (versioned), runs, proposals, decisions with overrides, approval steps, vacation-school results, placement decisions | SDB | §10.4.8, §10.4.13 | T | Approved outcomes IM; vacation results never overwrite [DOC §10.4.8] | EV-01 | 22 / PRO-* |
| F7 | Graduation requirements, candidates, approvals, graduates | SDB | §10.4.10 | T | Approvals AO | EV-01 | 22 / GRD-01 |

**G. Documents and verification**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| G1 | Document types, templates (versioned), signatories (effective dates), numbering patterns, document counters | SDB | §10.4.10 | T | Template versions IM once used | EV-01 | 27 / DOC-01 |
| G2 | Signature and seal images | FS (tenant, restricted) | §10.4.10, §16.2 | T+F; usable only inside rendering, never downloadable | — | EV-01 | 27 / DOC-01 |
| G3 | Issued Document Registry (number, type, student, dates, issuer/approver, template version, PDF ref + SHA-256, code (DQ-08), status) + events | SDB (+FS for PDFs) | §10.4.10, §18.2, §24 | T; portal T+O | **IM / AO**; status transitions only; reissue = new entry [DOC §10.4.10] | EV-01 | 27 / DOC-02,03 |
| G4 | **Central document verification index** (HMAC of code, HMAC of document number, type, issue date, issuing school, status, masked name where appropriate) | CDB (**copy derived from G3; G3 authoritative while the school is active; index authoritative after offboarding**) | §15.8, D-51, D-26, §10.4.10 | P (hash lookup only) | Row IM except status | **2** [DOC D-26]; end date EV-18 | 27 / VER-01 |
| G5 | Central verification attempt history (time, outcome, coarse source; no verifier personal data) | CDB | §15.8 | C | AO | silent | 27 / VER-01 |
| G6 | Portal credentials (Access ID, PIN, both hashed), use counts, portal access/download log | SDB | §15.4.2, D-43 | T (public portal resolves tenant from host) | Log AO | EV-01 | 27 / VER-02 |
| G7 | Financial hold policies, school compliance confirmations, holds, hold events | SDB | §10.6.3, D-40 | T, dedicated permissions | Events AO [DOC §10.6.3] | EV-01 | 27 / FIN-04 |

**H. Transfers**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| H1 | Transfer requests, clearance items, consents (+FS scans), packets (snapshot), local code status, transfer-in records, manual verifications, events | SDB (+FS) | §10.9.1–10.9.8, §9.2 | T; packet row reachable only by X (TVS) | Packet IM at approval [DOC §10.9.2]; events AO | EV-01 | 28 / TRF-01,03 |
| H2 | Transfer verification index (code hash, issuing tenant, status, issue date, expiry) + transfer reference hashes | CDB | §9.2, §10.9.5, §10.9.8 step 7 | X / P (status check) | Code hashes + final status kept **permanently** [DOC §10.9.3] | NT: permanent for code hashes; reference hashes silent | 28 / TRF-02 |
| H3 | Public transfer status records (status, sending/receiving school names, last update) | CDB | §9.2.1, §15.9, D-57 | P | Status H [REC] | silent (N15) | 28 / TRF-04 |
| H4 | Transfer verification attempt log | CDB + both SDB audits | §10.9.5, §10.9.7 | C / T | AO | silent (N7) | 28 / TRF-02 |

**I. Communication and notifications**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| I1 | Notification templates, preferences, in-app inbox, deliveries, attempts, SMS messages and recipients, push subscriptions, scheduled notifications | SDB | §12.2, §12.3, §10.4.9 | T | Delivery attempts AO [REC; required to be recorded by DOC §10.4.9] | **1** ("non-financial communication logs") | 18 / NOT-01,02 |
| I2 | **SMS credit ledger**: allocations, top-ups, adjustments, consumption, refunds, emergency use and recovery; reservations; per-term emergency allowance; purchased capacity; platform allocation for governance SMS | CDB | §12.5, §12.6, D-29, D-30, D-31 | C; school reads own balance and history (C/t) | **AO** [DOC §12.5]; no expiry type (D-29) | NT, silent | 18 / SMS-01..05 |
| I3 | Notice board, notice audiences, internal chat (threads, messages, reports), email logs | SDB | §10.7 | T | — | **1** (named) | 29 / COM-01 |
| I4 | Memos, recipients (status), forwards, attachments (FS), memo counters, saved staff groups | SDB (+FS) | §10.7.1 | T; confidential memos limited to sender/recipients/forwardees | Issued memos **IM** [DOC §10.7.1, §18.2] | EV-01 | 29 / COM-02 |
| I5 | Homework register / submissions register | SDB | §10.8 | T+A / T+O | — | **1** (named) | 29 / POR-01 |

**J. School finance (SDB only)**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| J1 | Currency settings, exchange rates (two dated directions) | SDB | §10.6.2 | T | Rates insert-only once used [DOC §10.6.2] | EV-01 (financial) | 23 / FIN-03 |
| J2 | Fee items/structures, installment plans, financial categories, treatments, sponsors, student category assignments | SDB | §10.6.1, §10.6.7 | T; category visible to finance roles only (§10.6.1) | Assignment H, audited | EV-01 | 23 / FIN-01,02 |
| J3 | Invoices, invoice lines (gross/adjustment/net), credit notes, payments, payment lines, allocations, receipts, receipt counters | SDB | §10.6.1, §10.6.2, §10.6.7 | T; parents T+O | Never re-converted; totals never hand-edited [DOC §10.6.1–10.6.2]; corrections by adjustment | EV-01 | 23 / FIN-01 |
| J4 | Income, expenditure, **D-71 subscription expenditure line** (+FS evidence) | SDB (+FS) | §10.6.8, D-71 | T | D-71 line: correction only by audited reversal [DOC §10.6.8] | EV-01 | 23, 24 / FIN-08 |
| J5 | Funds, allocations, fund transfers, budgets (versions), budget lines, suppliers (payment details encrypted), purchase requests, POs, goods receipts, supplier bills, payment authorizations | SDB (+FS) | §10.6.4, §10.6.5, §11.10, §18.5 | T; supplier payment details finance-only | Budget revisions kept as versions; approval history H | EV-01 | 24, 35 / FIN-05,06, EXT-04 |
| J6 | Chart of accounts, cash/bank accounts, background balanced postings, bank statements (CSV), reconciliation matches | SDB | §10.6.6, D-56 | T | Postings AO [REC] | EV-01 | 24 / FIN-07 |
| J7 | School-facing subscription copy (charges, payments, allocations, statuses) | SDB (**copy; CDB L1/L2 authoritative**) | §13.9, §13.13, §9.2.1 | T; school read-only; parents own child (T+O) | Overwritten only by sync; never counted as expenditure | follows L | 26 / SUB-07 |

**K. HR and payroll (SDB only)**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| K1 | Employment history, contracts (FS), qualifications + verification (FS), leave, trainings, appraisals, transfers, separations | SDB (+FS) | §10.10 | T (HR permissions) | Separation records read-only [DOC §10.10] | EV-01 | 25 / HR-02 |
| K2 | Staff disciplinary records | SDB | §10.10 | **T+R** | — | EV-01 | 25 / HR-02 |
| K3 | Salary structures, allowances, deduction rules + history, staff deductions, advances, payroll periods/runs/lines/adjustments/payments, payslips | SDB | §11.8 | T, segregated payroll permissions; staff T+O | Locked periods IM; rule changes H [DOC §11.8] | EV-01 | 25 / PAY-01 |

**L. AfroLandTech subscription billing (CDB only)**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| L1 | Plans, per-student rates, platform exchange rates, billing periods, snapshots (student list per school), charges, adjustments/credits | CDB (**authoritative**) | §13.5, §13.6, §13.8, D-34, D-35, D-67 | C (finance); school sees own via J7 copy | Snapshot IM [DOC §13.6]; rates never edited after use [DOC D-35] | **2** [DOC §9.10.4, §9.10.6]; EV-17 | 26 / SUB-01..03 |
| L2 | Payment requests (with selection order), payments, allocations, unallocated funds, verifications, refunds, reversals, provider statements, reconciliation, settlements, official receipts | CDB | §13.7, §13.10, §13.11, D-68 | C; payment initiation by school users and parents (writes, C/t) | Original amount, currency, rate, date, provider ref preserved permanently [DOC §13.11]; corrections by reversal/refund | **2**; EV-17 | 26 / SUB-04,05 |

**M. Online Learning**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| M1 | Lessons, topics, groups, material metadata, assignments, submissions, quizzes, attempts, answers, discussions, content reports, progress events/summary, component imports | SDB | §10.11.1, §10.11.5–10.11.6, §10.11.11, D-65 | T+A (teachers), T+O (students) | Progress batched, not per heartbeat [DOC §10.11.6] | **Cfg** for materials (§10.11.4); homework-type records **1**; others EV-01 | 31 / OLL-01 |
| M2 | Learning files, recorded lessons, live recordings | FS | §10.11.4, §10.11.12, D-55, D-63 | T+F; recordings never public | — | **Cfg** ("e.g. end of academic year + one year", §10.11.4) | 31, 32 / OLL-02, LIV-02 |
| M3 | Live sessions, participants, events, attendance, recording metadata, recording policies | SDB | §10.11.8, §10.11.12 | T+A | Events AO [REC] | EV-01 | 32 / LIV-01 |
| M4 | Online Learning service allocation: live-media config refs, health, concurrency caps, storage quotas and usage | CDB | §9.2.1, §10.11.11 | C; school sees own quota usage (C/t) | — | NT | 31, 32 / OLL-03, LIV-01 |

**N. Public layer**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| N1 | School website settings, pages, sections, menus, assets (FS), website publications | SDB (+FS) | §15.1–15.3, §29.A.3/A.4 | T (edit); public render per host (F6) | — | **1** ("website content") | 33 / PUB-01 |
| N2 | **Publication store** (approved profile fields, approved statistics, public content; approver + time) | CDB (**copy; source records stay in SDB/CDB origin**) | §15.10, §9.2.1, §15.5, §15.6 | P (read) / C (moderate) | Publication records H | NT, silent | 04, 33 / PUB-05, PUB-03 |
| N3 | School profile drafts + moderation events | Open: SDB per §29.A.3 vs CDB per Prompt 33 (DQ-13) | §15.6 | T / C | Moderation events AO [REC] | silent | 33 |
| N4 | Central public website content (news, notices, calendars, resources) | CDB (+FS) | §15.5 | C (content editor) / P | — | NT | 33 / PUB-02 |
| N5 | Onboarding applications (+ reference number, hashed status code, applicant contact) | CDB | §15.7 | C / P (status) | Status H | NT, silent | 33 / PUB-04 |

**O. Extended school modules (all SDB, §11 and §11.9–11.17 "stores its records in the school's own database")**

| # | Entity family | Store | § source | Iso | AO / IM | Ret | Prompt / Req |
|---|---|---|---|---|---|---|---|
| O1 | Transportation: vehicles, drivers, routes, stops, assignments, trips, boarding marks (+conflicts), fuel, maintenance, inspections | SDB (+FS for vehicle documents) | §11.3, §14.7 | T; parents T+O; drivers own trips | Marks conflicts by review | EV-01 | 35 / EXT-03 |
| O2 | Transport incidents | SDB | §11.3 | T+R ("restricted access") | — | EV-01 | 35 |
| O3 | Library (catalog, copies, members, loans, reservations, fines) | SDB | §11.1 | T; no cross-tenant catalog sharing | — | EV-01 | 35 / EXT-01 |
| O4 | Hostel (hostels, rooms, beds, allocations, logs, visitors) | SDB | §11.2 | T; guardian T+O | — | EV-01 | 35 / EXT-02 |
| O5 | Inventory (items, stock movements, asset register) | SDB | §11.4 | T (store/admin only) | Movements AO [REC] | EV-01 | 35 / EXT-04 |
| O6 | Student ID cards: templates (versioned), printer profiles, issuance log; photos | SDB + FS | §11.7 | T+F (photos restricted) | Issuance log AO [DOC "every print records"] | EV-01 | 35 / EXT-05 |
| O7 | Discipline | SDB | §11.5 | **T+R** | — | EV-01 | 36 / EXT-06 |
| O8 | Clinic / health | SDB | §11.6 | **T+R** (strictest audit; never in packets §10.9.2) | — | EV-01 | 36 / EXT-06 |
| O9 | Student welfare and safeguarding | SDB | §11.12 | **T+R**: named designated roles; never in portals, packets or analytics | — | EV-01 | 36 / EXT-06 |
| O10 | Infrastructure & facilities, school feeding (beneficiaries restricted), grants (restricted-fund rules), alumni (contact consent), extracurricular (publication consent), career & guidance (notes restricted) | SDB (+FS) | §11.9, §11.11, §11.14–11.17 | T; feeding beneficiaries, guidance notes T+R [REC for read audit] | Consent records H [REC] | EV-01 | 36 / EXT-07 |

---

### 2.4 Tables built so far

| Table | Store | Family | Built in | Notes |
|---|---|---|---|---|
| `audit_events` | CDB | A5 | Prompt 04 (ADR 0005) | Platform, governance and public-service actions; `tenant_key` is a reference only. Append-only (model, builder, triggers). Category 2, never deleted until EV-01 |
| `audit_events` | SDB (tenant migration) | A11 | Prompt 04; run per school by Prompt 05 | Same columns as the central table |
| `idempotency_keys` | CDB + SDB (tenant migration) | A7 | Prompt 04 (ADR 0005) | Unique `(scope, idempotency_key)`; response encrypted; expires after 24 h and is pruned |
| `file_objects` | CDB (platform files) + SDB (school files, tenant migration) | §6.2 FS metadata | Prompt 04 (ADR 0006) | Metadata only; bytes on the private disk under `{tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}` |
| `publications` | CDB | N2 | Prompt 04 (ADR 0007) | Approved payloads only; approver and time; unpublish keeps the row |
| `sessions`, `cache*`, `jobs`, `job_batches`, `failed_jobs` | CDB | Laravel defaults | Prompt 00, moved to `database/migrations/central/` in Prompt 04 | `users` and `password_reset_tokens` were removed in Prompt 06 (P04-F5; identities in `central_users` and each school's `users`). Failed jobs pruned after 7 days (Prompt 05, ADR 0008) |
| `devices`, `device_status_history` | CDB | §14.6.1, §9.2 device registry | Prompt 06 (ADR 0009 A15) | Only the §14.6.1 fields; user referenced by opaque reference; history append-only |
| School `users`, `roles`, `user_roles`, `mfa_factors`, `recovery_codes`, `login_events`, `user_sessions`, `password_resets` | SDB (tenant migration) | School identities (§16.3 domain 3) | Prompt 06 (ADR 0009) | One identity per person per school (Q-074); login events append-only |
| `tenants` | CDB | Tenant registry | Prompt 05 (ADR 0008) | Internal `id` (tenant_id, never shown), permanent `key`, `school_code` reference (FK from Prompt 10/12), `status` (§9.10.7), `plan_ref`. Further §9.10.7 lifecycle fields come in Prompt 13 |
| `tenant_databases` | CDB | Tenant registry (connection/assignment) | Prompt 05 (ADR 0008) | Host, port, database, own username, password encrypted with the app key, status, schema version, provisioning step, sanitized last error. Never serialized, logged or audited |
| `tenant_status_history` | CDB | A5-like (append-only) | Prompt 05 (ADR 0008) | Every status change with reason and actor (OFF-01). Model + triggers |
| `migrations` | SDB | Laravel | Prompt 05 | Each school records its own applied tenant migrations; the latest is copied to `tenant_databases.schema_version` |

Since Prompt 05 the school tables above (`audit_events`, `idempotency_keys`, `file_objects`) are created in every school database by `TenantProvisioner` / `tenants:migrate`, as that school's own MySQL user (IR-01). The central runtime user has no rights on any school schema.

## 3. Cross-tenant access

### 3.1 The four allowed services [DOC §9.2.1]

"Each is tenant-scoped per job, rate-limited where public-facing, and audited." [DOC §9.2.1]. **Common rules** for all four, from the document plus [REC]:

- One target tenant per connection, opened through the resolver with that tenant's credentials (IR-01).
- A code-level allow-list of tables and columns per service (Prompt 05 `CrossTenantService` [REC]).
- A platform audit entry for every cross-tenant connection.
- Any other cross-tenant connection throws and raises a security event (§18.1 monitoring).

**Built in Prompt 05 (ADR 0008):** `CrossTenantService` (exactly these four), `CrossTenantGateway::read()` (one school per call, audited in the platform and the school log) and `CrossTenantReader` (declared table and columns only; filters only). Each service's readable list is **empty** until its owning prompt declares it (16, 26, 28, 34/37), so every service currently reads nothing.

| | 1. Transfer Verification Service (TVS) | 2. Learner Identity Service (LIS) | 3. Reporting aggregation jobs | 4. Subscription synchronization |
|---|---|---|---|---|
| Source | §10.9.5, §10.9.3–10.9.4, §18.1, §9.2.1 | §10.2.2.A, C, D, G, §9.2.1 | §17.3, §8.6.2, §9.2.1, D-59 | §13.3, §13.6, §13.9, §13.13, §9.2.1 |
| Trigger | Receiving registrar enters transfer code + learner DOB | School registration (online, or server acceptance of an offline registration); identity review actions | Schedule, and on report preparation (§17.3) | Billing run at snapshot date; after each payment, verification, allocation or status change (§13.3 steps 2, 6) |
| Reads (from) | CDB: index row by HMAC(code) → issuing tenant, status, issue date, expiry. Sending SDB: **only the single packet record** linked to the valid code [DOC §10.9.5]. Also needed but not described as reads: consent state (§10.9.4; stored in SDB per §9.2), DOB to compare, transfer certificate PDF in sending FS (verified copy download, §10.9.5). See DQ-05. | Input arrives **from the calling school**: names and variations, DOB, sex, previous school and Student ID, guardian name and phone, existing Learner ID, external ID (§10.2.2.C). Reads the CDB registry. Whether it also reads candidate schools' SDBs (guardian fields are not in the registry) is **N14**. | One school SDB per job; **only the columns behind defined indicators** (enrollment, attendance, performance, progression, staff aggregates, infrastructure…; §17.1). The document does not list source columns: each indicator's source module and rule is fixed in its report definition (§8.6.2, §17.2), so the column allow-list is derived from definition versions (Prompt 34). Never: names, payroll, financial-category data (§17), HR disciplinary/performance (§10.10), welfare (§11.12). | One school SDB per job: per student, enrollment status on the snapshot date, Learner ID copy, School Student ID (§13.6). §9.2.1 says "subscription records only". Reading enrollment status is a tension: **DQ-04**. |
| Returns to caller | Packet preview to the receiving school only. Without consent, only "consent pending" (§10.9.4). Never search, never another record. | "No likely match" or a short list with masked minimal details (initials, birth year, previous school name); never another school's records (§10.2.2.C) | Nothing to schools; governance reads snapshots | — |
| Writes | CDB: code status → Completed; attempt log; platform audit. Receiving SDB: new pre-filled student (via the receiving school's own session). Sending SDB: attempt logged "in both schools' audit trails" (§10.9.5; a cross-tenant **write**, N7) and the completion notice (§10.9.5). | CDB: new Learner ID (locked sequence, §4), registration history row (tenant ref, Student ID, dates), review-queue flags. SDB of caller: Learner ID copy (written by the caller's own transaction). | CDB `reporting_snapshots` only: counts/rates by dimension, no names (§17.3). F5: stored raw or suppressed? | CDB: billing snapshot + charges (§13.6). SDB: **read-only copy tables only** (J7), never school accounts (§13.13). |
| Guards | Rate limit per receiving school and user; lockout after repeated failures (§10.9.5, §18.1). 30-day validity; revoked/expired/completed codes never reusable (§10.9.3). Consent check before release (§10.9.4). Holds never block it (§10.6.3). Works for suspended senders for unexpired codes (D-27). | Rate-limited, audited, tenant-scoped per call [REC; DOC §9.2.1 "audited"]. Never auto-merges (§10.2.2.C, §33.6). Merges are maker-checker (§10.2.2.G). | Suppression of counts 1–4 above school level through one shared step; complementary suppression (D-59). Completeness labels (§17.2). Governance never queries SDB live (§17.3). | Snapshot IM; later changes only via audited credits/adjustments (D-67). School users can never confirm a payment (§13.9). Overdue/suspended schools can always view and pay (§13.5). |
| Isolation rule | Reads exactly one packet row from exactly one tenant per valid code. The receiving user never receives a connection to the sending DB. | Reads the central registry; never returns another school's records; caller-scoped. | One tenant per job; read allow-list only; write snapshots only. | One tenant per job; read allow-list only; write copy tables only. |
| Isolation tests that must prove it | (a) Query spy: only the packet row (by PK) is read on the sending connection, with no other table or row. (b) Wrong DOB, expired, revoked, completed, unknown code, or missing consent → no packet data and an identical failure message. (c) Receiving user's session never holds sending-DB config. (d) Rate limit and lockout trigger. (e) Attempt logged centrally and in both schools (once N7 is answered). (f) A code from tenant A cannot release a packet of tenant B. | (a) School B cannot obtain A's student fields via match; only masked fields are returned (field allow-list test on the response). (b) No SDB connection is opened to any school other than the caller (unless N14 says otherwise). (c) Concurrency: no duplicate Learner IDs (§33.6). (d) Similar name + DOB never auto-matches. | (a) Job for A opens only A's connection (connection spy). (b) Selected columns ⊆ allow-list (SQL capture). (c) Snapshot rows contain no name/ID columns (schema test). (d) No governance request opens any tenant connection (Prompt 34). (e) Suppression property tests incl. subtraction and filter attacks. | (a) Sync for A reads only the allow-listed columns on A, and writes only A's copy tables. (b) School A never sees B's charges. (c) Parent sees own child only. (d) Copy tables are read-only to school users (no write route/policy). (e) No school-account table is touched (arch test: Finance never references Subscription, §10.6.8). |

### 3.2 Exceptional paths outside the four

"Only four … read across tenants **in normal operation**" (§9.2.1). The paths below are cross-database flows that are not among the four. Status: **Covered** = the document describes the flow explicitly. **Partly** = described, but placement/mechanism versus §9.2.1 is unclear. **Open** = not covered.

| Path | Direction | What the document says | Status |
|---|---|---|---|
| Audited support access by AfroLandTech staff | CDB-context → one SDB (read, possibly write) | "Support access only, audited" (§8.4, §8.4.1); "sole exception" (§16.2); platform audit (§18.1); support access is a granted platform permission (§16.1). "Visible to the school" is stated for **grants** (§8.6.6), not for support access; catalogue AUZ-05 asserts it. | Covered (audit). Visibility to school: Open (DQ-20) |
| Named-record governance grants (D-58) | Governance user → identifiable records in one SDB | Grant register, expiry, scope (school + record category), every access audited and **visible to the school** (§8.6.6). Read mechanism and where the school-visible log lives: silent. Conflicts with "sole exception" wording: N5. | Partly (N5, DQ-20) |
| Tenant DB export / scheduled backup / pre-deletion backup | Platform → one SDB (full read) | One school per export, queued, tenant-scoped, encrypted, two-person for manual (§19.1, D-45, D-46) | Covered |
| Provisioning, tenant migrations, archive, permanent deletion | Platform → one SDB (DDL/DML) | §9.3, §9.4, §9.10.8–9.10.9 (one DB per action, two-person deletion) | Covered |
| Verification-index writes on issue / status change | SDB → CDB (write minimal metadata) | "Every issued document is also registered in the central verification index" (§10.4.10); "index written on issue" (D-51 implications) | Covered (write); status-change propagation implied |
| Transfer index / reference / public status writes | SDB → CDB | Hashes in central index at issue (§10.9.8 step 7); public status visible (§15.9, step 13). Fields for public status beyond the index (school names, DOB check) unclear: N15 | Partly (N15) |
| Transfer completion notice to sending school; attempt logged in both schools | CDB/receiving → sending SDB (write) | "sending school notified (Notification Engine)" and "logged in both schools' audit trails" (§10.9.5) | Partly (N7; write into another tenant's DB is not described) |
| Inspection findings by DEO/County officer | Governance → SDB (write) + CDB summary | SDB (+CDB summary) (§29.A.2); school sees and responds (§11.13) | **Open (N23)**; Prompt 36 must not implement before an answer |
| Device owner-name lookup | Platform → one SDB (read user name) | "looked up from the school's database only when an authorized platform user needs it, and that lookup is audited" (§14.6.1) | Covered (explicit; outside the four) |
| Device registration and activity at sign-in | Session (SDB user) → CDB (write) | §14.6.1 (opaque user reference) | Covered |
| User departure signal for D-41 retention | SDB → CDB | "user's departure, whichever is later" (D-41); no mechanism | Open (DQ-16) |
| Feature states / entitlements consumed by schools | CDB read per request (cached per tenant) | §8.7.3. No push into the SDB is required; the school permission-catalog copy in the SDB is [REC] (Prompt 07) | Covered (read of CDB, not cross-tenant) |
| Feature deactivation impact preview; adoption and usage reports | Platform → SDB (read pending items, affected users, usage) | §8.7.2, §8.7.4; platform cross-tenant analytics "aggregate across school databases via the registry" (§17, §8.5 active-student counts) | Partly (DQ-03): treat as service 3 with defined indicators only? |
| Subscription pushes into SDB copy | CDB → SDB (write copy) | §13.3 step 2/6, §13.13 | Covered (service 4) |
| Payment initiation by school users and parents | SDB session → CDB (write pending payment) | §13.7, §13.9 | Covered |
| SMS reservation/consumption | SDB job → CDB ledger (write) | §12.5 | Covered |
| Emergency allowance per "academic term" | CDB ledger needs SDB term boundaries | §12.5, D-31 | Open (N8) |
| Learner identity merge re-linking | CDB → many SDBs? | "All school registrations, academic history references, and transfer history are re-linked to the surviving ID … School academic records are never moved" (§10.2.2.G). Whether SDB Learner ID copies are rewritten (a multi-tenant write) is silent | **Open (DQ-01)** |
| Repetition history across schools | Reads other schools' promotion records via Learner ID | "promotion history per learner (including repetition history across schools through the Learner ID)" (§10.4.13) | **Open (DQ-02)** |
| Platform notices to school administrators (lifecycle D-24, exports D-46, device actions D-42, feature notices §12.6, subscription notices) | Platform → SDB inbox; needs SDB admin contacts | Stated as required; mechanism silent; also for Suspended/Archived tenants | Open (DQ-14) |
| Online Learning storage usage | SDB/FS → CDB quota usage | §10.11.11 (quota usage central) | Covered |
| Per-school DB size monitoring | Platform → DB metadata | §19.2.4 | Covered (metadata only, [REC] information_schema, no row reads) |
| School directory for transfer destination | School → CDB (name, code, county, district) | §8.5 last paragraph | Covered (CDB read, not cross-tenant) |
| Public school website / document portal | Public → one SDB by host | §15.4 ("resolves to the school's tenant from its domain/subdomain") vs §15.10 / F6 | Partly (F6) |

---

## 4. Counters and sequences

### 4.1 Inventory

| Counter | Scope | Format | Store | Gap / reuse rule | Source |
|---|---|---|---|---|---|
| County code | Platform (per country [REC]) | 2-digit string `01`–`99` | CDB | Generated, never typed, never edited/reused/backwards; never derived from counts; initial load in AfroLandTech's order (EV-05) | [DOC §8.5] |
| District code | Per county | county + 3-digit seq; seq **001–099 only** (hard limit) | CDB | As above; refuse seq ≥ 100; warn near the limit (threshold silent) | [DOC §8.5, D-52, §33.6] |
| School code | Per district | district + 3-digit seq `001`–`999` | CDB | As above; behaviour at 999 silent (DQ-19) | [DOC §8.5] |
| AfroLandTech Learner ID | Network-wide, **one** sequence, never resets | `ALT-YYYY-NNNNNNNN` (YEAR informative) | CDB | Never reused (merged IDs stay "merged into"); allocated "inside a locked transaction"; gaps silent (DQ-22); overflow at 99,999,999 silent | [DOC §10.2.2.A, D-52] |
| School Student ID NNNN | Per school **and** admission year | `CC-DD-SSSS-YY-NNNN`, NNNN from 0001, width configurable for **new** IDs | SDB | Concurrency-safe; never reused even after the student leaves; server-only (never offline); prefix from codes at issue time; year semantics DQ-09; overflow without widening silent | [DOC §10.2.2.B, §14.4.2, D-52] |
| Document numbers | Per school, per document type pattern | School pattern (prefix, type code, academic year, running seq; e.g. `SCH-TR-2026-00045`) | SDB | Unique within the school; server at issuance; never offline; never reused; voided numbers stay in the registry with void reason (DQ-06). Reset per year: silent (DQ-07) | [DOC §10.4.10] |
| Memo reference | Per school pattern | e.g. `MEMO/PRIN/2026/014` | SDB | Assigned automatically; unique; never reused. Assigned at Draft or Issue: silent ([REC] at Issue) | [DOC §10.7.1] |
| Employee number | Per school pattern | School-configured | SDB | Server-generated; never reused. Re-hire behaviour silent | [DOC §10.10, §22.1] |
| Receipts, invoices, credit notes, purchase requests, POs, goods receipts, supplier bills, payment authorizations, payroll runs, payslips | Per school | Not specified | SDB | **Silent.** §9.9 provisions "document-numbering configuration" and §10.6.7 requires receipts, but no numbering rule is given for finance documents (DQ-24). [REC] same mechanism, never reused | — |
| Transfer reference number | Per transfer | Not specified | Hash in CDB | Used with DOB for public status (§15.9); format and entropy silent (N28). [REC] random, not sequential | [DOC §10.9.8 step 7] |
| Transfer code | Per issue | `TRF-XXXX-XXXX-XXXX` + check char, random, high entropy | Hash in CDB | **Not a counter.** Never derived from IDs or sequences; never reused; hash + final status kept permanently | [DOC §10.9.3] |
| Verification code, Access ID, PIN | Per document / credential | Random; verification codes ≥ 16 chars, unambiguous alphabet | Hashes | Not counters | [DOC §15.4.3] |
| Onboarding application reference + status code | Per application | Not specified | CDB | Status code is "secure" (§15.7); [REC] random reference | [DOC §15.7] |
| Offline provisional reference | Per device | "device code plus sequence" | Device (client) | Not official; never becomes the Student ID. "Device code" is not in the §14.6.1 field list (DQ-16) | [DOC §14.4.2] |
| Subscription payment references | Per payment | Provider reference + idempotency key unique | CDB | No duplicate transactions; AfroLandTech official receipt numbering: silent | [DOC §13.7, §13.11] |
| Report submission versions | Per report | Version number | CDB | Every version kept; resubmission = new linked version | [DOC §8.6.3] |
| Rule / template / structure / definition versions | Per school-year or per definition | Version number | SDB / CDB | New version applies forward only | [DOC §9.11.3, §10.4.8, §10.4.10, §8.6.2] |
| Emergency SMS allowance usage | Per school per academic term | Credits (integer) | CDB | 500 per term; renewed each term; not added to balance (term definition N8) | [DOC §12.5, D-31] |
| Installation ID, error reference, tenant_id | — | Random (UUID/ULID) | — | Not counters [REC] | [DOC §14.6.1, §30.3, §8.5] |

### 4.2 Locking strategy

The document fixes the *outcome* for codes, Learner ID and Student ID: a per-parent counter "incremented inside a locked transaction" (§8.5, §10.2.2.A) and "concurrency-safe" (§10.2.2.B). Everything below is **[REC]**, to be confirmed in the ADRs of Prompts 10, 16, 27, 29, 17, 23.

1. **Counter table, one row per scope.** For example `code_counters(scope_type, scope_key, next_value BIGINT UNSIGNED, max_value, updated_at)` with PK `(scope_type, scope_key)`, one table per DB. Fixed parents get their counter row created with the parent (district counter row inserted in the same transaction that creates the county). This avoids insert races and InnoDB gap-lock deadlocks on missing rows. Lazily scoped counters (Student ID per year, document type per year) are created with `INSERT … ON DUPLICATE KEY UPDATE next_value = next_value` inside the allocating transaction, then locked.
2. **Allocate and use in one transaction on the same DB.** `SELECT … FOR UPDATE` by PK, check the limit, insert the business row carrying the formatted code, update `next_value`, then commit. A rollback leaves no gap and no duplicate in committed data.
3. **Backstops.** A `UNIQUE` constraint on every code/ID column, plus `CHECK` constraints on sequence ranges (e.g. district `seq BETWEEN 1 AND 99`, school `1–999`) and on prefix consistency where the parent code is stored on the row.
4. **Never** use `MAX()+1`, `COUNT()`, an `AUTO_INCREMENT` value, or Redis `INCR` as the business sequence (§8.5 forbids count-derived sequences; auto-increment leaves gaps and is not scoped).
5. **Short locks.** No PDF rendering, HTTP/provider calls, SMS or file I/O while holding a counter lock. For documents, the number is printed on the PDF, so allocate the number and insert the registry row in a short transaction, then render. The handling of a failed render depends on DQ-06 (a void status).
6. **Deadlock / lock-wait handling.** Lock the counter row first, in a fixed order. Retry the whole transaction on deadlock (1213) or lock-wait timeout (1205), with a bounded number of attempts. Default `REPEATABLE READ` is fine because locking reads see the latest committed row.
7. **Cross-DB allocation (Learner ID in CDB, Student ID in SDB).** No distributed transaction exists.
   - The LIS call carries an idempotency key per registration attempt (IR-03).
   - The CDB commits the Learner ID and a registration-history row marked "pending school confirmation".
   - The SDB transaction inserts the student and allocates the Student ID.
   - A confirmation job (outbox) completes the central registration with the Student ID.
   - Retries return the same Learner ID. An unconfirmed Learner ID is never reused (gap policy: DQ-22).
8. **Restore reconciliation (DQ-10).** Restoring one SDB (RPO 1 h) or the CDB can move counters behind numbers already printed or recorded elsewhere (central registrations, verification index, printed certificates). Before a restored tenant reopens for writes, fast-forward each counter to at least the highest value evidenced outside the restored DB (CDB registration history and index for SDB restores; school copies for CDB restores) and block issuance until done.

### 4.3 Required concurrency tests

Tests use **separate DB connections and processes**, not a loop on one connection.

| Test | Counters | Source of obligation |
|---|---|---|
| 50 parallel creations in one scope → 50 distinct, contiguous values; no unique violation | county, district, school, Learner ID, Student ID, document, memo, employee, receipt | §33.6 (codes, Learner IDs, Student IDs); §10.4.10, §10.7.1, §10.10 |
| Parallel creation in different scopes does not block or interleave (two districts, two schools' Student IDs, two years) | district, school, Student ID | §8.5 "independently within each parent" |
| Limit under contention: two parallel creations at seq 98 → one gets 99, one refused; 100th district always refused | district | D-52, §33.6 |
| Rollback after allocation (forced exception) → counter unchanged, value reissued to the next caller, never duplicated | all SDB/CDB counters | §8.5, §10.2.2 |
| Deactivated parent/record keeps its code; counter never moves backwards | county, district, school | §8.5 |
| Width change applies to new Student IDs only; existing IDs unchanged | Student ID | §10.2.2.B |
| Redistricting does not change issued Student IDs or the school code | Student ID, school | §8.5 D-39 |
| Offline sync race: two devices sync simultaneously → server-only IDs, no duplicates; retried idempotency key → no second ID | Student ID | §14.4.2–14.4.3 |
| LIS idempotent retry returns the same Learner ID | Learner ID | [REC] §4.2 item 7 |
| Post-restore fast-forward test | all | DQ-10 [REC] |

---

## 5. Append-only and immutable families

| Family | Rule | Source | Allowed change |
|---|---|---|---|
| School and platform audit logs; deletion audit log | Append-only / immutable | §33.2, §8.7.4, §9.10.7, §18.1 | None |
| Grade change records | Append-only; not editable/deletable by school users | §10.4.9, §18.2 | None |
| Finalized grades, approved promotion outcomes, locked structures, locked formula/rule years | Immutable except via the correction workflow, which creates new records | §10.4.6, §10.4.8, §9.11.4–9.11.5 | Correction records only |
| Vacation-school results | Separate type; never overwrite the original | §10.4.8 | None |
| Issued Document Registry; stored issued PDFs | Immutable; reissue = new entry superseding the old | §10.4.10, §18.2, §24 | Status (Superseded/Revoked/Expired), "affected by later grade change" flag |
| Document verification index | Minimal metadata only | D-51 | Status |
| Issued memos | Immutable; correction = new memo | §10.7.1 | Per-recipient status rows; withdrawn flag (original retained) |
| SMS credit ledger | Append-only; never edited | §12.5 | None (reversals are new entries) |
| Exchange rates (school and platform) once used | Never edited; new rate entered | §10.6.2, D-35 | None |
| Monetary records | Never re-converted; original amount/currency/rate preserved permanently; corrections by reversal/adjustment | §10.6.2, §13.11, §10.6.8 | None (reversal rows) |
| Billing snapshots and generated charges | Never silently altered | §13.6, D-67 | Controlled credits/adjustments |
| Locked payroll periods | Never edited; adjustments in a later period | §11.8 | None |
| Transfer packet snapshot | Fixed at approval | §10.9.2 | None |
| Transfer code hashes + final status | Kept permanently | §10.9.3 | Status until final |
| Report submissions (submitted versions), definition versions | Frozen; every version kept | §8.6.2, §8.6.3 | Transition rows |
| History families (location, district assignment, governance assignments, feature activation, device status, sponsor assignments, category assignments, hold events, consent and withdrawal, identity original/corrected values and merges, export history, grant access log, publication records, ID card issuance, fund approval history, notification delivery attempts) | History kept | §8.8.2, D-39, §8.6.4, §8.7.2, §14.6.1, §10.3.1, §10.6.1, §10.6.3, §10.9.4, §10.2.2.G, §19.1, §8.6.6, §15.10, §11.7, §10.6.5, §10.4.9 | Effective-to dates on prior rows only |
| Accounting balanced postings | Append-only | [REC] (§10.6.6 is silent on immutability) | Reversal postings |

**Enforcement [REC]** (Prompt 04 ADR for the mechanism):
1. The model base class throws on `update`/`delete`. No update or delete routes or Livewire actions exist.
2. DB privileges: the tenant app user (IR-01) gets `INSERT, SELECT` only on append-only tables. Where only a status may change, use MySQL **column-level** privilege `GRANT UPDATE (status, status_changed_at) ON …`.
3. Optional `BEFORE UPDATE/DELETE` triggers that `SIGNAL` as a second line of defence.
4. §9.10 Permanent Deletion runs under a separate, privileged deletion identity (drop/purge per classification). Append-only grants must not block lawful deletion, and the deletion identity is used only by the two-person-approved job (§9.10.8).
5. Tests: update/delete attempts fail at model, policy and DB-privilege level.

**As built in Prompt 04 (ADR 0005 A3–A5):** layers 1 and 3 exist for `audit_events` (model and query builder throw; `BEFORE UPDATE/DELETE` triggers signal). Layer 2 (privileges) is not yet possible: the app user holds database-level grants, from which MySQL cannot subtract a table privilege. Prompts 38/39 split the migration and runtime users and then apply point 2; until then the triggers are the database-level control.

---

## 6. Money, files, identifiers and hashes

### 6.1 Money and currency

| Rule | Detail | Source |
|---|---|---|
| Never float | No `FLOAT`/`DOUBLE` for money, rates or percentages | CLAUDE.md rule 5 (no float is stated as a project rule; the document requires preserved exact amounts, §10.6.2, §13.11) |
| Column types [REC] | Amounts `DECIMAL(19,4)`; currency `CHAR(3)` ISO 4217 (`LRD`, `USD`); exchange rate `DECIMAL(18,8)`; percentages `DECIMAL(7,4)`. Display and posting rounding comes from per-currency school configuration | §10.6.2 (rounding per currency is school-configured) |
| Every monetary record stores | original amount + currency; rate reference **and** value where converted; converted amount in operating currency on that date | §10.6.2 |
| Cross-currency payment | tendered amount + currency, credited amount + invoice currency, rate; split payment = two lines on one receipt | §10.6.2 |
| Invoice lines | gross, category adjustment, net | §10.6.1 |
| Subscription (CDB) | USD default; LRD payment stores LRD received, rate ref/value/effective time, USD credited | D-35, §13.6 |
| Prices | Never in code or seed data; CDB configuration entered by AfroLandTech (no billing until a rate exists) | D-32, D-34, §13.5 |
| SMS credits | Integer quantities, not money; signed (negative balance under emergency allowance) | §12.5, D-31 |
| Grades | Not money. [REC] `DECIMAL` too, to keep ranking ties exact | §10.4.5 |

### 6.2 Binary and file rule

- No `BLOB`/`BINARY`/`VARBINARY` file content in MySQL [DOC §10.11.4, §10.11.15]. Prompt 04 adds an arch test with an empty allow-list. [REC] Hashes are therefore stored as hex `CHAR(64)`, not `BINARY(32)`, to keep that test simple.
- FS metadata per file: owner, permission key, SHA-256, size, MIME, lifecycle state, retention class [DOC §10.11.4; Prompt 04].
- Files covered: photos (students, staff, principal, school), signature/seal images, consent and transfer scans, qualifications, contracts, supplier and fund documents, report attachments, memo attachments, issued PDFs, learning materials, recordings, website assets, ID-card print files, tile assets.
- Large free text: not specified. [REC] Keep in MySQL `TEXT` unless it is a file.

### 6.3 Identifiers as strings

| Identifier | Type [REC] | Notes |
|---|---|---|
| County / district / school code | `CHAR(2)` / `CHAR(5)` / `CHAR(8)`, `ascii_bin`, UNIQUE | Strings, leading zeros kept [DOC §8.5] |
| Learner ID | `CHAR(17)`, UNIQUE (CDB) | `ALT-YYYY-NNNNNNNN` [DOC §10.2.2.A] |
| School Student ID | `VARCHAR(24)`, UNIQUE per SDB; store admission year as `SMALLINT` too | 18 chars at width 4; widening allowed [DOC §10.2.2.B] |
| Document, memo, employee numbers | `VARCHAR(64)`, UNIQUE per SDB (document: unique within the school across types, since patterns could collide) | [DOC §10.4.10, §10.7.1, §10.10] |
| Phone numbers | E.164 string | [REC] |
| Cross-DB references | `tenant_id` + row ULID, `CHAR(26)`, no FK | [REC] P12 |

Pitfalls [REC]:
- In PHP, a numeric-looking string array key such as `"10001"` becomes an integer key (`"06001"` stays a string). Never key arrays by code without care, and never cast codes to int.
- JSON must emit codes as strings.
- XLSX exports must write codes and IDs as text cells. CSV opened in spreadsheet software drops leading zeros; document this in export help.
- Use `ascii_bin` collation for codes and hashes (exact, case-sensitive). Use `utf8mb4_0900_ai_ci` for names.

### 6.4 Hashes of codes

| Value | Stored as | Source | Hash type [REC] |
|---|---|---|---|
| Transfer code | One-way hash in CDB index; no plaintext anywhere at rest | §9.2, §10.9.5 | HMAC-SHA-256 with server pepper, key-version column |
| Transfer reference number | Hash in CDB | §10.9.8 step 7 | HMAC-SHA-256 |
| Document verification code | Hash in CDB index; school registry storage DQ-08 | §15.8, §18.1, §18.6 | HMAC-SHA-256 |
| Document number (in index) | Hash in CDB | §15.8 | **HMAC required**: numbers are sequential, so an unkeyed hash is brute-forceable. The lookup key is the (number-hash, code-hash) pair, because numbers are unique only within a school (DQ-07) |
| Document Access ID | Hashed (SDB) | §15.4.2 | HMAC (lookup) |
| PIN | Hashed (SDB) | §15.4.2 | Slow password hash (Argon2id/bcrypt), verified after Access ID lookup |
| Onboarding status code | Hashed (CDB) | §18.6 | HMAC |
| MFA recovery codes | Hashed | §18.5 | Password hash |
| Device user reference | Opaque | §14.6.1 | HMAC(tenant_id, user_id) |

Pepper/key handling follows §18.5 key management (outside repo and backups, rotation). **Rotation breaks lookups**, so store `key_version` and re-hash on use or dual-lookup during rotation. Encrypted sensitive fields (§18.5: identity documents, payment details, MFA secrets; DB credentials §9.3) are not searchable. Where search is needed, add an HMAC "blind index" column [REC].

### 6.5 Time [REC]
Store UTC. Liberia is UTC+0 with no DST. "30 calendar days" (§10.9.3) and D-20 day counts are computed in UTC dates; tests freeze time (rules/50-testing).

---

## 7. Retention summary

| Item | Rule | Source | Gap |
|---|---|---|---|
| Category 1 (deletable) | Deleted at Permanent Deletion (earliest day 120 after Cancelled, two-person approval), after exports offered and pre-deletion backup; deletion audit + verification | §9.10.1–9.10.2, §9.10.4–9.10.5, §9.10.8, D-20, D-21 | Examples only: day-to-day academic records, attendance, homework, internal chat, notice board, non-financial communication logs, website content. Every other family is unassigned. "Academic records" deletion is blocked in production until EV-01 |
| Category 2 (retained) | Kept in a "restricted, tenant-scoped archive", inaccessible to the school, until its own period ends; interim **never deleted** | §9.10.4, §9.10.2, §9.10.6 | Archive location/format undefined once the SDB is deleted (N6). Examples: subscription/settlement history, signed agreements, statutory records once confirmed |
| Category 3 (backups) | Age out under backup policy: daily 14 days, weekly 8 weeks, monthly 12 months | §9.10.4, §19.3 | A restore can re-introduce deleted or anonymised data; [REC] re-apply deletions and anonymisation after any restore |
| Pre-deletion backup | "per Section 9.10" | §19.3, §9.10.5 | Circular, no period (N26) |
| Manual tenant export files | Backup retention unless a shorter expiry is set; expired files deleted, deletion logged | §19.1 | — |
| Device records | 12 months after last contact or user departure (later wins), then anonymised; aggregates kept; device audit entries follow audit retention | D-41, §14.6.3 | Departure signal (DQ-16); audit retention undefined (N27) |
| IP addresses in security logs | "normal retention (Section 18)" | §14.6.1 | Not defined in §18 (N27) |
| Audit logs (platform, school) | "Always retained" on deactivation | §8.7.4, §33.2 | No period; status at Permanent Deletion unclear (N27, DQ-12) |
| Document verification index | Category 2; retained after offboarding until legal end date; interim indefinite | D-26, D-51, EV-18 | End date |
| Transfer code hashes + final status | Permanent | §10.9.3 | Reference hashes and public status records: silent |
| Subscription records (CDB) | Category 2; at least the accountant-confirmed period; interim never deleted | §9.10.6, EV-17 | — |
| SMS credit ledger | — | §12.5 | Silent |
| Learner Identity Registry and registration history | — | §10.2.2 | Silent (DQ-17); personal data of minors held centrally after a school leaves |
| Governance reports, snapshots, grants and access logs | "Closed … history retained" | §8.6.3 | No period |
| Learning materials and recordings | School-set retention; authorized deletion with audit; automatic deletion of recordings at retention end | §10.11.4, §10.11.12 | Default values are school configuration |
| Onboarding applications (incl. declined), verification attempt history | — | §15.7, §15.8 | Silent |
| Offline device copies | Removed on server acceptance; cleared on revoke | §14.4.4, §14.6.3 | — |
| Feature-deactivated module data | Never deleted; retention and export jobs continue in Read-only | §8.7.4, D-04, D-66 | — |

---

## 8. Open questions

### 8.1 Existing candidates this plan depends on (lead reviewer's list)

| Ref | Topic (short) | Affects |
|---|---|---|
| N2 | One "Suspended" status for cancellation and non-payment; D-27 code issuance | A1, H2 |
| N5 | "Only cross-tenant path" (§10.9.5, §18.1) vs four (§9.2.1) vs D-58 grants | §3 |
| N6 | Where the Category 2 archive lives after the SDB is deleted | §7, A9 |
| N7 | Attempt logged in both schools' audits; unknown code has no sending school | H4, §3.1 |
| N8 | "Per academic term" for emergency allowance | I2 |
| N10 | Scheduled SMS reserve time | I2 |
| N14 | LIS guardian-field matching: source of the fields | §3.1 service 2 |
| N15 | Public transfer status needs DOB and school names not in the index | H3 |
| N16 | QR target after school website goes offline | G4 |
| N17 | Masked name on school page vs central | G4 |
| N23 | Inspection writes from governance into SDB | B11 |
| N26 | Pre-deletion backup retention circular | A10 |
| N27 | Audit-log retention undefined | A5, A11 |
| N28 | Transfer code/reference entropy | §4.1 |
| N30 | Principal one account in two domains; identity linkage | D4 |
| N31 | Export delivery while login suspended | A8 |
| N40 | Offline roster index minimisation | E6 |
| F5 | Snapshots stored raw or suppressed | B9 |
| F6 | Microsites and the publication store | N1, N2 |

### 8.2 New questions from this plan

Each row gives the question, § references, options, and a proposed safe default. None is resolved here.

| ID | Question | § | Options | Proposed safe default |
|---|---|---|---|---|
| DQ-01 | Does a learner merge rewrite the Learner ID copy in each affected school DB (a multi-tenant write outside the four services)? | §10.2.2.G, §9.2.1 | (a) Central alias only: old ID resolves to the survivor in the CDB, SDB copies untouched; (b) audited push job per affected SDB | (a): no SDB writes; all lookups resolve through the central "merged into" chain |
| DQ-02 | "Repetition history across schools through the Learner ID" needs other schools' promotion outcomes. Which service provides it? | §10.4.13, §9.2.1 | (a) Show only this school's records plus central registration history (schools, dates); (b) add promotion outcome to the central registry (would change Table 15's "never contains"); (c) new cross-tenant read | (a) |
| DQ-03 | Are the feature-deactivation impact preview and platform adoption/usage analytics a form of service 3 (defined indicators, counts only)? | §8.7.2, §8.7.4, §17, §8.5 | (a) Yes, counts via aggregation; (b) separate audited read path | (a): counts only, no row data to platform screens |
| DQ-04 | Is reading per-student enrollment status, Learner ID and Student ID within "subscription records only"? Do central charges hold student names? | §9.2.1, §13.6, §13.7 | (a) Yes, IDs only, no names centrally; (b) names copied centrally | (a); platform finance sees names only through support access |
| DQ-05 | The packet has no Learner ID (§10.9.2), but completion requires the same Learner ID (§10.9.8 step 11). The TVS must also read consent state and compare DOB, which are not "only the packet record". | §10.9.2, §10.9.4, §10.9.5, §10.9.8 | (a) Learner ID from the central registry via (sending tenant, sending Student ID); consent state mirrored as an index status; (b) add both to the packet row | (a): no change to packet contents |
| DQ-06 | "Voided numbers remain in the registry with their void reason", but the status model has no Void/Voided status. | §10.4.10 | (a) Add a Voided status; (b) voided = Revoked | Model Voided as a distinct registry state pending the answer; never delete the row |
| DQ-07 | Document numbers: reset per academic year? Unique across types? The central index hashes the number, which is not unique across schools. | §10.4.10, §15.8 | — | Never reset unless the pattern contains the year; unique per school across types; index lookup uses (number-hash, code-hash) |
| DQ-08 | Does the school registry store the verification code in plaintext ("a random verification code", §10.4.10) or hashed ("stored as hashes", §18.1, §18.6)? | §10.4.10, §18.1, §18.6 | — | Hash only; plaintext exists only on the printed/stored PDF |
| DQ-09 | Learner ID YEAR and Student ID YY: calendar year or academic year? Capture date or server acceptance date (offline)? | §10.2.2.A–B, §14.4.2 | — | Calendar year of server acceptance (UTC); full year stored |
| DQ-10 | After a single-school or central restore, counters can roll back behind already-issued IDs and numbers ("never reused"). Approve a reconciliation step before reopening? | §19.3, §8.5, §10.2.2, §10.4.10 | — | Block issuance until counters are fast-forwarded from external evidence (§4.2 item 8) |
| DQ-11 | D-22 "immediately" with catalogue OFF-07 "same transaction": the CDB publication state and the SDB website flag cannot share one transaction. | §9.10.6, §15.6, D-22 | — | CDB tenant status is the gate the renderer checks; the SDB flag follows idempotently. Correct the OFF-07 wording |
| DQ-12 | Are school audit logs deleted at Permanent Deletion (they live in the SDB, §9.10.9) despite "audit records are always retained" (§8.7.4)? Which category? | §8.7.4, §9.10.4, §9.10.9 | — | Treat as Category 2 (never deleted) until answered |
| DQ-13 | Where do unapproved profile drafts and moderation copies live? The publication store must never hold unapproved fields; §29.A.3 says SDB; Prompt 33 plans a central `profile_drafts`. | §15.6, §9.2.1, §29.A.3 | — | Draft in the SDB; submitted copy in a separate central moderation table, never in the publication store |
| DQ-14 | How do platform notices (D-24, D-42, D-46, §12.6) reach school administrators, whose contacts and inbox are in the SDB, including when the tenant is Suspended or Archived? | §9.10.6, §14.6.3, §19.1, §12.6 | — | Audited platform job writes one inbox item per tenant via the resolver; email/SMS to the Principal contact held in the CDB profile |
| DQ-16 | D-41 "user's departure" needs an SDB → CDB signal. "Device code" for offline references (§14.4.2) is not in the device field list (§14.6.1). | D-41, §14.4.2, §14.6.1 | — | Use last contact only until a departure event is defined; device code = an installation-scoped short code [REC] |
| DQ-17 | Retention of central personal data after a school is deleted: learner registry and registration history, subscription snapshots with student refs, Principal contacts, governance reports. | §10.2.2, §13.12, §8.5, §8.6.3 | — | Never delete until legal review (fold into EV-01) |
| DQ-19 | Behaviour at code limits other than districts: 100th county, 1000th school, Student ID NNNN exhaustion without widening, Learner ID overflow. Warning threshold? | §8.5, §10.2.2 | — | Refuse at the limit with an alert; warning threshold is platform configuration |
| DQ-20 | Is support access visible to the school (catalogue AUZ-05 says so; the document says "audited")? Where is the school-visible log for support and D-58 grant access held? | §8.4, §8.6.6, §16.2 | — | Central record exposed to the school through a tenant-filtered view; no writes into the SDB |
| DQ-22 | Are gaps in the Learner ID sequence acceptable when a registration fails after central allocation? | §10.2.2.A, D-52 | — | Allowed; the unconfirmed ID is marked and never reused |
| DQ-24 | Do receipts, invoices, credit notes, POs, payroll runs and payslips fall under the §10.4.10 numbering rules (pattern, never reused)? | §9.9, §10.6.7, §10.4.10 | — | Apply the same never-reused per-school counter |

(DQ-15, DQ-18, DQ-21 and DQ-23 were folded into N8, P14 [REC], H3/N15 and B1 respectively, and are not used.)
