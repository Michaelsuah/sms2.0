# ADR 0022 — Base staff records, classes, subjects, enrolment, timetable and Class Sponsors

- Status: Proposed (Prompt 17). Accepted when AfroLandTech merges the PR.
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document leaves open is marked **[IMPL-REC]**. The session decisions D17-1 to D17-4 are in `docs/decisions/2026-12-09-prompt-17-decisions.md`.
- **Date:** 9 December 2026 (Prompt 17).
- Requirements: HR-01, CLS-01, CLS-02, CLS-03, STU-05, AUZ-03. Sections: §10.1, §10.2, §10.3, §10.3.1, §10.10, §16.1, §16.2, §21, §27 (Phase 1), §29.B. Decisions: D-49, D-52, D-61.

## 1. Context

Phase 1 ends when a pilot school can be onboarded, located and configured, and can register learners with correct IDs (§27). Prompts 12–16 built onboarding, location, configuration and learner registration. Prompt 17 adds the records every later academic module depends on:

- staff with server-generated employee numbers (§10.10);
- class levels and classes (sections) per academic year;
- subjects, and teachers by class and subject (§10.3);
- learners enrolled in a class (§10.2);
- a weekly timetable;
- the Class Sponsor model (§10.3.1).

Prompt 07 stored assignments as opaque strings because classes did not exist yet. This ADR replaces them with real records.

## 2. Modules and data placement

All tables are school (tenant) tables. Nothing new is central. The data classification is in `config/data_classification.php`.

| Module | Tables | Feature (D-49 base set) |
|---|---|---|
| `Staff` | `staff`, `staff_positions`, `departments`, `employee_number_counters` | `hr.staff_records` |
| `Classes` | `class_levels`, `class_sections`, `class_subject_assignments` | `classes`, `class_subjects` |
| `Subjects` | `subjects`, `subject_academic_levels` | `subjects` |
| `Enrollment` | `enrollments` | `students.enrollment` |
| `Timetable` | `timetable_slots`, `timetable_entries`, `rooms` | `timetable` |
| `ClassSponsors` | `class_sponsor_assignments`, `assistant_sponsor_grants` (rebuilt) | `class_sponsors` |

- These features are base features: Active in every school and never deactivatable (D-49, §29.B). Their release status moves from In development to Pilot (catalog version 8).
- Prompt 07's `assignments` and `assistant_sponsor_grants` tables, the `Assignment` and `AssistantSponsorGrant` models and `AssignmentService` are removed. The migration drops the two tables (no school held real data in them), and its `down()` recreates them.
- Codes are permanent strings: the employee number and the subject code cannot be changed. Staff records and enrolments are never deleted; leaving and ending are recorded with dates.
- **Academic years and levels are reached only through `App\Modules\AcademicCalendar\Api` (§9.11.6, ACS-06) [IMPL-REC for the mechanism].** The Prompt 15 contract test (`tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php`) forbids other modules from naming the AcademicCalendar models or tables. The first full gate run of Prompt 17 failed it, so the following was done:
  - The services take a year id. `OpenYear` reads a `YearRef` (`find`, `lock`, `require`, `requireWithin`, `current`).
  - The API gained `lockYear()` (the per-year lock of §5), `openYearIds()`, and `YearRef::isClosed()` / `covers()`.
  - `academic_year_id` and `academic_level_id` are indexed columns with **no foreign key** into the AcademicCalendar tables.
  - Integrity is kept instead by `App\Modules\AcademicCalendar\Api\CalendarReferences`. Each module registers the tables that hold a year or level id. `AcademicYears::delete` refuses a Draft year that any of them uses. `AcademicLevels::retire` retires a used level instead of deleting it. `ClassRecords::addSection` takes the same year lock as the delete, so a year cannot disappear under a new class.
  - Residual (architecture addendum AX-1): the Prompt 15 level removal takes no lock, so two pairs of actions are not serialised:
    - adding a class level (`class_levels`) while an unused academic level is deleted;
    - saving a subject's levels (`subject_academic_levels`, `Subjects` / `syncLevels`) while an unused academic level is deleted.

    Only school administrators do either. The result is a row naming a missing level, shown as "—", with no data loss. The fix is a `lockLevel()` API taken by both sides. It is owned by P17-F5, together with two more items:
    - AX-2: register the Prompt 16 year and level columns (`student_status_history`, `applicants`) with `CalendarReferences`;
    - AX-3: an architecture test that every such column is registered.
  - The e2e year and level are seeded by the module's own `Testing\E2eCalendarSeeder`, which `make e2e` runs after `E2eIdentitySeeder`.

## 3. Who can teach [IMPL-REC]

A **teaching staff member** is an active staff record linked to an active staff account of the same school that holds `grades.enter` (`App\Modules\Staff\Api\TeachingStaff`). Only teaching staff can be:

