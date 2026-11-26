# Open questions for AfroLandTech

Conflicts, ambiguities and gaps are recorded here and never resolved silently (governance rule 1). Until AfroLandTech answers, the programme applies the **proposed safe default**, labelled in code and ADRs as an implementation recommendation, never as a product decision.

§ numbers refer to architecture v1.4. "Needed by" is the first prompt that cannot finish correctly without an answer. Questions marked **Phase 0** affect Prompts 02–11.

Sources of the Prompt 01 questions: the lead review (notes N1–N44 and figure findings F1–F9 in `docs/evidence/PROMPT_01/review-notes.md`), the three catalogue partitions, the two prompt reviews, `docs/security/security-authorization-plan.md` (SN-01–SN-20) and `docs/database/data-ownership.md` (DQ-01–DQ-24). Duplicates were merged; each row lists its source tags.

## Prompt 00 questions

| # | Raised | Question | Interim behaviour | Status |
|---|---|---|---|---|
| Q-001 | Prompt 00, 25 Nov 2026 | Prompt 00 task 5 has the agent create `docker/secrets/*.txt`, but `guard-files.sh` says secret files are never created by the agent. Which rule stands for later prompts? | AfroLandTech authorised the agent to run `make init` for Prompt 00 only. | Open for later prompts |
| Q-002 | Prompt 00, 25 Nov 2026 | `guard-bash.sh` blocks the word `rsync` even for local copies, but Prompt 00 task 4 uses it. Should the hook allow local use? | Used a local no-overwrite copy instead. Hook unchanged. | Open |
| Q-003 | Prompt 00, 25 Nov 2026 | Prompt 00 §16 requires Ubuntu 24.04; the machine runs 26.04.1. | AfroLandTech approved continuing (ADR 0001). Should the prompt text be updated? | Open (text only) |
| Q-004 | Prompt 00, 25 Nov 2026 | Node 22 reaches end of life on 30 April 2027. Approve moving to a newer LTS in Prompt 03 or 09? | Node 22.23.5, as Prompt 00 names. | Open |

## Prompt 01 questions (raised 26 November 2026)

Columns: question · § · options · proposed safe default · owner · needed by · sources.

