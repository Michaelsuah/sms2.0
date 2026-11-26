# Prompt 01 — Independent architecture review (chief-architect)

| | |
|---|---|
| Prompt | 01 — Thorough architecture review and implementation blueprint |
| Branch / state | `prompt/01-architecture-review`, uncommitted working tree (reviewed 26 November 2026) |
| Authority | v1.4 docx, SHA-256 `4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3` (recomputed during review: unchanged). Text checked against `storage/app/private/arch.txt` (4042 lines). |
| Requirement IDs touched | all 248 catalogue rows (verification), TEN-01, TEN-11, OFF-02, OFF-07, GEO-02, FEA-05, TRF-04, VER-01, OPS-01, OPS-06 (spot-checked in depth) |
| Reviewer | chief-architect (independent of the authoring session) |

## Verdict: **APPROVE** (no blocking findings), with 9 should-fix items and 5 nits

No confirmed decision (D-01 … D-71) is changed or reinterpreted. All 63 used decision IDs in §32 are traced to prompts, and the trace summaries match §32/§26.0 wording (I checked D-07, D-20, D-23, D-31, D-41, D-51, D-52, D-57, D-60, D-61 against the text). The v1.4 wording is used throughout: 120 days (134 appears only as "never 134"), the 99-district hard limit, the central verification index (D-51), Jitsi only on a separate server (D-54), credits that never expire with no Expiry entry type (D-29), and the D-71 manual expenditure line as the only bridge. Nothing invented: no prices, rates, legal answers, roles or capacity figures. The numbers I found (500 credits, 160/70 segments, ~0.5 CPU/512 MB, 3 s / 1 s, 12 months, 14/8/12 backup retention, 80/95 %, CR80) are all in the text. IMPL-REC items are labelled as such in the catalogue (IR-01…IR-06), the data-ownership plan ([REC]), the security plan and the integration register.

**Condition on the prompt's status (not a finding against the work):** AC7 says "passes in CI". There is no CI until Prompt 03. The integrity test passes locally (`make test`: 49 passed, Pint and PHPStan clean, `docs/evidence/PROMPT_01/make-test.txt`). Q-087 records this as a deferral. Prompt 01 may be recorded as **Passed with deferral (AC7 → Prompt 03)** only after AfroLandTech accepts Q-087. Under Prompt 01 §16, Prompt 02 may start only after AfroLandTech has acknowledged the open-questions list. Until then the register must stay "In progress", as it does now.

## Acceptance criteria

| AC | Result | Evidence / note |
|---|---|---|
| AC1 document located, checksum and version | Met | `checksum.md`. The repo copy and two Downloads copies are identical. The differing Desktop file is a v1.2 "NGTech" document, so treating it as an older version rather than a conflicting copy is correct. I recomputed the hash. |
| AC2 256 sections; no implementable section review-only | Met | `section-count.md` (diff against section_list.txt is empty). COVERAGE_MATRIX line 520: 256/256, 0 review-only. |
| AC3 every row verified with all fields | Met | 248 rows (242 REQ, 6 IMPL-REC), 69 added, 0 removed. Every field is filled. See the sample below. |
| AC4 every D-xx traced | Met | DECISION_TRACE.md 63/63. Unused IDs D-13…D-19 and D-48 are noted per §32. |
| AC5 plans exist and cite § | Met | All five artefacts exist and cite § throughout. |
| AC6 questions logged; no decision changed or invented | Met, with should-fix items F-01…F-04 | Q-005…Q-093. Each has a safe default and an owner. None is silently resolved in the catalogue, apart from the small inconsistencies below. |
| AC7 integrity test passes in CI | **Not met as worded; honestly deferred** | Passes locally. CI comes in Prompt 03 (Q-087). |

## Findings