- a subject teacher;
- a Class Sponsor;
- an Assistant Sponsor;
- timetabled.

§10.3.1 says the sponsor is "a teacher"; the document does not define the term more precisely. Linking a staff record to an account is a separate, audited step on the staff page, so a person can have a staff record without signing in.

## 4. Assignments and the scope evaluator (AUZ-03, §16.2; replaces the Prompt 07 references)

- `class_subject_assignments` and `class_sponsor_assignments` reference `academic_years`, `class_sections`, `subjects` and `staff` with foreign keys. Dates are `effective_from` and an inclusive `effective_to`. A mid-year change ends the current row the day before the new one starts, so history is never overwritten (§10.3.1).
- The Authorization module defines the interface `SchoolAssignments`. It is bound fail-closed by default (`NoSchoolAssignments`). The ClassSponsors module binds the real source (`EloquentSchoolAssignments`): the user's active staff record, then its assignments active on the day, with an assistant's unrevoked grants as `report.action`. This is the same pattern as `GuardianLinks`.
- `ScopeTarget` references are now the ULIDs of the year, the class section and the subject. An id of another school never matches anything.
- Only assignments of an academic year that is not Closed, and whose end date has not passed, give scope (D17-5, security review S17-2).
- `ScopeEvaluator::activeAssignments()` loads a user's assignments once per school, user and day, and memoises the result for the request or job (P07-F7). Details:
  - The evaluator is bound *scoped*.
  - The memo key includes the resolved school, and a school account is answered only in its own school. This means a job that resolves several schools in turn cannot reuse another school's answer. The isolation test found this case.
  - Saving an assignment or grant, or revoking a grant, clears the memo.
- List pages and dashboards (student list, dashboard groups and widgets) ask for the assignment list once and narrow their query. They do not run a policy per row.

## 5. Concurrency [IMPL-REC]

The rules that must hold under parallel requests are enforced by the database. Generated stored columns with unique indexes act as partial unique constraints:

| Rule | Index |
|---|---|
| One open primary sponsor per class (§10.3.1) | `one_open_primary_sponsor_per_class` on (`class_section_id`, `IF(type='primary' AND effective_to IS NULL, 1, NULL)`) |
| One open assistant row per person and class | `one_open_assistant_row_per_person` |
| One open teacher per class and subject | `one_open_teacher_per_class_subject` |
| One open enrolment per learner and year | `one_open_enrolment_per_year` |
| A class, a teacher or a room is never in two lessons in one slot | `clash_class`, `clash_teacher`, `clash_room` on `timetable_entries` |

The services also check first and lock the class section row (`SELECT … FOR UPDATE`), so a refusal is a plain sentence. A unique violation from a race becomes the same sentence.

The clash indexes are per slot. They are per time only because slots of one day never overlap. That rule is an interval check, which a unique index cannot express, so `Timetable::addSlot` locks the academic year row (`FOR UPDATE`) around the overlap check and the insert. Copying a day goes through the same method. This was added after the chief-architect review (A17-5).

Tests:

- `tests/Acceptance/Prompt17/ConcurrencyTest.php` runs 20 separate processes that try to make 20 teachers the primary sponsor of one class. Exactly one succeeds.
- The same file runs 50 processes that create staff records and get 50 unique, gap-free employee numbers.
- The same file runs 20 processes that add 20 overlapping Monday slots. Exactly one is added.

## 6. Employee numbers (§10.10) [IMPL-REC for the pattern rules]

- The school configures the pattern on the Staff page. The default is `EMP-{SEQ:4}`.
- A pattern has exactly one `{SEQ:n}` with n from 3 to 6, at most one `{YEAR}`, otherwise only letters, digits and `- / .`, and at most 32 characters.
- The number comes from `employee_number_counters`, one row per *frame* (the pattern with the year filled in). The row is locked inside the transaction that creates the staff record. The row is created *before* that transaction with `INSERT IGNORE`, the same gap-lock-free pattern as `StudentIdGenerator`.
- A number already used, for example after the school switched patterns and back, is skipped and never reissued.
- Running out of numbers in a frame is refused with a message that says to widen the pattern.

## 7. Enrolment (§10.2, STU-05)

- Enrolling places a learner in a class for a year and turns Registered, Transferred in or Re-enrolled into **Enrolled**. The status change (`StudentLifecycle::record`) happens in the same transaction.
- **Age is never checked** (§10.2: "no student may be denied enrollment because of age").
- A learner who left is refused until re-enrolled (Prompt 16 lifecycle). A Re-enrolled learner needs a placement reason.
- **Full class (D17-2):** enrolling needs a typed reason, which is stored and audited. A class without a capacity has no limit.
- Moving within the year ends the old row (status Moved) the day before. Ending records Withdrawn, Transferred or Completed with a reason.

## 8. Class Sponsors (§10.3.1, §16.1)