### A. Tenancy, cross-tenant access and offboarding

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-005 | **Paths outside the "four services".** §9.2.1 allows exactly four cross-tenant readers (and §10.9.5/§18.1 even say the Transfer Verification Service is the *only* one). The document also requires: audited support access (§8.4), named-record grant reads (§8.6.6), the device owner-name lookup (§14.6.1), tenant export, backup and provisioning (§19.1, §9.3), inspection findings written by DEOs (§11.13, §29.A.2), learner merges re-linking records (§10.2.2 G), the feature-deactivation impact preview and adoption reports (§8.7.4, §8.5), and platform notices into school inboxes. How are these classed? | 9.2.1, 10.9.5, 18.1, 8.4, 8.6.6, 14.6.1, 19.1, 11.13, 10.2.2 G, 8.7.4 | (a) one audited "platform operation" class, separate from the four normal-operation services; (b) each becomes an explicit fifth+ service | (a): the four services stay the only *normal-operation* readers; every other path is an explicit, permission-gated, audited platform operation on one tenant. Prompt 05's guard allows only these named paths | Chief architect + AfroLandTech | **Phase 0** (05) (**Phase 0**) | N5, N23, SN-04, DQ-01, DQ-03 |
| Q-006 | **Billing snapshot source.** The snapshot needs each student's enrollment status, Learner ID and Student ID from every school DB, but subscription synchronization is limited to "subscription records only". Which service reads them, and may central charges hold student names? | 9.2.1, 13.3, 13.6, D-67 | (a) subscription sync reads those fields only; (b) aggregation job; (c) the school pushes its list | (a), limited to status + the two IDs, no names centrally, tenant-scoped and audited; ADR before Prompt 26 | AfroLandTech | 26 | C1, B1, DQ-04 |
| Q-007 | **Cancellation dates.** §9.10.7 calls the cancellation date "when cancellation was requested — starting point", but D-20 counts from Cancelled status. When does a request become Cancelled? | 9.10.1, 9.10.2, 9.10.7, D-20 | — | Store both dates; count the 120 days from the Cancelled-status timestamp; the platform sets Cancelled explicitly | AfroLandTech | 13 | N1 |
| Q-008 | **Two kinds of "Suspended".** Cancelled/Access Suspended (§9.10.1) and non-payment suspension (§13.5) share one status. D-22 (website offline) and D-27 (no new transfer codes) must not fire on non-payment, which never blocks a legally required transfer. | 9.10.7, 13.5, D-22, D-27 | — | Separate statuses (or a reason field); D-22 and D-27 apply only to offboarding | AfroLandTech | 13 | N2 |
| Q-009 | **Category 1 academic records before legal review.** §9.10.4 makes day-to-day academic records deletable at day 120; §9.10.6 and §26.2 say missing legal periods block production deletion of academic records. | 9.10.4, 9.10.6, 26.2 | (a) delete; (b) hold | (b): hold academic records until EV-01; other Category 1 data follows D-20 | Legal counsel | 13 | A1 |
| Q-010 | **Where Category 2 data lives after the school DB is deleted**, and whether school audit logs ("audit records are always retained", §8.7.4) are deleted with it. | 9.10.4, 9.10.9, 8.7.4 | — | Category 2 and school audit kept in a restricted, encrypted, tenant-scoped archive; nothing deleted until answered | AfroLandTech | 13 | N6, DQ-12 |
| Q-011 | **Requester of a system-raised deletion request** (§9.10.8 "the requester cannot be one of the approvers") and whether a learner unmerge is two-person. | 9.10.8, 10.2.2 G | — | The person who confirms the scheduled request is the requester; two further distinct approvers; unmerge is two-person | AfroLandTech | 13, 16 | A3, SN-10 |
| Q-012 | **Exports while access is suspended.** Exports are offered at the Grace and Final Warning stages, while the school's login is suspended. How does the school receive them? | 9.10.5, 9.10.1 | — | Delivered to the Principal and administrator of record through a time-limited, audited link issued by the platform | AfroLandTech | 13 | N31 |
| Q-013 | **Pre-deletion backup retention.** §19.3 says "per Section 9.10"; §9.10.5 says "per Section 19". No period is set. | 19.3, 9.10.5 | — | Keep until EV-01 closes; never shorter than the monthly backup retention (12 months) | AfroLandTech | 13 | N26 |
| Q-014 | **Audit-log retention** is referenced (§14.6.3, §14.6.1) but never defined. | 14.6.1, 14.6.3, 18 | — | Never delete audit records until set | Legal counsel | 04 (**Phase 0**) | N27 |
| Q-015 | **Central personal data after a school is deleted**: learner registry and registration history, subscription snapshots, Principal contacts, governance reports. | 10.2.2, 13.12, 8.5, 8.6.3 | — | Never delete until legal review (fold into EV-01) | Legal counsel | 13 | DQ-17 |
| Q-016 | **Cancelled-school public pages.** D-22 says "in the same transaction", but the website flag (school DB) and the directory (central publication store) are in different databases. | D-22, 9.10.6, 15.6 | — | The central tenant status is the gate every public renderer checks; the school-side flag follows idempotently. Catalogue OFF-07 keeps the D-22 wording until confirmed | Chief architect | 13 | DQ-11 |
| Q-017 | **What a school "initiates" for backup, restore and export (29.C SA = I)**, given §8.4 says schools never export the full database. | 29.C, 8.4, 19.1, D-47 | — | Structured export and restore *requests* only; raw export stays disabled (EV-16) | AfroLandTech | 13 | A6 (cat.) |