| ID | Severity | File | Finding | § evidence | Proposed fix |
|---|---|---|---|---|---|
| F-01 | should-fix | `docs/decisions/open-questions.md` Q-038 vs `docs/decisions/proposals/PROMPT_01_prompt-amendments.patch` (Prompt 27 §13 hunk) and security plan SN-20 | The artefacts disagree on the QR target. The patch amends Prompt 27 to "QR links to the school's verification page (§10.4.10)". Q-038 and SN-20 give the safe default "QR targets a central URL with the code in the fragment". Implementers would get two answers. | §10.4.10 (QR → school verification page), D-22, D-26, §15.8 | Pick one interim reading and use it in all three places. Recommended: follow the text in the patch (school page), and keep Q-038's central-URL proposal as the *option* for AfroLandTech to decide before Prompt 27. Do not adopt it as the default ahead of the answer, because the default departs from explicit §10.4.10 text. |
| F-02 | should-fix | `docs/decisions/proposals/README.md` | The README says findings that depend on an open question were not amended. Its table "Security-plan amendments not yet in the patch" lists Prompt 27 "second approval cannot be switched off — Q-037". The patch already amends Prompt 27 task 4 to "always maker-checker … cannot be configured down to one person". | D-60, §18.5, §10.4.10 | Either remove the Q-037 row from the "not yet in the patch" table and note that the amendment applies D-60 (a confirmed decision, so no question is needed), or take the clause out of the patch. The first option is preferred: D-60 governs. |
| F-03 | should-fix | `planning/requirements-analysis/requirements_data.py` TRF-04 | "reference + DOB (or code)" puts the §15.9 alternative into the requirement. Q-042's safe default is "reference + date of birth only (D-57)". The row and the question disagree, and the row reads as broader than confirmed D-57. | D-57 (§32), §15.9, Figure 8 | Change TRF-04 to "reference + date of birth (D-57); the §15.9 '(or the transfer code)' alternative pending Q-042", then regenerate. |
| F-04 | should-fix | `docs/decisions/open-questions.md` Q-063 | The safe default "store raw counts centrally, suppress on every output" contradicts §9.2.1 Table 15, whose "never contains" column for aggregated snapshots says "small counts are suppressed". A safe default should not go against explicit central-placement text. | §9.2.1 Table 15, §17.3, D-59, Figure 15 | Reword the default: no snapshot storage design is fixed before the answer (needed by Prompt 34, not Phase 0). If an interim is needed, store suppressed values as §9.2.1 states and label totals "Incomplete". State that the raw-storage option needs an AfroLandTech decision and an ADR. |
| F-05 | should-fix | `docs/decisions/open-questions.md` Q-090; `requirements_data.py` FEA-05 | The safe default "treat the §29.B list as always active" makes Timetable, Class Sponsors and HR staff records non-deactivatable. The D-49 decision text in §8.7.4 lists seven modules and says "every other module … is centrally activated". Both lists are document text, but the default picks the reading that widens a confirmed decision's enumerated set. Needed by Prompt 08 (Phase 0). | §8.7.4 (D-49 box, line ~624), §29.B, §29.A, D-04, D-49 | Neutral interim: provision every §29.B module as *Active* for every school, and apply the "cannot be deactivated" guard only to the seven §8.7.4 modules until AfroLandTech answers. Make FEA-05 cite the question. |
| F-06 | should-fix | `planning/tool-assessment/docker-reference/docker/secrets/mysql_root_password.txt` (untracked, not git-ignored) | A secret-named file sits in the working tree and is not covered by `.gitignore`, because `/docker/secrets/*.txt` is anchored to the repository root. A `git add -A` for the Prompt 01 commit would commit it. The security plan §9.3 notes this, but it was not fixed or logged as a question. I did not read the file. | CLAUDE.md non-negotiable; governance rule 10; R-15 | Before committing: add `planning/tool-assessment/docker-reference/docker/secrets/*.txt` (keeping `!*.example`) to `.gitignore`, or delete the file if AfroLandTech confirms it is not needed. Stage files explicitly. |
| F-07 | should-fix | `docs/evidence/PROMPT_01/review-notes.md` step 6 | Cites `chief-architect-review.md`, which does not exist. The review record is this file. | Governance rule 6 (evidence must exist) | Change the reference to `docs/reviews/prompt-01-review.md`. |
| F-08 | should-fix | `docs/decisions/proposals/README.md` (Prompt 23 rows) | Refers to "Q-B2" and "Q-B3", which are partition-local IDs. The merged log uses Q-052. | — | Replace with Q-052 (and Q-053 where relevant). |
| F-09 | should-fix | `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`, final report | AC7 must be reported as deferred, not passed. Prompt 02 is gated on AfroLandTech acknowledging Q-005…Q-093 (23 of them Phase 0). | Prompt 01 §14 AC7, §16; Q-087 | When closing Prompt 01, record "AC7 deferred to Prompt 03 (Q-087)" in the deferrals column, and record the acknowledgement of the questions before starting Prompt 02. |
| N-01 | nit | `docs/decisions/open-questions.md` Q-034 | §10.4.10 already answers this: "K-II graduation does not end enrollment … continues … through normal promotion". The question is unnecessary, and GRD-01 says "see new question". | §10.4.10 | Mark Q-034 "answered by text" and drop the reference from GRD-01. |
| N-02 | nit | `docs/database/data-ownership.md` B11 | School Inspection is mapped to EXT-07. The specific row is EXT-13. | §11.13 | Cite EXT-13. |
| N-03 | nit | `docs/traceability/TRACEABILITY_MATRIX.md` TEN-08 | Status "Done" with `bin/verify-stack.sh` as the test reference. The task asked for every row to be "Not started". Keeping valid Prompt 00 evidence is reasonable, but a script check is weaker than a test reference. | Governance rule 6; traceability skill ("Done only with a passing test reference") | Leave it, or downgrade to "Partial" until Prompt 03 adds a test. |
| N-04 | nit | `scripts/planning/extract_docx.py` | The completeness check covers only body paragraphs. Footnotes, endnotes, headers and footers are not extracted or checked. The v1.4 body appears self-contained (0 missing paragraphs), but the script cannot prove that. | Prompt 01 task 2 | Add a stderr count of footnote, endnote, header and footer parts, so a later document version with such content is flagged. |
| N-05 | nit | `docs/decisions/open-questions.md` Q-050 | D-60's "subscription refunds, reversals and manual payment verification above a threshold" can be parsed two ways. §13.11 says refunds and reversals are "with maker-checker approval" without a threshold, so the default "always two-person" is just §13.11 plus D-60. | §13.11, §18.5 | Optionally note that the default follows §13.11 wording and is not a new rule. |

