# Prompt 17 — code review

Reviewer: code-reviewer (independent agent), 9 December 2026, against the uncommitted branch `prompt/17-classes-timetable-staff`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_17/REVIEW_RESOLUTION.md`.

---

## Prompt 17 code review: verdict FAIL (not ready to merge)

There are no blockers, but 5 major items are open (C17-1 to C17-5), so the critical-component gate (governance rule 9) does not pass yet. This is a read-only review: I edited no files.

Requirements in scope: HR-01, CLS-01, CLS-02, CLS-03, STU-05, AUZ-03, plus follow-ups P15-F10, P15-F11, P16-F1, P16-F16, P16-F18 and P16-F21. Sections: §10.2, §10.2.3, §10.3, §10.3.1, §10.10, §16.2 and §33.2 (foundation 6, server-side authorization).

**The working tree changed while I reviewed it.** `Timetable.php`, `ConcurrencyTest.php`, `concurrent-action.php` and the docs were modified around 22:26 (the A17-5 year-row lock in `addSlot`). I re-read `addSlot` after that change. Other files are as I read them between about 22:00 and 22:35.

**Tests: none were executed to a result.**
- I started a targeted run that included `tests/Acceptance/Prompt17`, which contains the concurrency group. That was before your instruction arrived. I then stopped only my own container (`sms20-test-app-run-62125c94b25a`).
- It may have overlapped with the other runs on the shared `_p17cc` scratch database. If those runs failed in the concurrency group around that time, re-run them.
- My command had an EXIT trap that runs `docker compose -f compose.yaml -f compose.test.yaml down`. The test stack was still up right after I stopped the run. Later, a teacher-only matrix run of mine failed because MySQL was unreachable, and the test stack was down by then. I cannot rule out that my trap brought it down, so check whether the main gate run was affected.
- Everything below comes from reading the code.

### Findings

**C17-1 (major): re-linking a staff account moves teaching scope without `class_subjects.assign` or `sponsors.assign`**
- Where: `app/Modules/Staff/Actions/StaffRecords.php:249-271` (`linkAccount`).
- What happens: `EloquentSchoolAssignments::activeFor` (`app/Modules/ClassSponsors/Scope/EloquentSchoolAssignments.php:231`) finds a user's assignments through `staff.user_id`. `linkAccount` changes `user_id` on a record that still holds open class-subject and sponsor assignments.
- Scenario: an HR Officer holds `staff.manage` but not the assignment permissions (`RoleTemplates.php` `hr_officer`). They re-link teacher A's staff record to teacher B's unlinked account. B immediately gets A's class-subject scope, sponsor scope and visibility of A's learners. The only audit entry is `staff.account_linked`; no assignment audit is written.
- This breaks §10.3.1 ("made by an authorized school administrator") and Prompt 17 §10 ("only school admins assign sponsors and teachers").
- Smaller gaps in the same method:
  - it has no `requireActive`, so a staff record of someone who left can be linked;
  - it does not clear the ScopeEvaluator memo;
  - two simultaneous links of the same account hit the `staff.user_id` unique index uncaught, which gives a 500.
- Fix:
  - refuse a link change or unlink while the record has open assignments or lessons (reuse the `recordLeaving` check at :287-292);
  - add `requireActive`;
  - catch `UniqueConstraintViolationException`;
  - call `ScopeEvaluator::forgetResolved()`.

**C17-2 (major): withdrawing a learner on the student page leaves the enrolment open**
- Where:
  - `app/Modules/Students/Actions/StudentLifecycle.php:43-85` never touches `enrollments`;
  - `Enrollments::end()` (`app/Modules/Enrollment/Actions/Enrollments.php:111-129`) does not change the student's status;
  - `StudentAuthority::restrict()` (`app/Modules/Students/Actions/StudentAuthority.php:95-102`) filters only on an open enrolment, not on student status.
- Scenarios:
  - The registrar withdraws a learner. Their teachers keep seeing the withdrawn learner's record (D17-1), and the full-class check (`openCount`, :132-135) still counts them.
  - Once re-enrolled, `enroll()` refuses at :61 ("already enrolled … use Move"). `move()` leaves the status at Re-enrolled, so the learner can only be placed by ending and then enrolling.
- Fix:
  - when `transition()` moves to a "left" status, close open enrolments in the same transaction (Withdrawn or Transferred);
  - also exclude "left" statuses in `restrict()`.

**C17-3 (major): the student page can still set "Enrolled" without a class, yet P16-F1 is marked done**
- Where: `app/Modules/Students/Models/StudentStatus.php:50` (`isManual()` includes `Enrolled`) and `app/Modules/Students/Livewire/StudentPage.php:160-172`.
- What happens: a learner gets status Enrolled with no `enrollments` row. Teachers of the class cannot see them. A later `Enrollments::enroll` skips the lifecycle write (:67), because the status is already Enrolled.
- Records that call this done:
  - `docs/decisions/2026-12-08-prompt-16-decisions.md` marks P16-F1 ✔ as "`Enrolled` per year with a class";
  - `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` lists P16-F1 under "Done in Prompt 17".
- Fix: take `Enrolled` out of the manual statuses and route it through `Enrollments::enroll`, or mark P16-F1 as partial (rule 4).

**C17-4 (major): enrolments can overlap within one year**
- Where: `Enrollments.php:61`. The duplicate check is `whereNull('effective_to')`, and `end()` (:118, via `Reason::date`) accepts any future date.
- Scenario:
  1. End an enrolment as Withdrawn effective 2027-03-31.
  2. Enrol the same learner, same year, from 2026-12-10.
  3. Both rows are active from 10 December to 31 March.
- The `one_open_enrolment_per_year` index only sees open rows, so it does not catch this. `ClassSubjects::assign` (:58) and `Sponsors::checkFree` (:170) already use the correct check.
- Fix: refuse when `effective_to IS NULL OR effective_to >= from`, and/or refuse end dates in the future.

**C17-5 (major): the authorization matrix contradicts the code for a Teacher (by code reading; not executed)**
- Where: `tests/Authorization/matrix.php` expects `school:teacher` to get 200 on `school.students.index` and 404 on `school.students.show`.
- Why that cannot happen: `MatrixRunner::signIn` creates no staff record or assignment. So `StudentAuthority::allows(VIEW)` returns false (no school-wide scope, no assignment; `StudentAuthority.php:75`).
  - On the list page, `SchoolStudentPage::authorizeComponent` → `mountAuthorizesComponent` throws `AuthorizationException`, giving 403.
  - On the detail page, `StudentPage::mount` aborts 403 at :92.
- `tests/Feature/SchoolRecords/StudentVisibilityTest.php:48` itself asserts that `allows` is false without an assignment. Either the matrix test fails, or the comment's intended behaviour ("the list may be empty") is not implemented.
- Fix: pick one behaviour consistent with D17-1 ("with no assignment, none at all"). Then set the matrix to 403 and add an assigned-teacher 200 test, or let the page open and narrow the list.

**C17-6 (minor): `enroll` checks the learner's status before taking the lock**
- Where: `Enrollments.php:51-56`. It reads `$student->status` from the unlocked model; the lock comes at :60.
- Scenario: a withdrawal commits in between. The learner is enrolled while Withdrawn, and no lifecycle row is written (:67).
- Fix: repeat the "has left" and Re-enrolled checks on `$locked`.

**C17-7 (minor): D17-3 (one primary sponsorship per teacher) is not safe under concurrency**
- Where: `Sponsors.php:175-177`. The check runs under the lock of the target section only, and no database constraint backs it.
- Scenario: two administrators make the same teacher the primary sponsor of 10A and 10B at the same moment; both succeed.
- Fix: also lock the staff row `FOR UPDATE`. Always take the staff row first, then the section, so there is no lock cycle.

**C17-8 (minor): `grant` checks the assignment before locking it and does not re-check**
- Where: `Sponsors.php:117`. The Assistant type and "not ended" are checked on the unlocked instance; the row is locked at :122 with no re-check.
- Scenario: a concurrent `end()` commits in between, and the grant is created on an ended assistant assignment.
- Fix: re-check on the locked row.

**C17-9 (minor): a closed year's history can still be changed**
- These do not check `OpenYear`:
  - `ClassSubjects::end` (:94-109);
  - `Sponsors::end` (:95-110), plus `grant`/`revoke`;
  - `Enrollments::end` (:111-129);
  - `Timetable::removeSlot`, `remove` and `moveLessons`;
  - `ClassRecords::retireLevel`.
- End dates can also fall after the year ends. This conflicts with `OpenYear`'s own rule ("A closed academic year is history", §9.11, §10.2.3).
- Fix: call `OpenYear::require` / `requireWithin` on these paths.

**C17-10 (minor): "open" and "active today" are used inconsistently**
- Where: `StudentAuthority::restrict` (:101), `Enrollments::openCount`, `Timetable::teaches`, `Workload` and `SponsoredClassWidget` use `effective_to IS NULL`. `ScopeEvaluator` uses `activeOn(today)`.
- Scenarios:
  - A move dated in the future takes the learner out of the old teacher's view and into the new teacher's view before it starts.
  - A teacher change dated tomorrow flags the old teacher's lessons and lets them be handed over today.
- Fix: use `DatedRecord::activeOn` consistently.

**C17-11 (minor): a race on `moveLessons` gives a 500 instead of a message**
- Where: `Timetable::moveLessons` runs its clash checks before the transaction. A racing insert raises `UniqueConstraintViolationException`, which `RecordsPage::attempt` (`app/Modules/Classes/Livewire/RecordsPage.php:256-289`) does not catch.
- Fix: catch it in the service and turn it into `RecordRefused`, as `place()` does.

**C17-12 (minor, test): one isolation assertion proves nothing**
- Where: `tests/Isolation/SchoolRecordsIsolationTest.php:209-210` calls `SponsorsPage` with mode `'assign'`.
- Why it is weak: valid modes are primary, assistant, change and `end:`. `'assign'` always ends in the `default` refusal, so `assertHasErrors('form')` would pass even if the lookup were not tenant-scoped.
- Fix: use `'primary'`.

**C17-13 (minor): the staff page writes a "record viewed" audit entry before authorizing**
- Where: `app/Modules/Staff/Livewire/StaffMemberPage.php:197-205`.
- What happens: Livewire runs the component's `mount` before trait mount hooks (`vendor/livewire/livewire/src/Features/SupportLifecycleHooks/SupportLifecycleHooks.php:34-35`). So the record is loaded and `staff.record_viewed` is written before `SchoolRecordsAuthority` checks the school-staff, suspension and feature conditions. Only the route's permission check runs first.
- `StudentPage::mount` (:92) handles this correctly.
- Fix: put `abort_unless($this->authorizeComponent(), 403)` first.

**C17-14 (minor): the limited learner record shows more than D17-1 lists**
- Where: `resources/views/students/show.blade.php:12-21` and `:104-106`, and `StudentPage::fillFrom`.
- What a teacher still sees: date of birth, sex, preferred name, admission date and age. D17-1 lists name, IDs, class, status and photo.
- Fix: hide these fields, or record them as [IMPL-REC] in ADR 0022 §10 and ask AfroLandTech.

**C17-15 (nit): a timetable test title claims more than it tests**
- Where: `tests/Acceptance/Prompt17/Ac3TimetableTest.php`. The test is titled "…periods belong to the open year only", but there is no closed-year assertion.

### Checked and found sound
- **Database constraints:** the generated-column unique indexes are correct (`database/migrations/tenant/2026_12_09_100001_create_school_records_tables.php:148`, :167-172, :205-208, :237-239). So are the employee-number counter (`insertOrIgnore` before the transaction, lock inside, number skipped if already used) and the new `addSlot` year-row lock. I found no lock-order cycle across section, student, enrolment and assignment locks.
- **Authorization:** every service method calls `SchoolRecordsAuthority::require` (staff account of the resolved school + permission + feature state). Components authorize on mount and on every request, and ids are looked up only in the resolved school. `ScopeEvaluator` answers only in the user's own school and is bound scoped.
- **Audit:** entries hold identifiers (employee number, Student ID, ULIDs) and field names, never personal values; staff updates record changed field names only.
- **Placeholders:** none are presented as complete. The "coming in Prompt 25" notes are for developers only. `PHASE_1_EXIT.md` is honest that the verdict and sign-off are pending, so AC4 is not met yet.
- **Earlier acceptance tests (Prompt 07 and 08):** only fixtures, the exception class (now `RecordRefused`) and audit action names changed; nothing was weakened. One test case is now set up differently: the non-teaching "clerk" assignment is written directly by `tests/Fixtures/SchoolRecords/Assignments.php:55-61`, because the service now refuses non-teachers. That is documented in the fixture and acceptable.

### Decisions needed from AfroLandTech
- C17-5: should a Teacher without any assignment get 403 or an empty list?
- C17-14: should the limited record show date of birth and sex?
- C17-3: should status "Enrolled" be set only through class enrolment?

### Files
- /home/afrolandtech/projects/sms2.0/app/Modules/Staff/Actions/StaffRecords.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Enrollment/Actions/Enrollments.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Students/Actions/StudentLifecycle.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Students/Actions/StudentAuthority.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Students/Models/StudentStatus.php
- /home/afrolandtech/projects/sms2.0/app/Modules/ClassSponsors/Actions/Sponsors.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Timetable/Actions/Timetable.php
- /home/afrolandtech/projects/sms2.0/app/Modules/Staff/Livewire/StaffMemberPage.php
- /home/afrolandtech/projects/sms2.0/tests/Authorization/matrix.php
- /home/afrolandtech/projects/sms2.0/tests/Isolation/SchoolRecordsIsolationTest.php
- /home/afrolandtech/projects/sms2.0/resources/views/students/show.blade.php