### B. Identity, codes and counters

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-018 | **Guardian fields in identity matching.** Matching uses guardian name and phone, but the central registry holds no guardian data. Does the service read them from candidate school DBs on demand? | 10.2.2 A, 10.2.2 C, 9.2.1 | (a) read on demand, matching fields only; (b) store hashed guardian phone centrally | (a), audited, fields only | AfroLandTech | 16 | N14 |
| Q-019 | **Repetition history "across schools through the Learner ID"** needs other schools' promotion outcomes, which the registry does not hold. | 10.4.13, 10.2.2 A | (a) this school plus registration history only; (b) add outcomes centrally | (a) | AfroLandTech | 22 | A9 (prompts), DQ-02 |
| Q-020 | **Learner merges**: is the Learner ID copy in every affected school DB rewritten? | 10.2.2 G | (a) central alias only; (b) audited push per school | (a) | AfroLandTech | 16 | DQ-01 |
| Q-021 | **Years in IDs.** Learner ID YEAR and Student ID YY: calendar or academic year? Capture date or server acceptance (offline)? | 10.2.2 A–B, 14.4.2 | — | Calendar year of server acceptance; full year stored | AfroLandTech | 16 | DQ-09 |
| Q-022 | **Limits other than districts**: 100th county, 1000th school, NNNN exhaustion, Learner ID overflow; warning threshold; and gaps when a registration fails after central allocation. | 8.5, 10.2.2, D-52 | — | Refuse at the limit with an alert; threshold is configuration; gaps allowed, never reused | AfroLandTech | 10, 16 (**Phase 0**) | DQ-19, DQ-22 |
| Q-023 | **Counters after a restore** can roll back behind IDs and numbers already issued ("never reused"). | 19.3, 8.5, 10.2.2, 10.4.10 | — | Block issuance after a restore until counters are moved forward from external evidence | Technical lead | 11 (**Phase 0**) | DQ-10 |
| Q-024 | **Stale district range.** §8.5's diagram text says districts are "county + 001–999"; D-52 limits a county to 99. | 8.5, D-52 | — | D-52 governs (001–099); request a text correction in the next document version | AfroLandTech | 10 (**Phase 0**) | N18 |
| Q-025 | **Two level lists.** School levels in the onboarding profile (Primary, Junior High, Semi-Senior High, Senior High, Kindergarten) differ from academic levels (ECE, Kindergarten, Primary, JSS, SSS, Alternative, TVET). One list or two? | 8.5, 10.3.2 | — | Two platform-managed lists, mapped by AfroLandTech; neither hardcoded | AfroLandTech | 10, 15 (**Phase 0**) | N19 |
| Q-026 | **Duplicate-school check.** Figure 6 shows a "duplicate school check" during onboarding validation; the text never mentions one. | 8.5, Figure 6 | — | Warn on a similar name in the same district; never block | AfroLandTech | 12 | F1 |
| Q-027 | **Default academic structure at provisioning** (§9.9) when §9.11.1 forbids a hardcoded hierarchy. | 9.9, 9.11.1, 10.3.2 | — | An empty draft plus a setup-checklist item; nothing active until the school confirms | AfroLandTech | 12 | A5 (cat.), A5 (prompts) |

### C. Academic

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-028 | **Extra grade-sheet outputs.** §10.4.4 forbids variants beyond three grade sheets; §10.4.11 allows extra outputs such as a component breakdown sheet. | 10.4.4, 10.4.11 | — | Extra *reports* allowed, never named or treated as grade sheets | AfroLandTech | 21 | N3 |
| Q-029 | **Example numbers are not test data.** The Periodic Grade Sheet averages (78.7, 72.9) cannot both come from one formula, and School A's formula can exceed 100. | 10.4.3, 10.4.4 B | — | Golden tests use AfroLandTech-supplied or self-consistent fixtures, never these examples | AfroLandTech | 20 | N4 |
| Q-030 | **Structures without semesters.** The annual formula combines Semester 1 and 2 results, and final exams attach to semesters, but a school may use Terms 1–4. | 9.11.1, 9.11.2, 10.4.3 | — | Final exams attach to a school-chosen structure level; the annual formula takes any number of inputs | AfroLandTech | 15, 20 | N9 |
| Q-031 | **"Academic term" for the emergency SMS allowance** when the structure is school-configured. | 12.5, D-31 | — | The top-level period below the academic year; a school without one uses the academic year | AfroLandTech | 18 | N8 |
| Q-032 | **Exam scheduling.** Examination Management includes scheduling and depends on Timetable (§21), but no prompt builds an exam schedule. | 10.4, 21 | — | A minimal exam schedule in Prompt 20 (proposed amendment) | AfroLandTech | 20 | B7 |
| Q-033 | **Ranking scope** is configurable (§22) but only class scope is defined. | 10.4.5, 22 | — | Class scope only | AfroLandTech | 21 | B4 |
| Q-034 | **K-II graduation**: graduates leave active rosters and billing, yet K-II graduates continue at the same school. | 10.4.10, 10.2.3 | — | Answered by §10.4.10 ("K-II graduation does not end enrollment"): record the event and certificate; enrollment and billing unchanged. Kept for confirmation only | AfroLandTech | 22 | B2 |
| Q-035 | **Parents and Phase 2 notices.** Finalized grade changes notify parents in Phase 2, before the Parent Portal and PWA (Phase 4). | 10.4.9, 27 | — | Store in-app notices; send SMS where the school enabled it; portal delivery shown as pending | AfroLandTech | 21 | A7 (prompts) |
| Q-036 | **School academic reporting** (§27 Phase 2) has no owning prompt. | 27, 17 | — | Prompt 22 builds school academic and examination reports; 37 consolidates | AfroLandTech | 22 | A8 (prompts) |