Counts: **0 blocking, 9 should-fix, 5 nits.**

## Foundation checklist (§33.2) against the planning artefacts

| Foundation | Status in the blueprint |
|---|---|
| Database-per-school; no school-operational table centrally | Kept: TEN-01 and data-ownership P1/P2. The CDB allow-list test is planned (05). |
| Learner IDs generated only centrally | Kept: LID-01, D1, the §4.2 cross-DB allocation [REC] |
| Codes and IDs are permanent strings; 99 districts | Kept: GEO-01/02, §4.1 (district seq 001–099), CHECK backstops [REC] |
| Immutable documents; append-only grade changes, ledgers and audit | Kept: data-ownership §5 |
| Exactly three grade sheets | Kept: RES-01. Q-028 handles the §10.4.11 extra outputs without adding sheets. |
| Server-side authorization (role + permission + scope + feature) | Kept: security plan §2. The Prompt 07 stub is amended to fail closed. |
| Four authorization domains | Kept: security plan §1, AUZ-01 |
| Subscription billing separate; D-71 is the only bridge | Kept: SUB-01, FIN-08, P4 |
| No live media on PHP/MySQL or the main VPS | Kept: LIV-01, INF-R08, D-54 |
| No binary files in MySQL | Kept: FS-01, P9 |
| Governance from snapshots with 1–4 suppression | Kept: RPT-03 (see F-04 for the storage question) |
| Deactivation never deletes | Kept: FEA-04 |
| No invented prices or agreements; EV gates honoured | Kept: EV-01…EV-26. §26.2 rows 1–17 = EV-01…17, checked row by row. |

The four cross-tenant services (§9.2.1) are defined with read, write, guard and test columns in data-ownership §3.1. Every other cross-database path is listed in §3.2 with Covered, Partly or Open status, and Q-005 records the classification question without widening the four.

