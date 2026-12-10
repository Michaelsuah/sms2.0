# Staff records, classes, subjects, enrolment, timetable and Class Sponsors (Prompt 17)

Modules `app/Modules/Staff`, `Classes`, `Subjects`, `Enrollment`, `Timetable` and `ClassSponsors`. All of them use the school database. Design and reasons: ADR 0022. Requirements HR-01, CLS-01, CLS-02, CLS-03, STU-05 and AUZ-03. Sections §10.1, §10.2, §10.3, §10.3.1, §10.10, §16.1, §16.2 and §27 (Phase 1). Session decisions D17-1 to D17-4 are in `docs/decisions/2026-12-09-prompt-17-decisions.md`. School administrator quick guide: `docs/guides/classes-subjects-and-sponsors.md`.

Every feature here belongs to the D-49 base set: it is Active in every school and cannot be deactivated. The features are `hr.staff_records`, `classes`, `subjects`, `class_subjects`, `class_sponsors`, `students.enrollment` and `timetable`.

## For other modules

- **Who teaches what, who sponsors which class:** ask `ScopeEvaluator` (`allows($user, $permission, ScopeTarget)` or `activeAssignments($user)`). Do not query `class_subject_assignments` or `class_sponsor_assignments` yourself. The evaluator gets assignments through the `SchoolAssignments` interface, which the ClassSponsors module binds. It answers once per school, user and day, then memoises the result.
- **Targets** are built from ULIDs: `ScopeTarget::classSubject($yearId, $sectionId, $subjectId)` and `ScopeTarget::gradeSheet(...)`. An id from another school never matches anything.
- **Teaching staff:** `App\Modules\Staff\Api\TeachingStaff` lists who may be assigned. That means an active staff record linked to an active account that holds `grades.enter`.
- **Students in a class:** `Enrollment` rows with an open `effective_to` (`null`), or one on or after the day you ask about. A learner has at most one open enrolment per year.
- **Status changes:** enrolling calls `StudentLifecycle::record()` inside its own transaction. Use the same pattern for promotion (Prompt 22).
- **Student visibility:** `StudentAuthority::restrict()` narrows a student query to what the user may see, and `canSee()` answers for one learner. When `seesAll()` is false, the record must hide contacts and history (D17-1).
- **Records are never deleted.** Leaving, ending and moving are recorded with dates and a reason. Codes never change. This applies to the employee number and the subject code.

## Data (school database)

| Table | What | Rules enforced by the database |
|---|---|---|
| `staff`, `staff_positions`, `departments` | Base staff records (§10.10 rows 1, 2 and 4) and dated positions | `employee_number` unique; `user_id` unique (one record per account) |
| `employee_number_counters` | One row per frame (the pattern with the year filled in) | Row lock in the creating transaction; numbers never reused |
| `class_levels`, `class_sections` | Levels (Grade 10, with a graduating flag) and the classes of a year (Grade 10A, optional capacity) | Section name unique per year |
| `subjects`, `subject_academic_levels` | The school's subject list and the levels each subject is taught at | Code unique and permanent |
| `class_subject_assignments` | Who teaches a subject in a class, with dates | One open teacher per class and subject |
| `class_sponsor_assignments`, `assistant_sponsor_grants` | Class Sponsor or Assistant Sponsor, with dates, and the report × action grants of an assistant | One open primary sponsor per class; one open place per person per class |
| `enrollments` | A learner in a class for a year, with dates and an end status | One open enrolment per learner and year |
| `timetable_slots`, `timetable_entries`, `rooms` | Periods per weekday, lessons, and rooms | No class, teacher or room in two lessons in one slot |

The "one open …" rules use generated stored columns with unique indexes (ADR 0022 §5). The services also lock the class section row, so a refusal reads as a plain sentence. `tests/Acceptance/Prompt17/ConcurrencyTest.php` proves the sponsor rule, the employee numbers and the slot overlap rule with separate processes.

Academic years and levels belong to the AcademicCalendar module. These modules read them only through `App\Modules\AcademicCalendar\Api` (§9.11.6, ACS-06), never its models or tables. So `academic_year_id` and `academic_level_id` have no foreign key. Each module registers its tables with `CalendarReferences` in its service provider. A year in use is then never deleted, and a level in use is retired rather than deleted (ADR 0022 §2).

## Services