### D. Documents, verification and transfers

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-037 | **Second approval for transcripts and diplomas**: optional for the school (§10.4.10) or mandatory (§18.5, D-60)? | 10.4.10, 18.5, D-60 | — | Mandatory | AfroLandTech | 27 | B1 (cat.), SN-12 |
| Q-038 | **QR target after offboarding.** The QR links to the school's verification page, which goes offline at Cancelled (D-22), while verification continues centrally (D-26). Also: can graduates of a cancelled school still *retrieve* documents? And a QR carrying the code in a GET URL leaks it to logs. | 10.4.10, 15.4, D-22, D-26 | — | Follow §10.4.10: the QR links to the school's verification page, with the code in the URL fragment so it never reaches logs; AfroLandTech may choose a central URL instead so the link survives D-22. Retrieval for cancelled schools: none until answered | AfroLandTech | 27 | N16, SN-20 |
| Q-039 | **Name on the school verification page**: full name, optionally masked (§15.4.1), while the central index holds a masked name only (D-51). | 15.4.1, 15.8 | — | School page follows the school setting; central page always masked | AfroLandTech | 27 | N17 |
| Q-040 | **Expired documents** on the school page (§15.4.1 lists no Expired result). | 15.4.1, 10.4.10, 15.8 | — | Show "Expired" on both pages | AfroLandTech | 27 | C11 |
| Q-041 | **Document numbers and codes**: no Voided status although voided numbers stay in the registry; reset per year?; numbers are unique only per school, which the central hash index must handle; is the school-side verification code stored in plain text or hashed? Do receipts, invoices, POs and payslips follow the same numbering rules? | 10.4.10, 15.8, 18.6, 10.6.7 | — | Distinct Voided state; never reset unless the pattern has a year; lookup by (number-hash, code-hash); codes hashed; same never-reused counters for finance documents | AfroLandTech | 23, 27 | DQ-06, DQ-07, DQ-08, DQ-24 |
| Q-042 | **Public transfer status inputs.** §15.9 says reference + date of birth (or the transfer code); D-57 says reference + date of birth; Figure 8 says reference + secure code. The central index holds no date of birth, and the public check is not one of the four services. | 15.9, D-57, 9.2, Figure 8 | (a) keyed hash of the date of birth in the index; (b) read the sending school | (a); reference + date of birth only (D-57) | AfroLandTech | 28 | N15, N44, F3 |
| Q-043 | **Transfer verification inputs.** The packet excludes the Learner ID, yet completion keeps the same Learner ID; the service must also read consent and the date of birth. | 10.9.2, 10.9.5, 10.9.8 | — | Learner ID from the central registration history; consent and date-of-birth checks are part of the single verification read | AfroLandTech | 28 | DQ-05 |
| Q-044 | **Audit of failed transfer attempts** "in both schools" when an unknown code has no sending school. | 10.9.5, 18.1 | — | Receiving school and platform audit only | AfroLandTech | 28 | N7 |
| Q-045 | **Transfer code and reference length.** The example code has 12 characters; §15.4.3's 16-character minimum names only verification codes. | 10.9.3, 15.4.3 | — | At least 16 characters for transfer codes and references as well | AfroLandTech | 28 | N28 |
| Q-046 | **Parent-initiated transfers** (29.C gives parents "I"), and **staff leaving for another school** (§10.10) with no staff data path. | 29.C, 10.9, 10.10 | — | Registrar records a parent's request; staff separation record only, no data moves | AfroLandTech | 25, 28 | B5, B6 |
| Q-047 | **Clearance before or after consent?** §10.9.1 puts clearance first; Figure 8 puts consent first. | 10.9.1, Figure 8 | — | Either order allowed; both required before packet approval | AfroLandTech | 28 | F4 |