- Exactly one active primary sponsor per class and year. Classes without one are listed on the administrator dashboard ("Classes without a Class Sponsor" widget) and on the sponsors page.
- **D17-3:** one primary sponsorship per teacher per year, unless the school turns on "a teacher may sponsor several classes". The same person never holds two places in one class.
- **Assistant Sponsors** start with no report rights. The administrator (`sponsors.assign`) grants single report × action pairs: Master, Periodic or Final, each with view, compile, print or download. Every grant and revocation is audited and takes effect at once.
- A sponsor's assignment covers the three grade sheets of their class. It gives no right to enter marks in subjects other teachers teach: `class_subject` scope needs the teacher's own class-subject assignment.

## 9. Timetable

- Slots belong to an academic year and a weekday. They must not overlap on the same day, and they may be breaks. "Copy Monday to Tuesday–Friday" copies the slots of Monday and skips any that would overlap.
- A lesson (`timetable_entries`) is one class, subject, teacher and optional room in one slot. The teacher must hold the open class-subject assignment. Class, teacher and room clashes are refused (§5).
- After a change of teacher, lessons of the old teacher are listed under "Lessons needing attention", and one action hands them to the current teacher.
- Views:
  - `timetable.manage` and school-wide staff see any class, teacher or student.
  - A teacher sees their own timetable and their classes.

## 10. Student visibility (D17-1, D16-2, P16-F21)

- `StudentAuthority::restrict()` narrows the student list to learners with an open enrolment in a class of one of the user's active class-subject, sponsor or assistant assignments.
- Staff with school-wide scope are unchanged.
- Only enrolments running today count, and never a learner who has left (withdrawn, transferred out, graduated, alumni). Leaving the school ends the learner's running enrolments in the same transaction (code review C17-2).
- For such a teacher the record is limited. It shows no guardian contacts, previous schools, custom fields, status history, external identifiers, date of birth, age or sex (D17-6). It does show the name, the photo, the IDs, the admission date and the class. The hidden values are not sent to the browser as Livewire properties either.
- The student page can no longer set Enrolled by hand: Enrolled comes with a class placement (code review C17-3).
- The Enrolment page lists every learner, so it needs school-wide student scope as well as `enrollment.manage` (security review S17-6).
- The page answers "not found" for any other learner. The photo link is refused.

## 11. Subjects and the curriculum (P15-F4)

- A subject is taught at one or more academic levels.
- When a curriculum version is in effect for the year, the subjects offered in a class are those of its level that the curriculum lists (`curriculum_subjects.subject_ref` = `subjects.code`). Otherwise all subjects of the level are offered.
- The subjects page lists curriculum subjects the school has not created yet ("Add it").

## 12. Staff records and privacy

- Permissions:
  - `staff.view` opens the list and the records. It is held by School Administrator, Principal and HR Officer.
  - `staff.manage` changes records. It is held by School Administrator and HR Officer.
  - Both permissions carry the D-61 flag `M`, so both require two-step login, like `hr.view` (HR users are a D-61 category).
- Opening a record is audited (`staff.record_viewed`).
- Updates audit the names of the changed fields, never the personal values.
- Photos: JPG or PNG, at most 2 MB and 4,000 × 4,000 pixels. Metadata is removed by the shared `App\Support\Files\PhotoSanitizer` (P15-F9, moved from Mapping).
- Leaving the school is refused while the person still holds open assignments or lessons.
- Changing or removing the sign-in account linked to a staff record is refused while the record holds open assignments or lessons (D17-7). Otherwise an HR Officer could move a teacher's class access to another person. A newly linked account must be active.

## 13. Security follow-ups done in Prompt 17 (D17-4)

| Follow-up | What |
|---|---|
| P15-F10 (Q-147 (a) as proposed) | `AdministrationContinuity` refuses removing a role, revoking a permission or suspending an account when afterwards no active, activated staff account of the school would hold `roles.manage`, or `users.manage`. The check runs under a lock on the two permission rows. Suspending an administrator raises the security alert `identity.administrator_suspended`. |
| P15-F11 | Staff invitations are limited per administrator per hour: `alt.staff_invitations.per_administrator_per_hour`, default 20 [IMPL-REC]. Refusals are audited. |
| P16-F16 | `App\Support\Security\AtomicLimit` counts an attempt before checking it (cache increment). It is used for identity checks and the school request limit, and the probe counter uses the incremented value. |
| P16-F18 | A student photo uploaded through the student page is stored without its EXIF metadata (test). |

## 14. Alternatives considered

- **Keep the opaque references and add foreign keys later.** Rejected: every later module (attendance, grades, results) would have had to migrate them.
- **Application-level locks only, no generated-column uniques.** Rejected: a check-then-insert race can still produce two primary sponsors. The database is the last line.
- **Teacher = anyone with the Teacher role template.** Rejected: schools rename and recombine roles. The capability (`grades.enter`) is what the assignment is for.