| Service | Main methods | Permission |
|---|---|---|
| `Staff\Actions\StaffRecords` | `create`, `update`, `changePosition`, `linkAccount`, `recordLeaving`, `setPhoto`, `addDepartment`, `retireDepartment` | `staff.manage` (two-step login, D-61); viewing `staff.view` (audited) |
| `Staff\Actions\EmployeeNumbers` | `validate` (the pattern), `prepare` (the counter row, before the transaction), `next` (inside the creating transaction) | — |
| `Classes\Actions\ClassRecords` | `addLevel`, `updateLevel`, `retireLevel`, `addSection`, `updateSection`, `removeSection` (unused sections only) | `classes.manage` |
| `Subjects\Actions\Subjects` | `add`, `update`, `retire`, `offeredIn` and `curriculumGaps` (curriculum check, P15-F4) | `subjects.manage` |
| `Classes\Actions\ClassSubjects` | `assign`, `changeTeacher`, `end` | `class_subjects.assign` |
| `ClassSponsors\Actions\Sponsors` | `assign` (primary or assistant), `changePrimary`, `end`, `grant`, `revoke`, `unsponsored` | `sponsors.assign` |
| `Enrollment\Actions\Enrollments` | `enroll`, `move`, `end` | `enrollment.manage` |
| `Timetable\Actions\Timetable` | `addSlot`, `copyDay`, `removeSlot`, `addRoom`, `retireRoom`, `place`, `remove`, `lessonsNeedingAttention`, `moveLessons` | `timetable.manage`; viewing `timetable.view` |

Every write is checked by the service itself: permission, base feature state, open academic year, then the rule. Refusals are `RecordRefused` with field errors. Every change is audited, and an audit entry never contains personal values.

## Rules worth knowing

- **Employee numbers:** the pattern defaults to `EMP-{SEQ:4}`. The school may use `{YEAR}` and one `{SEQ:n}` with n from 3 to 6. A frame that runs out is refused with "widen the pattern".
- **Age** is never a reason to refuse enrolment (§10.2).
- **A full class (D17-2)** takes a learner only with a typed reason.
- **Class Sponsors (§10.3.1):** a class has exactly one primary sponsor at a time.
  - By default a teacher sponsors one class per year (D17-3). The school can switch on "a teacher may sponsor several classes".
  - Assistant Sponsors start with no report rights. Each grant is a single report × action pair, given and revoked by the administrator, and takes effect at once.
  - Sponsorship covers the grade sheets of the class. It never lets anyone enter marks in a subject the person does not teach.
- **Timetable:** a lesson's teacher must hold the open class-subject assignment. After a change of teacher, the old teacher's lessons are listed in a warning on the timetable page, where one action hands them over.
- **Closed years (D17-5):** a closed year is history. Its assignments give no scope, and nothing in it is added, ended or removed.
- **Account link (D17-7):** the sign-in account of a staff record cannot change while the record teaches, sponsors or has lessons.
- **Last administrator (P15-F10):** removing a role, revoking a permission, suspending an account or resetting its two-step login is refused if afterwards no active staff account would hold `roles.manage` (or `users.manage`).

## Screens

| Path | Who | What |
|---|---|---|
| `/school/staff` | `staff.view` (School Administrator, Principal, HR Officer) | Staff list, add a staff member, employee number pattern, departments |
| `/school/staff/{id}` | `staff.view`; changes need `staff.manage` | Profile, contacts, emergency contact, positions, photo, sign-in account link, leaving |
| `/school/classes` | `classes.manage` | Class levels and the classes of each year |
| `/school/subjects` | `subjects.manage` | Subjects, levels, curriculum subjects not yet added |
| `/school/teachers-by-class` | `class_subjects.assign` | Subjects of a class and who teaches each |
| `/school/class-sponsors` | `sponsors.assign` | Sponsor of each class, assistants and their grants, history, the "several classes" setting |
| `/school/enrolment` | `enrollment.manage` | Learners of a class; enrol, move, end |
| `/school/timetable` | `timetable.view`; changes need `timetable.manage` | A class, teacher or student timetable; slots, rooms, lessons. A teacher sees their own timetable and their classes |

Dashboard widgets:
- "Classes without a Class Sponsor": administrators.
- "My class": a Class Sponsor.

Every route is in `tests/Authorization/matrix.php`. Isolation tests: `tests/Isolation/SchoolRecordsIsolationTest.php`.