### E. Finance and subscription billing

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-048 | **"Active" enrollment** for billing eligibility (D-67): the lifecycle has Registered, Enrolled, Provisional, Repeating, Vacation School… but no Active status. | 13.6, D-67, 10.2.3 | — | Enrolled for the current academic year, including Provisional; listed in configuration | AfroLandTech | 26 | N12 |
| Q-049 | **Partial and excess individual payments** (D-68 only covers bulk), and whether unallocated money may be allocated outside the original selection. | 13.7, D-68, 13.11 | — | Individual: same rules for one student; unallocated money only to charges of the same school, two-person, payer notified; otherwise refund | AfroLandTech | 26 | N13, C3 |
| Q-050 | **Refunds and reversals**: always two-person (§13.11) or above a threshold (D-60)? | 13.11, 18.5, D-60 | — | Always two-person | AfroLandTech | 26 | C2 |
| Q-051 | **Financial category on parent-facing invoices.** Categories are hidden from portals, but invoice lines show the adjustment. | 10.6.1 | — | Show the amount adjustment without the category name | AfroLandTech | 23 | N11 |
| Q-052 | **School fee payments**: default allocation across several open invoices; maker-checker for reversing a parent payment; where the threshold lives before Prompt 24. | 10.6.7, 10.6.4, D-60 | — | Bursar confirms the allocation on screen; reversals two-person, failing closed until a threshold is set | AfroLandTech | 23 | B2, B3 (prompts), SN-17 |
| Q-053 | **Two-person rules not on the D-60 list**: procurement approvals (§11.10), payroll runs, the D-71 line, and every expenditure payment (Figure 11) vs only above a threshold (§10.6.4). | 11.10, 11.8, 10.6.4, 10.6.8, Figure 11 | — | Above the school threshold, as §10.6.4; purchase approver must differ from requester | AfroLandTech | 24, 25 | F7, SN-13, SN-18 |
| Q-054 | **Procurement twice**: Finance (§10.6.4, Phase 3) and its own module (§11.10, Phase 6). | 10.6.4, 11.10, 27 | — | One implementation in Prompt 24; Prompt 35 only adds the separate catalog entry | AfroLandTech | 24 | N32 |
| Q-055 | **Payment and charge statuses**: Partially Allocated (payments) vs Partially Paid (charges); the charge status list is not given in full. | 13.2, 13.7 | — | Two separate lists, documented in an ADR | AfroLandTech | 26 | N35 |
| Q-056 | **Operating-currency change** during a year is not covered. | 10.6.2 | — | Not allowed once the year has transactions | AfroLandTech | 23 | N41 |

