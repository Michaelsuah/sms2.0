# Prompt 01 review notes

## How the review was done
1. **Lead reading.** The lead session read the whole text extract (lines 1–4042, cover to "End of Document") and viewed all 18 figures. Its findings are N1–N44 and F1–F9 below.
2. **Catalogue verification**, in three partitions by requirements-traceability-analyst agents. Each re-read its sections in full from the extract and checked every row's 13 fields:
   - A: §1–9, 16, 18–25, 27–30, 33
   - B: §10–11
   - C: §8.6, 12–15, 17, 26, 31, 32, plus the decision trace
3. **Plans.** The database-architect wrote the data-ownership plan; the security-engineer wrote the security and authorization plan.
4. **Prompt review.** Two project-orchestrator agents checked all 48 prompts against the text, the catalogue and the decisions.
5. **Merge and checks.** The lead merged the outputs with a script that rejected unknown IDs, bad prompt numbers and dangling dependencies (0 errors). It then spot-checked rows against the text, replaced 146 bare "-" placeholders with explicit wording, and regenerated every artefact.
6. **Final review.** The chief-architect reviewed the result (`docs/reviews/prompt-01-review.md`).

The extract stays git-ignored (`storage/app/private/`). The document checksum was the same before and after.

## Results
| Item | Result |
|---|---|
| Catalogue rows | 179 → 248 (242 REQ, 6 IMPL-REC). 69 added, 157 changed, 22 unchanged, 0 removed |
| Fields changed | 370 field changes from the three partitions, plus 146 explicit "none"/"baseline" values replacing "-" |
| Sections | 256 of 256 mapped to rows (240 implementable, 16 context-only, each with a reason). Generator coverage appendix: 0 review-only |
| Decisions | 63 of 63 traced; 25 trace entries corrected (wrong or missing prompts, summaries closer to v1.4 wording) |
| Superseded wording | None used as a rule anywhere in planning/ or .claude/ ("134" appears only as a negation; "999" only as schools per district) |
| External inputs | §26.2 rows 1–17 = EV-01–EV-17; EV-23–EV-26 added |
| Questions | Q-005–Q-093 in `docs/decisions/open-questions.md` |
| Prompt amendments | 148 findings; 73 amendments in 34 prompt files, as a patch awaiting approval |

Per-row verdicts with extract line references: `requirement-verification.csv`. Some added rows show "-" as their line reference: their § source column carries the reference instead.

