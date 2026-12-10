# Prompt 17 — architecture review

Reviewer: chief-architect (independent agent), 9 December 2026, against the uncommitted branch `prompt/17-classes-timetable-staff`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_17/REVIEW_RESOLUTION.md`.

---

## Chief-architect review: Prompt 17 and the Phase 1 exit (2026-12-09)

I reviewed the uncommitted work on `prompt/17-classes-timetable-staff` (on top of ee731c3) against v1.4. I read §10.2.3, §10.3, §10.3.1, §10.10, §16.1, §16.2, §27 Phase 1, §29.B and §8.7.4/D-49 in the authoritative document. Its hash is unchanged (`4a06202e…e3`). I changed no code, tests or documents.

Requirements covered: HR-01, CLS-01, CLS-02, CLS-03, STU-05, AUZ-03, the 30 Phase 1 catalogue rows, and TEN-09, PLT-03, MAP-02 and MAP-03 for the exit claims.

**Verdict: the design is compliant. The Phase 1 exit evidence still overstates some statuses and points at evidence files that don't exist yet.**

### Compliance with §33.2 and the decisions: PASS
- **Database-per-school (§9.1, §9.2.1):** PASS. The only new migration is the tenant migration `database/migrations/tenant/2026_12_09_100001_create_school_records_tables.php`. All 15 new tables are classified in `config/data_classification.php`. `SchoolRecordsIsolationTest` proves the tables are tenant-only and that another school's ids are rejected. No new cross-tenant path.
- **Permanent codes and IDs (D-08, D-52):** PASS. Employee number and subject code are strings and never change. Employee numbers come from a counter that only increases and are never reissued. A 50-process test shows they are unique and gap-free.
- **History is kept:** PASS. Assignments and enrolments are ended with dates, never deleted. Staff records are never deleted. Every change is audited.
- **Authorization on the server (§8.7.3, §16.2, §10.3.1):** PASS.
  - `SchoolAssignments` is bound fail-closed (`NoSchoolAssignments`) and overridden by ClassSponsors, the same pattern as `GuardianLinks`. This is a clean dependency direction.
  - Grade-sheet access needs both permission and assignment.
  - Sponsorship grants no `class_subject` scope.
  - Assistant Sponsors start with no grants.
  - The scope memo is keyed by school and user, and scoped to one request.
- **No binary files in MySQL / no money:** PASS. Photos are `file_objects` references stripped by `PhotoSanitizer`.
- **D-49 / §29.B:** PASS. §29.B lists Classes, Subjects, Class-Subject, Timetable, Class Sponsors and HR staff records as base features. The catalog (v8, all moved to Pilot, none deactivatable) and the resolver's base-entry rule match. AC1 asserts this.
- **§10.3.1 sponsor model:** PASS.
  - At most one open primary sponsor per class and year, enforced by a database index and a 20-process test.
  - A class with no sponsor is flagged on the dashboard.
  - Mid-year changes keep dated history.
  - Grants are per report type × action.
  - D17-3's default (one class per sponsor) is implemented.
- **§10.2.3, over-age never blocked:** PASS (AC1 test).
- **Removal of Prompt 07's opaque assignments:** PASS. The Prompt 07/08 acceptance tests were ported one-for-one. I compared every assertion and none was weakened (N17-2).
- **ADR 0022:** PASS. The implementation recommendations are labelled [IMPL-REC]. D17-1..D17-4 are properly attributed to AfroLandTech, and no confirmed decision is changed.

### Findings

**A17-1: Medium. `docs/evidence/PHASE_1_EXIT.md` ("Phase 1 scope" table).**
- Issue: the table marks rows Done that `docs/traceability/TRACEABILITY_MATRIX.md` records as Partial:
  - MAP-03: the public map is Prompt 33 / EV-12.
  - AUT-04: the console, D-41 and D-42 are Prompt 30.
  - OFF-05: XLSX and documents are Prompt 27.
  - STU-01–03 ("Done with recorded deferrals").
  - LID-04: transfers are Prompt 28.
  - MAP-02 says "Done locally", and its note about EV-12 belongs to MAP-03.

  This breaks governance rule 4 and §27 traceability.
- Required action: copy each row's status from the traceability matrix (Partial plus the owning prompt or EV gate). The exit condition itself doesn't depend on these rows, so this is a wording fix, not a gate failure.

**A17-2: Medium. `docs/traceability/TRACEABILITY_MATRIX.md`.**
- Issue: HR-01, CLS-01, CLS-02 and CLS-03 still say "Not started". STU-05 is "Not started" although the work is partial (P17-F4 → Prompt 20, promotion-driven enrolment → Prompt 22). The AUZ-03 note still describes the Prompt 07 state.
- Required action: update these rows with code refs, test refs (Ac1–Ac4, ConcurrencyTest, StudentVisibilityTest, SchoolRecordsIsolationTest) and evidence paths. Mark STU-05 Partial with P17-F4.

**A17-3: Medium. `PHASE_1_EXIT.md` evidence paths and the test helper `p17PhaseOneEvidence()` in `tests/Acceptance/Prompt17/Ac4PhaseOneExitTest.php`.**
- Issue: the document cites `docs/evidence/PROMPT_17/phase1-exit-scenario.txt` and `docs/evidence/PROMPT_17/REPORT.md`. Neither exists, and the folder `docs/evidence/PROMPT_17/` doesn't exist. The test writes to `docs/evidence/latest/prompt17/phase1-exit-scenario.txt`, which exists with a 21:56 UTC run. The Verdict section is still a placeholder.
- Required action: store the scenario output, REPORT.md and the test-fast/e2e outputs under `docs/evidence/PROMPT_17/`, then fill in the Verdict (rule 6).

**A17-4: Medium. `PHASE_1_EXIT.md` ("Nothing is inserted directly"; "the same journey also runs in the browser").**
- Issue: both claims are overstated.
  - School accounts come from `Identities::schoolUser`, a factory that attaches roles directly. That bypasses invitation, activation and MFA.
  - `Features::enable` writes `TenantFeatureOverride` and `TenantFeatureState` rows directly, with a generated `approved_by`. That bypasses central activation.
  - `phase1-exit.spec.ts` starts from the seeded school 01001001. Onboarding and location run in separate specs.
  - Onboarding, location verification and all Prompt 15–17 records do go through the real services.
- Required action: reword the evidence to say which steps use test fixtures. Point to the prompts whose ACs cover the bypassed flows: Prompt 06 (sign-in and MFA), Prompt 08 (activation), Prompt 15 S15 (invitations). Describe the browser run as configure + register on a seeded, already onboarded school.

**A17-5: Medium. `app/Modules/Timetable/Actions/Timetable.php` (`addSlot` and the Monday copy) and ADR 0022 §5.**
- Issue: the ADR says "Slots of one day never overlap, so a unique per slot is a unique per time". The class, teacher and room clash guarantee depends on that. But the overlap check is check-then-insert with no transaction and no lock. Two concurrent requests can create overlapping slots with different start times, and a teacher could then be timetabled in both. That defeats §10.3 / CLS-03 clash detection, and the ADR's database-enforcement claim does not hold for this rule.
- Required action, either:
  - (a) Preferred: take `SELECT … FOR UPDATE` on the `academic_years` row inside a transaction in addSlot, copy and any slot edit, and add a parallel test; or
  - (b) Correct ADR §5 to say slot overlap is checked by the application only, and record a follow-up P17-F5 targeting Prompt 19, which needs period attendance.

**A17-6: Low. ADR 0022 §3 / N17-1 (`app/Modules/Staff/Api/TeachingStaff.php`).**
- Issue: "teaching staff = linked active account holding `grades.enter`" interprets §10.3.1's "already holds a teaching role". It is correctly labelled [IMPL-REC] and is reasonable, but governance rule 1 sends ambiguities to the open-questions register.
- Required action: add an open question (or a confirmation line in the PR) so AfroLandTech confirms the definition. Not blocking.

**A17-7: Low. Module boundaries (`app/Modules/Classes/Support/*`, Staff, ClassSponsors, `Students/Actions/StudentAuthority.php`, `Students/Livewire/StudentPage.php`).**
- Issue: Classes has become a shared kernel (`SchoolRecordsAuthority`, `RecordRefused`, `Reason`, `OpenYear`, `RecordsPage`). Staff, Classes and ClassSponsors use each other's models in a cycle. Students reads the `enrollments`, `class_sections` and `academic_years` tables with raw `DB::connection('tenant')` queries. ADR 0004 has no rule against this, so nothing is violated. But Prompts 19–22 will add many more consumers.
- Required action: record a follow-up for Prompt 19:
  - move the shared kernel to `app/Support/SchoolRecords`, or into its own module;
  - expose an `Enrollment\Api` that Students uses instead of raw table reads.

**A17-8: Low. ADR 0022 §12.**
- Issue: the ADR says only `staff.manage` requires two-step login. `PermissionCatalog` flags `staff.view` 'M' too, which is consistent with `hr.view` and D-61 for HR users.
- Required action: correct the ADR text.

**A17-9: Low. Prompt 17 task 8 (`tests/Authorization/matrix.php`).**
- Issue: no grade-sheet stub rows were added to the route matrix. Coverage is at policy level instead: Ac2 and the ported Prompt 07 Ac3.
- Required action: state this in `docs/evidence/PROMPT_17/REPORT.md` as policy-level coverage, with routes and matrix rows owned by Prompt 21. The sponsor view/compile/print/download audit (§10.3.1 last sentence) also belongs to Prompt 21.

**A17-10: Low. `PHASE_1_EXIT.md` versus the §27 Phase 1 bullets.**
- Issue: the document maps catalogue rows only. Some §27 bullets aren't explicitly mapped: guided setup checklist, admissions foundation, school profile and website foundation (Q-091 → Prompts 12 and 16), and currency fields on monetary records.
- Required action: add a short table: §27 bullet → prompt → evidence.

**A17-11: Info. `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`.**
- Issue: rows 12–16 still say "awaiting CI and AfroLandTech approval". `origin/main` contains merges #14–#22, so the exit document's "merged" claim is correct. Local `main` is behind `origin/main`.
- Required action: update the register rows when Prompt 17 closes.

**A17-12: Info. Q-085 / N24.**
- Issue: the question is still open. The test-school reading is the recorded safe default.
- Required action: none blocking. This sign-off covers that reading only: no real school, no deployment (§33.6 list in Prompt 41; EV-20, EV-21 and an authorization record are still required).

**A17-13: Info. Q-147 closure.**
- Issue: none. Q-147 is closed through D17-4: P15-F10 is option (a) word for word, and AfroLandTech answered D17-4 in the session. The closure is acceptable as recorded. The dropped `assignments` table loses only non-production data, which is acceptable under rule 7.

### Partial requirements at the exit
These are acceptable. None is needed for the §27 exit condition, and each has an owner:
- STU-05: per-learner optional subjects → P17-F4 (Prompt 20, before grade entry); next-year enrolment → Prompt 22.
- TEN-09: SMS allocation → Prompt 18 / EV-gated pricing (Q-124); rules approval → Prompt 22.
- PLT-03: transfer directory → Prompt 28.
- MAP-02: KVM 4 deployment → Prompt 43.

The scenario test covers each part of the §27 condition: onboarded (second-person approval and provisioning), located (D-60 verification by a different user), configured, and registers learners with correctly formatted IDs. It checks the Learner ID against `ALT-YYYY-NNNNNNNN` and the Student ID against `CC-DD-SSSS-YY-NNNN`, including the prefix for school code 01001001.

Tests: I did not run the suites; final test-fast and e2e counts are still being produced, as you noted.

### Files
- /home/afrolandtech/projects/sms2.0/docs/adr/0022-school-records-classes-sponsors.md
- /home/afrolandtech/projects/sms2.0/docs/decisions/2026-12-09-prompt-17-decisions.md
- /home/afrolandtech/projects/sms2.0/docs/evidence/PHASE_1_EXIT.md
- /home/afrolandtech/projects/sms2.0/tests/Acceptance/Prompt17/Ac4PhaseOneExitTest.php
- /home/afrolandtech/projects/sms2.0/docs/traceability/TRACEABILITY_MATRIX.md
- /home/afrolandtech/projects/sms2.0/app/Modules/Timetable/Actions/Timetable.php
- /home/afrolandtech/projects/sms2.0/database/migrations/tenant/2026_12_09_100001_create_school_records_tables.php
- /home/afrolandtech/projects/sms2.0/docs/evidence/latest/prompt17/phase1-exit-scenario.txt

Sign-off: chief-architect — APPROVED WITH CONDITIONS (2026-12-09) — conditions: (1) A17-1, A17-2, A17-3 and A17-4 fixed, so the Phase 1 exit evidence and traceability match the matrix, describe fixtures honestly, and live in `docs/evidence/PROMPT_17/`; (2) A17-5 resolved by option (a), or by option (b) with the ADR corrected and P17-F5 recorded; (3) `make test-fast` and `make e2e` green, with counts recorded in REPORT.md and the PHASE_1_EXIT Verdict; (4) independent code-reviewer and security-engineer reviews recorded, because authorization, tenancy and student visibility changed (rule 9); (5) the exit is valid for a test school only until AfroLandTech answers Q-085. A17-6 to A17-13 are not blocking and should be recorded as follow-ups or notes.