### F. Communication and SMS

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-057 | **Who pays for SMS one-time codes** (MFA fallback, portal sign-in, password reset), and what happens when the school has no credits. | 18.5, 15.4.2, 12.5 | — | Security SMS charged to a platform allocation, never blocked by a school balance | AfroLandTech | 06 (**Phase 0**) | N29 |
| Q-058 | **Platform-originated SMS** (governance users, applicants, offboarding notices) have no ledger. | 12.6, 12.5 | — | A separate append-only platform ledger with the same reservation rule | AfroLandTech | 18 | C4 |
| Q-059 | **Scheduled SMS**: reserve credits when scheduled or when sent? | 12.5 | — | Reserve when scheduled, release on cancel | AfroLandTech | 18 | N10 |
| Q-060 | **Plan allocations before billing exists** (no billing until a rate is set, D-34). | 12.5, 13.5, D-34 | — | Manual allocations only | AfroLandTech | 18 | C5 |
| Q-061 | **SMS segment sizes**: 160/70 as written, or carrier multipart sizes 153/67? | 12.5, EV-10 | — | Configuration; 160/70 until the Orange agreement says otherwise | AfroLandTech | 18 | A6 (prompts) |
| Q-062 | **Platform notices to schools** (D-24, D-42, D-46) when contacts and inboxes live in the school DB, including while suspended. | 9.10.6, 14.6.3, 19.1 | — | Audited platform write of one inbox item per tenant, plus email to the contact of record in the central profile | AfroLandTech | 13 | DQ-14 |

### G. Governance and reporting

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-063 | **Snapshots stored raw or suppressed?** Figure 15 and §9.2.1 say snapshots are suppressed; §17.3 applies suppression in a shared output step. Suppressed storage makes totals impossible. | 17.3, 9.2.1, Figure 15 | — | Follow §9.2.1: no unsuppressed small count is stored centrally. Aggregation jobs compute each scope's figures (school, district, county, national) from the school data and suppress before storing; the shared output step suppresses again | AfroLandTech | 34 | F5 |
| Q-064 | **Suppression for platform-internal views** (school counts by county, map clusters, SMS by district). | 17.3, 8.5, D-59 | — | Suppress counts of persons everywhere above school level; school counts unsuppressed for platform roles only | AfroLandTech | 12 | A2 (prompts) |
| Q-065 | **Activating governance modules** that belong to no tenant (class C in §29.B). | 29.A.2, 29.B, 8.7.3 | — | Platform-wide release status only | AfroLandTech | 08 (**Phase 0**) | A3 (prompts), SN-02 |
| Q-066 | **Delegated preparers** of school reports need governance-domain access, but only the Principal may hold two domains. | 8.6.3, 16.3, 29.C | — | Preparation stays in the school domain; only submission is in the governance domain | AfroLandTech | 07 (**Phase 0**) | SN-01 |
| Q-067 | **Who approves named-record grants**, and may anything be exported under one? | 8.6.6, D-58, D-60, 17.4 | — | Two distinct platform users; view only, no export | AfroLandTech | 34 | N37, C9 |
| Q-068 | **"Complete"** needs the set of expected schools for a period and scope. | 17.2, D-39 | — | Active tenants in scope by assignment on the reporting date, labelled "schools on the AfroLandTech platform" | AfroLandTech | 34 | C7 |
| Q-069 | **Escalated** reports: what triggers system escalation, and are escalated reports consolidated before approval? Figure 5 also differs from the status table (Resubmitted→Under Review; Rejected→Closed). | 8.6.3, Figure 5 | — | Manual escalation with a reason; system only flags overdue; consolidate Approved reports only | AfroLandTech | 34 | C8, F2 |
| Q-070 | **Public statistics before D-70.** Statistics need Ministry approval, but Ministry accounts need written authorization. | 15.5, 8.4.1, D-70 | — | No governance statistics until EV-06; directory listings only | AfroLandTech | 33 | C10 |
| Q-071 | **School microsites and the publication store.** §15.10 says public pages read only the publication store; §29.A.4 and Figure 13 have school sites reading the school DB. Where do profile drafts live? | 15.10, 29.A.4, Figure 13, 15.6 | — | Microsites render published school content from the school DB; directory and central pages read only the store; drafts stay in the school DB | AfroLandTech | 33 | F6, DQ-13 |

