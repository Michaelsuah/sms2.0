# Prompt 17 — review resolution

Three independent reviews ran on 9 December 2026 against the uncommitted branch `prompt/17-classes-timetable-staff` (governance rule 9: authorization, tenancy and student visibility changed):

- code-reviewer: C17-1 to C17-15;
- security-engineer: S17-1 to S17-9;
- chief-architect: A17-1 to A17-13, with the sign-off conditions.

Three findings needed a product answer. AfroLandTech answered them in the session as D17-5, D17-6 and D17-7, recorded in `docs/decisions/2026-12-09-prompt-17-decisions.md`.

The regression tests are in `tests/Feature/SchoolRecords/ReviewFindingsTest.php` unless another file is named.

## Code review

| ID | Severity | Finding | Resolution | Test |
|---|---|---|---|---|
| C17-1 | Major | `linkAccount` moved a teacher's scope without the assignment permissions | Fixed (D17-7). The link cannot change while the record has open assignments or lessons. The account must be active. A race on the unique index becomes a plain refusal, and the scope memo is cleared | S17-1 test |
| C17-2 | Major | Withdrawing a learner left the enrolment open | Fixed. Leaving ends the learner's running enrolments in open years, in the same transaction (audited). `restrict()` leaves out learners who have left | C17-2 test |
| C17-3 | Major | "Enrolled" could be set by hand without a class | Fixed. Enrolled is no longer a manual status; it comes with a class placement. The P16-F1 closure stands | C17-3 test; `tests/Feature/Students/ReviewFindingsTest.php` C16-6 updated |
| C17-4 | Major | Overlapping enrolments in one year | Fixed. A new enrolment is refused while one ends on or after its start date. End dates must fall inside the year | C17-4 test |
| C17-5 | Major | The matrix expected 200/404 for a Teacher without an assignment | Matrix corrected to 403, as D17-1 requires ("with no assignment, none at all"). An assigned teacher's 200 is proven in `StudentVisibilityTest` | `tests/Authorization` (34 passed) |
| C17-6 | Minor | Enrolment read the learner's status before the lock | Fixed. The "has left" and re-entry checks are repeated on the locked row | C17-2/C17-4 tests (paths) |
| C17-7 | Minor | D17-3 (one primary sponsorship per teacher) was not safe under concurrency | Fixed. The staff row is locked first, then the class section (no other path locks staff rows, so no cycle) | `tests/Acceptance/Prompt17/ConcurrencyTest.php` (sponsor case still one winner) |
| C17-8 | Minor | Grant checked the assignment before the lock | Fixed. Re-checked on the locked row, and a unique index `one_open_grant` was added | C17-8 test |
| C17-9 | Minor | Closed-year history could still be changed | Fixed. `OpenYear::require`/`requireWithin` added to ending assignments, sponsorships and enrolments, grant and revoke, removing slots and lessons, copying a day, and handing over lessons | C17-9 test; Ac3 closed-year assertions |
| C17-10 | Minor | "Open" and "active today" were used inconsistently | Fixed where it decides access or a handover. `restrict()` uses enrolments running today. A lesson needs attention only after the old assignment has ended. A handover waits for the new teacher's start date. Capacity counts every enrolment not yet ended | C17-10 test |
| C17-11 | Minor | A race in `moveLessons` gave a 500 | Fixed. The checks and changes run in one transaction under the section lock, and a unique violation becomes a plain refusal | — (race; code path) |
| C17-12 | Minor | An isolation assertion used an invalid mode | Fixed (`'primary'`) | `SchoolRecordsIsolationTest` |
| C17-13 | Minor | The staff page audited a view before authorizing | Fixed. `RecordsPage` authorizes in a boot hook, which runs before `mount` on every request | S17-4 test |
| C17-14 | Minor | The limited record showed date of birth, sex, age | Fixed (D17-6) | S17-8 test |
| C17-15 | Nit | The timetable test title claimed a closed-year check | Assertions added for a closed year: no add, no copy, no remove | `Ac3TimetableTest` |

## Security review