## What I sampled

**Catalogue rows read in full against the text (42 rows, all groups, including added rows marked +):** TEN-01, TEN-02, TEN-11+, OFF-02, OFF-07, OFF-08, ACS-07, GEO-02, GEO-04, FEA-04, FEA-05, PLT-04, MAP-02, AUT-02, AUZ-06, SEC-06, STU-03+, STU-04, LID-01, LID-03, CLS-03+, HR-01, HR-04+, ASM-02, ASM-07+, RES-01, GRD-01, NOT-03, SMS-02, SMS-03, FIN-08, FIN-10+, PAY-02+, SUB-03, SUB-07, SUB-09+, SUB-12+, DOC-06+, VER-01, VER-03+, TRF-04, TRF-06+, TRF-07+, COM-05+, DEV-01, OLL-07+, LIV-03+, PUB-07+, RPT-03, RPT-10+, EXT-10+, EXT-13+, EXP-01, BAK-01, INF-04, OPS-03, IR-06+. I also scanned all other rows for invented values, DB placement and prompt numbers.

**Text passages checked:** §8.5 (999/99, codes), §8.7.4 (D-49 box), §9.2.1 Tables 15–16 and the cross-school rule, §9.10.6 table, §10.2.2 A/B, §10.4.10 (K-II), §10.10, §12.5 send-time rule, §13.9, §13.10, §13.11, §14.6.3 (D-41), §15.9, §18.5 Table 89, §18.6–18.8, §19.2.2, §23 performance row, §26.0 D-22 and D-61 implications, §26.2 Table 144, §32 Table 154 (all rows), §33.4–§33.6.

**Artefacts read:** DECISION_TRACE.md (all), data-ownership.md §1–§5, security plan §1, §4–§6, §7.4, §9.3, INTEGRATION_REGISTER.md (all), ACCEPTANCE_GATES.md (all), TRACEABILITY_MATRIX.md (structure, non-"Not started" rows), risk register (all), open-questions.md (all), proposals README (all), patch hunks for Prompts 07, 27 and 28 (`git apply --check` passes), extract_docx.py, ArchitectureDocumentIntegrityTest.php, and the evidence files checksum.md, section-count.md, make-test.txt, verify-programme.txt and review-notes.md.

**Not reviewed in depth:** security plan §3 (permission catalog skeleton), §7.1–7.3 and §8; data-ownership §6–§8; the remaining 31 patch files (titles only, via the README table); `prompt-review.json`; `requirement-verification.csv` beyond the row count.

## Resolution (author session, 26 November 2026)

| ID | Resolution |
|---|---|
| F-01 | Q-038 safe default now follows §10.4.10 (QR to the school page, code in the URL fragment); a central URL is an option for AfroLandTech |
| F-02 | README row moved: the patch already makes the Prompt 27 second approval mandatory; only the extra tests remain proposed |
| F-03 | TRF-04 now reads "transfer reference + learner date of birth (D-57)"; catalogue regenerated |
| F-04 | Q-063 safe default reworded to follow §9.2.1: nothing unsuppressed stored centrally; each scope aggregated and suppressed before storage |
| F-05 | Q-090 safe default: all 12 provisioned Active; deactivation blocked only for the 7 D-49 modules |
| F-06 | `.gitignore` now ignores `planning/tool-assessment/docker-reference/docker/secrets/*.txt` (the `.example` file stays tracked). The stray file is not committed; deleting it is left to AfroLandTech |
| F-07 | review-notes.md points to this report |
| F-08 | README uses Q-052 and Q-006 |
| F-09 | Execution register and final report record AC7 as deferred to Prompt 03 and the acknowledgement needed before Prompt 02 |
| N-01 | Q-034 marked as answered by §10.4.10, kept for confirmation |
| N-02 | data-ownership.md B11 cites EXT-13 |
| N-03, N-04, N-05 | Accepted as they are: TEN-08 status is from Prompt 00 and is re-examined when Prompt 03 adds its test; footnotes, headers and footers do not exist in the document (checked: 0 footnote references, no header or footer parts); Q-050 stays as a confirmation question |