### H. Security and authorization

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-072 | **Numeric security values** are never given: session timeouts, re-authentication window, lockout, delays, password length, reset-token and signed-URL lifetimes, recovery-code count, Access ID/PIN length. Prompts 04 and 06 contain such numbers. | 18.5, 15.4.3 | — | Configuration defaults labelled IMPL-REC, AfroLandTech to confirm | AfroLandTech | 04, 06 (**Phase 0**) | SN-16 |
| Q-073 | **MFA edges**: Vice Principal, Registrar, custom roles with finance or HR permissions, clinic and welfare leads. Who resets whose second factor? | 18.5, 16.1, D-61 | — | MFA required by any privileged permission, not only role names; resets by a different, higher-level administrator | AfroLandTech | 06 (**Phase 0**) | SN-05, SN-09 |
| Q-074 | **Accounts across schools and domains.** Is the Principal one account in two domains (school DB and central)? A parent with children in two schools, a teacher in two schools? How is the tenant chosen at login? | 16.3, 9.3 | — | One identity per person per school; the Principal's central account links to the school account; tenant chosen by school address or code | AfroLandTech | 06 (**Phase 0**) | N30 |
| Q-075 | **Support access limits** (duration, read/write, consent, reach into welfare/clinic/HR disciplinary records) and whether the school sees it. | 8.4, 16.2, 11.12 | — | Time-limited, reason required, read-only, never welfare/clinic/HR disciplinary; visible to the school | AfroLandTech | 07 (**Phase 0**) | A2 (cat.), SN-07, DQ-20 |
| Q-076 | **Device revocation by school administrators**: segregated permission (§16.2) or part of managing own users (§14.6.3)? | 16.2, 14.6.3, 8.4 | — | A separate, explicitly granted school permission | AfroLandTech | 06 (**Phase 0**) | SN-06, C6 |
| Q-077 | **Responsibility matrix vs module rules.** 29.C gives School Administrator "O" for payroll (§11.8 and §16.1 say no unless granted), Principal "V" for welfare/discipline/clinic (§11.12: named roles only), School Administrator "—" for clinic (§11.6 lists admin), and both SA and Registrar "O" for issuing documents (maker-checker). | 29.C, 11.5, 11.6, 11.8, 11.12, 16.1 | — | The module rules win; 29.C is read as "may be granted" | AfroLandTech | 07 (**Phase 0**) | N21, N22, N43 |
| Q-078 | **Re-authentication list**, **who views audit logs**, and **identical errors vs rate limiting** (per-IP limits need IPs; §15.8 forbids storing verifier data; per-Access-ID lockout can lock out graduates). | 18.5, 15.4.3, 15.8 | — | Re-authenticate for approvals, exports, MFA resets, role grants; audit viewable by Super Admin and, per school, the administrator and Principal; keyed-hash IPs with short retention | AfroLandTech | 06, 27 (**Phase 0**) | SN-08, SN-11, SN-15 |
| Q-079 | **Public forms not named in §18.6**: school admissions application and contact form. | 15.2, 18.6 | — | Same protections as onboarding applications | AfroLandTech | 33 | SN-14 |
| Q-080 | **Offline roster index** holds names, dates of birth and guardian phones of the whole school on a device. | 14.4.1, 24 | — | Only the classes the user may register for; encrypted; cleared on sign-out | AfroLandTech | 30 | N40 |
| Q-081 | **Bot challenge product.** None is named; a hosted challenge is a third-party runtime service on public pages (D-01). | 15.4.3, D-01 | — | Self-hosted challenge; ADR | AfroLandTech | 27 | Integration register |
| Q-082 | **Malware scanner unavailable** ("where available"). | 10.11.4, 20 | — | Uploads held in quarantine until scanned | AfroLandTech | 31 | Integration register |
| Q-083 | **Platform role for the "authorized platform role"** that approves onboarding, verifies locations and grants named-record access is not named. | 8.5, 8.8.2, 8.6.6 | — | One distinct permission per action, none implied | AfroLandTech | 07 (**Phase 0**) | N37 |

### I. Programme, phases and process