## Lead reviewer's findings (extract line references in brackets)
- **N1** 9.10.7 "Cancellation date = when requested = starting point" vs 9.10.2/D-20 timeline starts at Cancelled status. Need both dates. Also not stated when a request becomes Cancelled.
- **N2** Tenant status enum (9.10.7) has one "Suspended" for both Cancelled/Access Suspended (9.10.1) and non-payment suspension (13.5). D-22 website-offline must fire only for Cancelled. D-27 "no new codes while suspended" vs 13.5 non-payment suspension never blocks a legally required transfer.
- **N3** 10.4.4 "must not create additional ad hoc grade-sheet variants beyond these three" vs 10.4.11 "additional report formats (component breakdown sheet) may be added as extra outputs".
- **N4** 10.4.4.B example averages (78.7, 72.9) are not reproducible by one formula from the shown marks: (75,80,78|82)->78.7, (70,72,74|75)->72.9 (72.9 = 70/30; 70/30 gives 78.97 for Maths). Illustrative only; must not be golden data. 10.4.3 School A formula can exceed 100.
- **N5** 10.9.5 and 18.1 say Transfer Verification Service is the ONLY cross-tenant read path; 9.2.1 says four. 16.2 "sole exception audited support access" vs D-58 grants.
- **N6** Category 2 data (9.10.4) that lives in the school DB: where/how is it archived after the DB is deleted? "restricted tenant-scoped archive" undefined; D-26 central index only covers verification.
- **N7** 10.11.12/10.9.5: "every verification attempt logged in both schools' audit trails" impossible for an unknown code (no sending school).
- **N8** 12.5 emergency allowance "per academic term" but structures are school-configurable (semester/quarter/period): which level is the "term"? What for a school with no term level?
- **N9** 10.4.3 annual formula "combines Semester 1 and Semester 2" / semester finals, but 9.11.1 allows structures without semesters (Term 1-4): where do final exams attach and how many results combine?
- **N10** 12.5 credits reserved "before any SMS job is queued": scheduled SMS reserve at scheduling or at send?
- **N11** 10.6.1 category "not shown on student/parent portals" but invoice lines record gross/adjustment/net: does the parent invoice/receipt/statement show the adjustment line?
- **N12** 13.6/D-67 eligibility "enrollment status Active" but lifecycle 10.2.3 has no Active status (Registered, Enrolled, Provisional (10.9.8), Vacation School, Repeating...). Which map to Active?
- **N13** D-68 rules cover bulk; individual payment (13.7A) partial/excess not stated.
- **N14** 10.2.2.C matching uses guardian name/phone, but registry fields 10.2.2.A hold no guardian data; 9.2.1 lets Learner Identity Service read matching fields across tenants -> confirm the service reads guardian fields from candidate school DBs on demand, not stored centrally.
- **N15** 15.9 public status check needs date of birth, but the transfer index (9.2, 10.9.5) does not hold DOB and 15.9 is not one of the four cross-tenant readers. Also sending/receiving school names + last update. Where is DOB checked? (keyed hash centrally? read of sending DB?)
- **N16** 10.4.10 QR points to the school's verification page; after cancellation the school site is offline (D-22) while verification continues centrally (D-26). QR must resolve to central page or the link breaks. Also 15.4.2 document RETRIEVAL for graduates of a cancelled school: unstated.
- **N17** 15.4.1 full name (optionally masked) on the school page vs 15.8/D-51 masked only centrally.
- **N18** 8.5 diagram text "001-999" for districts vs D-52 max 99 (stale).
- **N19** 8.5 school levels list (Primary, Junior High, Semi-Senior High, Senior High, K) vs 10.3.2 academic levels list (ECE, K, Primary, JSS, SSS, Alternative, TVET): one list or two?
- **N20** 8.7.4/D-49 base record set does not list Timetable, Class Sponsors, HR staff records; 29.B does.
- **N21** 29.C gives SA=O, PR=A, FO=V for "HR and payroll"; 11.8/16.1/16.2 say Finance & School Admin roles do NOT include payroll unless granted.
- **N22** 29.C gives PR=V, SA=— for welfare/discipline/clinic; 11.5, 11.6 list School Admin as primary user; 11.12 named designated roles only.
- **N23** 29.A.2 & 11.13 School Inspection: DEO writes findings into SDB (+CDB summary): a cross-tenant write/read not in the four services (9.2.1).
- **N24** 33.6 must pass before first school onboarded includes low-bandwidth test of ATTENDANCE (Phase 2), website offline at Cancelled (website Phase 5), directory Inactive (Phase 5), whereas Phase 1 exit = pilot school onboarded.
- **N25** 27: "Each phase ends with an exit check" but exit text only for Phases 0,1,2.
- **N26** 19.3 pre-deletion backups "per Section 9.10"; 9.10.5 says "per Section 19 policy": circular; no retention period.
- **N27** Audit-log retention (14.6.3, 14.6.1 "normal retention (Section 18)") never defined.
- **N28** 10.9.3 example transfer code 12 chars; 15.4.3 min 16 chars is for verification codes. Transfer code min entropy unspecified; transfer reference number entropy unspecified.
- **N29** 18.5 MFA SMS fallback: who pays SMS credits; school user with zero school credits would be locked out. Same for portal OTP (15.4.2 consumes credits) and password reset SMS.
- **N30** 16.3 one account in two domains (Principal) vs school users in SDB and governance users in CDB: identity linkage unspecified. Parent with children in two schools; teacher working in two schools: one or several accounts? Tenant identification at login (subdomain? school code?) unspecified.
- **N31** 9.10.5 exports offered in Grace / Final Warning while login is suspended (9.10.1): how does the school receive it?
- **N32** 10.6.4/Phase 3 procurement vs 11.10/Phase 6 separate module: one implementation, two catalog entries?
- **N33** 29.A.1 Tenant Database Export Phase 0; Phase 0 list does not mention it. Phase 1 "school profile and website foundation", "admissions foundation"; Phase 0 "public platform skeleton (publication store)". Check prompts' placement.
- **N34** 9.10.6 "school service agreement must state lifecycle; blocks signing pilot agreements", sector-specific preservation rules, D-24 duty to inform parents: external validations not in the 26.2 table.
- **N35** 13.2 payment status list includes Partially Allocated; 13.7 charge status Partially Paid; charge status list never fully enumerated.
- **N36** 10.4.2 grade entry "exactly two record types" vs 10.4.8 vacation-school grades, 10.4.11 component marks, 10.4.12 descriptors (separate types; not contradictory but name them).
- **N37** 8.6.6 grant approver "an authorized AfroLandTech platform role" unspecified; D-60 requires maker-checker.
- **N38** D-46 one business day: business calendar undefined.
- **N39** 11.6 "admin roles" clinic access; strictness.
- **N40** 14.4.1 offline roster index holds names, DOB, guardian phones of the whole school on a device: confirm minimisation.
- **N41** 10.6.2 operating currency change mid-year unspecified.
- **N42** 26.2 has 17 items; 33.4 repeats. Register has EV list; check both ways.
- **N43** 29.C "Academic document issuance": SA=O and RG=O; D-60/10.4.10 maker-checker Registrar+Principal.
- **N44** 10.9.5 code entry requires DOB; 15.9 "(or the transfer code)" as alternative to reference+DOB; D-57 says reference + DOB only.

### Figure findings (all 18 viewed)

- **F1** image2/Figure 6: "duplicate school check" and "documents" validation, and "Activate school" only AFTER school approves grading/promotion rules: duplicate-school check appears nowhere in the text. Location verified before approval; code generated after approval.
- **F2** image4/Figure 5: Resubmitted -> Under Review (table: Resubmitted, then Received?); Rejected -> Closed; table 8.6.3 says Closed is set when the reporting period closes.
- **F3** image12/Figure 8: public status check = "reference + secure code"; text 15.9 = reference + date of birth (or transfer code); D-57 = reference + date of birth.
- **F4** image12/Figure 8: consent (3) before clearance/review (4); 10.9.1 has clearance before consent.
- **F5** image17/Figure 15: snapshots stored with small counts suppressed + 9.2.1 "small counts are suppressed"; 17.3 describes suppression in an output step. If stored suppressed, district/county totals cannot be computed. Stored raw vs suppressed must be confirmed.
- **F6** image14/Figure 13: microsites shown NOT reading the publication store; 15.10 "public pages read only from the publication store"; 29.A.4 School Public Websites = SDB; 15.4 portal reads the school's Issued Document Registry.
- **F7** image11/Figure 11: payment authorization (maker-checker) for all expenditure; 10.6.4 maker-checker only above a school threshold.
- **F8** image10/Figure 9: grade sheets after outcomes locked; 10.4.4 Master/Periodic earlier (only Final Yearly needs promotion status).
- **F9** image7/Figure 2: CDB includes audit; "identity references (no raw records)".
Figures 1,3,4,7,10,12,14,16,17,18: nothing beyond the text. Fig 12 gives check order availability->entitlement->dependency->impact.
