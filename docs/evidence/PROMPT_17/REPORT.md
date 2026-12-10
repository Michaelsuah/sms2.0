# Prompt 17 — Classes, subjects, timetable, Class Sponsors and base staff records (Phase 1 exit) — Final Report

**Status:** Passed with recorded deferrals (10 December 2026). Still open: the §13 manual check by a person (`MANUAL_CHECK.md`). The Phase 1 exit verdict and sign-off are in `docs/evidence/PHASE_1_EXIT.md`.

**Branch:** `prompt/17-classes-timetable-staff`, cut at e3c9020 (main after PR #23). The decisions commit is ee731c3; the commits after it are listed in the register row and the PR. AfroLandTech answered D17-1 to D17-7 in session (recommended option each).

**Current state found at start:**
- **Reused:**
  - the Prompt 07 `ScopeEvaluator` and `GradeSheetPolicy`, and the report × action grant model;
  - the Prompt 15 `AcademicCalendar\Api`, academic years and levels;
  - the Prompt 16 students, `StudentLifecycle` and `StudentAuthority`;
  - `FileStore` and `PhotoSanitizer`, the feature catalog and the permission catalog.
- **Missing or replaced:**
  - staff, class, subject, enrolment, timetable and sponsor tables, services and screens;
  - Prompt 07's opaque `assignments` table and `AssignmentService`, which held strings with no keys (register item owned by Prompt 17). They are replaced by real assignment records.

## Requirements addressed

| ID | Status | Notes |
|---|---|---|
| HR-01 | Done | Base staff records: profile, photo without metadata, contacts, emergency contact, dated positions, departments, account link, leaving. Employee numbers come from a school pattern with a locked counter per frame and are never reused. The 50-process test is in `ConcurrencyTest` |
| CLS-01 | Done | Class levels (graduating flag), classes per year with optional capacity, subjects with permanent codes taught at chosen levels, offered according to the year's curriculum (P15-F4), dated teachers by class |
| CLS-02 | Done | Exactly one open primary sponsor per class, enforced by the database (20-process test). One sponsorship per teacher unless the school allows more (D17-3). Assistant Sponsors start with no rights and get single report × action grants. Sponsorship never gives grade entry on other subjects. Dashboard widgets "Classes without a Class Sponsor" and "My class" |
| CLS-03 | Done | Slots per weekday that never overlap (year lock; 20-process test), rooms, lessons. Class, teacher and room clashes are refused by the database. Lessons of a replaced teacher are listed and handed over in one action. Class, teacher, student and own views |
| STU-05 | Partial | One open enrolment per learner and year (database), status Enrolled in the same transaction, age never checked, a full class only with a reason (D17-2), move and end with dates, leaving ends enrolments. **Not done:** optional subjects per learner (P17-F4, Prompt 20); N17-13 |
| AUZ-03 | Extended | Assignments are real records read by `ScopeEvaluator` through the `SchoolAssignments` interface. There is no scope after a year closes (D17-5), and the scope memo is cleared when an account link changes. Teachers see only the learners of their classes, as a limited record (D17-1, D17-6) |
| TEN-03, TEN-06, TEN-11 | Extended | An A-vs-B isolation test for every new page, action, form mode and widget (`tests/Isolation/SchoolRecordsIsolationTest.php`) |

Follow-ups closed here: P07-F7, P15-F4, P15-F9, P15-F10 (Q-147), P15-F11, P16-F1, P16-F16, P16-F18 and P16-F21. P16-F12, F15, F17, F19 and F20 moved to Prompt 41 (D17-4).

## What was built

The details are in ADR 0022 and `docs/modules/school-records.md`.
- **`app/Modules/Staff`:** `StaffRecords`, `EmployeeNumbers` (school pattern, locked counter), `TeachingStaff` (Api), and the staff list and staff member pages.
- **`app/Modules/Classes`:**
  - `ClassRecords` and `ClassSubjects`;
  - the shared kernel: `SchoolRecordsAuthority`, `RecordRefused`, `Reason`, `OpenYear`, and the `RecordsPage` trait, which re-authorizes on every request;
  - the classes page and the teachers-by-class page.
- **`app/Modules/Subjects`:** the subject list, with the levels kept in the module's own table.
- **`app/Modules/Enrollment`:** `Enrollments` (enrol, move, end), which needs school-wide student scope (S17-6), and the enrolment page.
- **`app/Modules/Timetable`:** `Timetable` (slots, copy a day, place, remove, hand over lessons), the timetable page, and the "My lessons today" widget.
- **`app/Modules/ClassSponsors`:**
  - `Sponsors` (assign, change primary, end, grant, revoke);
  - `EloquentSchoolAssignments`, which binds `SchoolAssignments`;
  - the sponsors page and two dashboard widgets.
- **`app/Modules/AcademicCalendar/Api`:**
  - `CalendarReferences`, which registers tables of other modules that hold a year or level id;
  - `AcademicCalendar::lockYear()` and `openYearIds()`;
  - `YearRef::isClosed()` and `covers()`.
- **Security follow-ups (D17-4):**
  - `AdministrationContinuity`: last-administrator protection under a lock, with an alert on suspending an administrator;
  - a cap on staff invitations;
  - `AtomicLimit`;
  - the shared `App\Support\Files\PhotoSanitizer`;
  - an end-to-end EXIF test.
- **Catalogs:** feature catalog version 8, with seven base features moved to pilot. Permission catalog version 6: `staff.view` and `staff.manage` are two-step-login (D-61), plus `classes.manage`, `subjects.manage`, `class_subjects.assign`, `sponsors.assign`, `enrollment.manage` and `timetable.manage`.
- **Routes and data:** `routes/school-records.php` (eight pages), matrix rows, menus, the set-up checklist links, and data classification for every new table.
- **Demo and e2e accounts:** demo1 `teacher2`; e2e `records-*` and `teacher-*` accounts; `AcademicCalendar\Testing\E2eCalendarSeeder`.

## Database changes

Tenant migration `2026_12_09_100001`:
- **New tables:** `departments`, `staff`, `staff_positions`, `employee_number_counters`, `class_levels`, `class_sections`, `subjects`, `subject_academic_levels`, `class_subject_assignments`, `class_sponsor_assignments`, `enrollments`, `rooms`, `timetable_slots` and `timetable_entries`. `assistant_sponsor_grants` is rebuilt.
- **Dropped:** Prompt 07's `assignments`. Its `down()` recreates it.
- **"One open …" rules:** generated stored columns with unique indexes, for the primary sponsor, the teacher per subject, the enrolment per year and the assistant grant. Unique indexes also catch timetable clashes.
- **No foreign keys into the AcademicCalendar tables** (§9.11.6). `CalendarReferences` keeps used years from being deleted and makes used levels retire instead (ADR 0022 §2, N17-14).
- **Classification:** every table is classified in `config/data_classification.php`. The dropped `assignments` stays classified because a rollback recreates it.

## Acceptance criteria

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | The base school record set is complete and always active (D-49) | **PASS** | `tests/Acceptance/Prompt17/Ac1BaseRecordsTest.php` (5 tests); `ConcurrencyTest` (employee numbers) |
| AC2 | Sponsor model exactly per §10.3.1, assignment + permission enforced on the server | **PASS** | `Ac2SponsorModelTest.php` (9 tests); `ConcurrencyTest` (primary sponsor); Prompt 07 `Ac3PermissionAndScopeTest` on real assignments |
| AC3 | The timetable works with clash detection | **PASS** | `Ac3TimetableTest.php` (5 tests); `ConcurrencyTest` (slots) |
| AC4 | §27 Phase 1 exit: a pilot school is onboarded, located, configured and registers learners with correct IDs; evidence recorded and signed off | **PASS (test school)** | `Ac4PhaseOneExitTest.php`; `tests/e2e/phase1-exit.spec.ts`; `docs/evidence/PHASE_1_EXIT.md`, signed off by the chief architect with conditions. A real school is not claimed: Q-085 answered as D17-8 (test school for Phase 1; §33.6 applies to the first real school) |

**A17-9.** Grade-sheet coverage is at the policy level: Ac2 and Prompt 07 Ac3 prove that permission and an active assignment are both needed. The grade-sheet routes, their matrix rows, and the audit of sponsor view, compile, print and download belong to Prompt 21, which builds those screens.

The §13 manual check (an administrator appoints a teacher as Class Sponsor and an Assistant Sponsor with one grant; each signs in and sees exactly that) is **open**: see `MANUAL_CHECK.md`. It is not claimed. The same behaviour is covered by the "§13" test in `tests/Feature/SchoolRecords/ReviewFindingsTest.php`.

## Reviews

All three reviews are in `docs/reviews/prompt-17-*.md`, and their resolution is in `REVIEW_RESOLUTION.md`.
- **Code reviewer: fail (5 major, no blocker).** All major and minor findings are fixed, each with a regression test.
- **Security engineer: no critical or high findings; 2 medium, 7 low.** All are fixed. S17-1, S17-2 and S17-8 needed product answers, given as D17-7, D17-5 and D17-6.
- **Chief architect: approve with conditions.**
  - A17-1 to A17-5 are fixed.
  - A17-7 (module boundaries) is P17-F5.
  - A17-9 is stated above.
  - The sign-off conditions are met in `PHASE_1_EXIT.md`.

**Found after the reviews, by the full gate:** the Prompt 17 modules had used the AcademicCalendar models and tables directly. That breaks the Prompt 15 contract (ACS-06, §9.11.6), and its acceptance test caught it. The test was not changed. The code now goes through the API, with `CalendarReferences` instead of cross-module foreign keys (N17-14, ADR 0022 §2). The same run also showed that the first S17-5 fix refused the ordinary D-61 recovery that Prompt 06 AC2 requires. It now uses the review's narrower option: refuse only when no activation link can reach the last activated administrator.

## Tests

Final run on a fresh test stack, 10 December 2026:

| Run | Result |
|---|---|
| `make test-fast` | Exit 0, on the code of commit b26c101 (laravel/framework 13.46.0; later commits change only documents) |
| Hooks, Gitleaks, Pint, PHPStan | Hook fixtures 152/152 (required 14/14); Gitleaks: no leaks (positive control detected); Pint: 1,010 files; PHPStan: no errors |
| Pest | 1,518 passed (22,764 assertions), 0 failed, 0 skipped, in 1,457 s |
| Coverage gate | `app/Modules` 84.6 % of 13,858 statements; `app/Support` 90.5 % of 996 statements (minimum 60 % each); all of `app/` 85.1 % (informational) |
| Isolation group | 144 passed (567 assertions), in 894 s |
| `make e2e` | 67 passed (desktop Chromium and mobile), with the axe gate; includes `phase1-exit.spec.ts` on both projects |
| `make scan` | Clean. Gitleaks: no leaks. Trivy fs and config: clean. Trivy images app, backup and tiles: no HIGH or CRITICAL. Composer audit: no advisories (the two ignored under N17-15 are not counted). npm audit: 0. The first attempt stopped before scanning, on a temporary Docker Hub DNS failure; the repeat ran in full |

New tests for Prompt 17:
- `tests/Acceptance/Prompt17`: 22 tests (AC1 5, AC2 8, AC3 5, AC4 1, concurrency 3).
- `tests/Feature/SchoolRecords`: 20 tests (pages 3, student visibility 3, review regressions 14).
- `tests/Feature/Security/Prompt17FollowUpsTest.php`: 6 tests.
- Isolation: `SchoolRecordsIsolationTest`, 6 tests.
- Permission matrix: 8 rows.
- Browser: `phase1-exit.spec.ts`, 1 journey × 2 projects.

Outputs are in `test-output/`, with SHA-256 values in `test-output/MANIFEST.md`.

### Concurrency evidence

`tests/Acceptance/Prompt17/ConcurrencyTest.php` uses separate PHP processes started at the same moment (`tests/Fixtures/SchoolRecords/concurrent-action.php`):

```
50 parallel processes created 50 staff records at 2026-12-10 17:22:30 UTC.
Employee numbers (sorted): EMP-0001 … EMP-0050. Unique: 50.

20 parallel processes asked to make 20 different teachers the primary Class Sponsor of one class at 2026-12-10 17:21:50 UTC.
Assigned: 1 (assigned 01m9gfkft9ea0avtzh5bcm8d0h). Refused: 19. Open primary sponsors of the class afterwards: 1.

20 parallel processes added 20 mutually overlapping Monday slots at 2026-12-10 17:22:57 UTC.
Added: 1. Refused: 19. Monday slots afterwards: 1.
```

### Changed earlier tests, each for a recorded reason

None of these was skipped or weakened. Each asserts the same rule, or more.
- **Prompt 07 AC3, `Feature/Authorization/ReviewFixesTest`, `Isolation/AuthorizationIsolationTest`, Prompt 08 AC2, `Feature/Dashboard/DashboardVisibilityTest`:** the removed `AssignmentService` is replaced by real assignment records (`tests/Fixtures/SchoolRecords/Assignments`). The assertions are unchanged. Refusals are now `RecordRefused`, and the audit actions are the Classes module's.
- **Prompt 08 AC1:** adds the seven Prompt 17 pilot entries (D9-1), as every prompt does.
- **Prompt 05 AC1, schema check:** Prompt 17 is the first migration that drops an earlier table. The helper replays each `up()` in file order, creates adding and drops removing, so the comparison is still exact.
- **`Feature/Dashboard/SetupChecklistTest`:** the classes, staff and accounts steps have screens now. The "opens later" message is still asserted, for the grading step.
- **`Feature/Students/ReviewFindingsTest` C16-6:** "Enrolled" is no longer a manual status, because it comes with a class placement (C17-3). The test asserts that setting it by hand is refused.
- **`Feature/Mapping/ReviewFindingsTest`:** `PhotoSanitizer` moved to `App\Support\Files` (P15-F9), and its refusal is `UnreadablePhoto`.
- **Permission matrix:** the Teacher cells for the student list and page stay 403, because the matrix teacher has no assignment (D17-1). `StudentVisibilityTest` proves an assigned teacher's 200. A `staff` sample id was added for the new routes.
- **`Isolation/QueueIsolationTest` (real worker):** the in-test `queue:work` now gets `--memory=4096`. In the serial isolation run the test process holds more than the worker's default 128 MB. A worker over its limit stops after the job in hand, so job B stayed queued. This was diagnosed by printing the leftover job (never reserved, 0 attempts). The test only began to fail when Prompt 17 grew the isolation group. The isolation assertions are unchanged.
- **`Unit/Engineering/QualityGateConfigurationTest` (Prompt 03 guard):** it refused any `config.audit` section in `composer.json`. AfroLandTech decided (N17-15) to ignore two Packagist advisories whose published ranges match every laravel/framework version, so that 13.46.0 could be installed. The guard now requires that section to hold exactly those two IDs, each with a reason citing N17-15, and nothing else. Any other ignore or audit setting still fails.
- **Prompt 17 AC1, AC3 and AC4:** after the ACS-06 fix, the services take a year id instead of the AcademicCalendar model. The calls were changed; the assertions were not.

## External gates honoured

- No national curriculum, timetable template or staff numbering rule was invented. Schools define their own slots, subjects and employee-number pattern (§10.3.2, §10.10).
- No statutory age rule: enrolment never checks age (§10.2).
- No retention period was invented for the new tables (P17-F3, Prompt 41).
- No capacity figure: the concurrency process counts are test-stack settings.
- No real school is claimed for the Phase 1 exit (Q-085, answered as D17-8).

## ADRs written

ADR 0022 (`docs/adr/0022-school-records-classes-sponsors.md`), updated after the reviews and the gate: §2, §4, §5, §10 and §12. Implementation choices are labelled IMPL-REC.

## Deviations, open issues and questions for AfroLandTech

- **Decisions answered in the session (recommended option each):** D17-1 to D17-4 (9 December), D17-5 to D17-7 (review answers) D17-8 (Q-085) and D17-9 (Q-155), both 10 December. N17-15 (10 December): ignore exactly two Packagist advisories with malformed ranges, so that laravel/framework 13.46.0 can be installed. The Prompt 03 guard test is frozen to those two IDs.
- **Open questions:** none left from Prompt 17. Q-085 was answered as D17-8. Q-155 was answered as D17-9: a teacher is a holder of `grades.enter`, as built.
- **Follow-ups:**
  - P17-F1 to P17-F5 (`docs/decisions/2026-12-09-prompt-17-decisions.md`).
  - P17-F6 (Prompt 18): the test suite never drops the school databases it provisions. With Prompt 17's tables they filled the test MySQL tmpfs (about 7.9 GB, half the host memory) and the gate hung. The interim fix is `--innodb-file-per-table=OFF` in `compose.test.yaml`, test stack only; the fill peaked at 4.4 GB in the main run.
- **Incidents in the session:**
  - A reviewer agent's cleanup trap took the shared test stack down during a run. The run was discarded and repeated.
  - One gate run was started on a test MySQL still holding a targeted run's school databases, and hung when its RAM disk filled. It was stopped and repeated on a fresh stack. Neither incident is counted as a result.

## Next prompt readiness

**Yes, with conditions.** Prompt 18 (Notification Engine) can start. Before Prompt 17 is merged:
1. Open the PR; CI must pass.
2. AfroLandTech must approve the PR and the Phase 1 exit (`PHASE_1_EXIT.md`).
3. A person must do the §13 manual check.
4. The `phase-1` tag is created on the merge commit, after approval.