| # | Question | § | Options | Proposed safe default | Owner | Needed by | Sources |
|---|---|---|---|---|---|---|---|
| Q-084 | **Phase 0 VPS.** §27 and §33.1 put KVM 4 provisioning, off-server backups and a restore test in Phase 0; the programme provisions production only in Prompt 43, after authorization. | 27, 33.1, 9.6 | (a) local or staging drill plus runbook; (b) AfroLandTech authorizes a VPS for Phase 0 | (a), recorded as a Phase 0 deferral | AfroLandTech | 11 (**Phase 0**) | A4 (cat.), A4 (prompts) |
| Q-085 | **"Before the first school is onboarded"** (§33.6) includes website, directory and attendance items from Phases 2 and 5, but the Phase 1 exit speaks of onboarding a pilot school. | 33.6, 27 | — | §33.6 means the first real school in production (Prompts 41–44); Phase 1 uses a test school | AfroLandTech | 17 | N24 |
| Q-086 | **Exit checks for Phases 3–7.** §27 says each phase ends with one, but states them only for 0–2. | 27 | — | The IMPL-REC checks in `docs/acceptance/ACCEPTANCE_GATES.md` | AfroLandTech | 26 | N25 |
| Q-087 | **"Passes in CI"** (Prompt 01 AC7 and others) while there is no git remote and no CI before Prompt 03. | Prompt 01 AC7 | — | Prove locally with `make test` now; record CI evidence as a deferral to Prompt 03 | AfroLandTech | 03 (**Phase 0**) | A1 (prompts) |
| Q-088 | **Restore drill cadence** (monthly random school, quarterly platform) before the first school. | 19.3, 33.6 | — | Prompt 11 proves one drill; Prompt 39 schedules the cadence | AfroLandTech | 11 (**Phase 0**) | A10 (prompts) |
| Q-089 | **Business days for D-46** ("within one business day"). | D-46 | — | Monday–Friday in Africa/Monrovia, excluding public holidays AfroLandTech lists | AfroLandTech | 13 | N38 |
| Q-090 | **Base school record set.** §8.7.4 (D-49) lists seven modules; §29.B adds Timetable, Class Sponsors and HR staff records. | 8.7.4, 29.B, D-49 | — | Provision all 12 §29.B modules as Active; block deactivation only for the 7 in D-49 (§8.7.4) until answered | AfroLandTech | 08 (**Phase 0**) | N20 |
| Q-091 | **Phase placement**: tenant export (Phase 0 in §29.A.1), publication-store skeleton (Phase 0), school profile, website and admissions foundations (Phase 1). | 27, 29.A | — | Follow §27/§29.A; Prompt 04 builds the publication-store skeleton, 11 the export pipeline core, 12 and 16 the Phase 1 foundations | AfroLandTech | 04 (**Phase 0**) | N33 |
| Q-092 | **Guard hook false positive.** `guard-bash.sh` denies any command whose text contains both "jitsi" and "compose", including planning scripts that only mention them. | D-54 | — | **Answered 2026-11-26:** narrowing approved. A command is denied only when it starts or pulls a Jitsi container; a file-content guard and a static test also enforce D-54 (`docs/decisions/2026-11-26-prompt-02-decisions.md`) | AfroLandTech | 02 (**Phase 0**) | Catalogue partition C |
| Q-093 | **Lesser text differences**: grade-entry "exactly two record types" vs vacation-school, component and descriptor entries; Figure 9 places grade sheets after locked outcomes. | 10.4.2, 10.4.8, 10.4.11, 10.4.12, Figure 9 | — | Separate record types; only the Final Yearly sheet needs approved outcomes | AfroLandTech | 20 | N36, F8 |

## Status

- Prompt 01 raised Q-005 to Q-093 (89 questions). None blocks *development*: each has a safe default.
- 23 are needed by a Phase 0 prompt (02–11) and marked **Phase 0**: Q-005, Q-014, Q-022, Q-023, Q-024, Q-025, Q-057, Q-065, Q-066, Q-072, Q-073, Q-074, Q-075, Q-076, Q-077, Q-078, Q-083, Q-084, Q-087, Q-088, Q-090, Q-091, Q-092; Q-001 also applies to every later prompt. Each should be answered, or its safe default accepted, before the prompt named in "Needed by".
- AfroLandTech **acknowledged** this list on 2026-11-26 (`docs/decisions/2026-11-26-prompt-01-closure.md`). Each safe default applies until its question is answered. Q-087 (the AC7 CI deferral) is **accepted**.