| ID | Severity | Resolution |
|---|---|---|
| S17-1 | Medium | = C17-1 (D17-7) |
| S17-2 | Medium | Fixed (D17-5). `EloquentSchoolAssignments` gives scope only for years that are not Closed and have not ended. Test S17-2 |
| S17-3 | Low | = C17-9 |
| S17-4 | Low | = C17-13 |
| S17-5 | Low | Fixed with the review's second option. Resetting two-step login runs under the `AdministrationContinuity` lock. It is refused only for the last activated administrator when no activation link can reach them (no email, and no phone with SMS delivery), because nobody could then set two-step login up again. With a reachable contact the reset is the ordinary D-61 recovery, which Prompt 06 AC2 requires. The first version refused every such reset and failed that acceptance test in the full gate. `AccountController` shows the refusal as a message. Test S17-5 covers both cases |
| S17-6 | Low | Fixed. The Enrolment page and the `Enrollments` service also need school-wide student scope. Test S17-6 |
| S17-7 | Low | Fixed. A-vs-B cases were added for staff (department, account link), classes (levels), subjects, assignment and sponsor change/end modes, enrolment move/end, timetable add/copy/place, and the three widgets. School B's own data is checked too. `SchoolRecordsIsolationTest` |
| S17-8 | Low | = C17-14 (D17-6) |
| S17-9 | Low | = C17-8 |

**Incident during the review.** Both review agents started targeted test runs in the shared test stack. A cleanup trap in one of them brought the stack down while the first `make test-fast` was running. That gate run was discarded and the stack restarted. The gate results in `REPORT.md` come from a clean run after all fixes, with nothing else using the stack.

## Architecture review

| ID | Severity | Resolution |
|---|---|---|
| A17-1 | Medium | Fixed. The `PHASE_1_EXIT.md` statuses are copied from the traceability matrix |
| A17-2 | Medium | Fixed. HR-01, CLS-01–CLS-03, STU-05 (Partial, P17-F4) and AUZ-03 updated in `docs/traceability/TRACEABILITY_MATRIX.md` |
| A17-3 | Medium | Fixed. Evidence is under `docs/evidence/PROMPT_17/`; the Verdict is filled after the gates |
| A17-4 | Medium | Fixed. The exit document lists each fixture and where the real flow is proven; the browser run is described as configure + register on a seeded school |
| A17-5 | Medium | Fixed with option (a). `addSlot` locks the academic year row around the overlap check. New test: 20 parallel overlapping slots, exactly one added. ADR §5 updated |
| A17-6 | Low | Q-155 raised ("who counts as a teacher"), built as (a); answered as (a) on 2026-12-10 (D17-9) |
| A17-7 | Low | Follow-up P17-F5 (Prompt 19): move the shared kernel out of Classes; add an `Enrollment\Api` |
| A17-8 | Low | ADR §12 corrected: both staff permissions require two-step login |
| A17-9 | Low | Stated in `REPORT.md`: grade-sheet coverage is at policy level (Ac2, Prompt 07 Ac3). The routes, matrix rows and the sponsor view/compile/print/download audit belong to Prompt 21 |
| A17-10 | Low | Fixed. §27 Phase 1 bullet table added to `PHASE_1_EXIT.md` |
| A17-11 | Info | Register rows 06–16 now say merged (checked against `origin/main`) |
| A17-12 | Info | Q-085/N24 remains open; the exit is for a test school only |
| A17-13 | Info | Accepted |

## Architecture addendum (10 December 2026)

After the three reviews, the full gate found that the Prompt 17 modules used the AcademicCalendar models and tables directly (ACS-06, §9.11.6). The fix (N17-14, ADR 0022 §2) had its own read-only review by the chief architect: `docs/reviews/prompt-17-architecture-review-addendum.md`. Verdict: **PASS**. The earlier sign-off stands, with condition C6 added.

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| AX-1 | Low | Deleting an unused level is not serialised with `subject_academic_levels` writes either, not only with `class_levels` | ADR 0022 §2 and N17-14 now name both tables (C6, done). A `lockLevel()` API is follow-up P17-F5 (Prompt 19) |
| AX-2 | Low | Prompt 16 year and level columns (`student_status_history`, `applicants`) are not registered with `CalendarReferences` | This predates the fix. Follow-up P17-F5 |
| AX-3 | Low | No test checks that every year or level column is registered | Follow-up P17-F5: a schema-scan architecture test with a negative control |
| AX-4 | Info | The contract test's regex does not catch aliased table names | Noted. The test may be hardened but never weakened |
| AX-5 | Info | The narrower S17-5 rule restores the ordinary D-61 recovery | Noted |
| AX-6 | Info | `--innodb-file-per-table=OFF` is in the test stack only | Noted (P17-F6) |
