# Prompt 17 — security review

Reviewer: security-engineer (independent agent), 9 December 2026, against the uncommitted branch `prompt/17-classes-timetable-staff`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_17/REVIEW_RESOLUTION.md`.

---

## Security and privacy review of Prompt 17 (branch prompt/17-classes-timetable-staff, uncommitted changes on top of ee731c3)

There are no critical or high findings. There are 2 medium and 7 low findings. I confirmed each one by reading the code. Requirement IDs covered: HR-01, CLS-01, CLS-02, CLS-03, STU-05, STU-01 (D17-1), AUZ-03, TEN-03, and the follow-ups P15-F9, P15-F10, P15-F11, P16-F16 and P16-F18.

**Incident caused by me, which the coordinator needs to act on:** before your message arrived I started a targeted test run that included `tests/Acceptance/Prompt17`. I stopped it as soon as I read your message. My command was wrapped in the same `trap '... compose.test.yaml down' EXIT` that the Makefile uses. After I killed it, `docker ps -a` showed no `sms20-test` mysql or redis containers. Only two app containers were left: the main gate run `sms20-test-app-run-79a0f49f6ccf` and a matrix run `a12a8a5587df`. I could not prove those containers were running before, but it is likely that my cleanup trap brought down the shared test stack. Please check the gate and matrix runs; they may need to be re-run. I did not restart anything. I have no test results of my own. I did not review the new A17-5 `Timetable::addSlot` lock.

### Findings

**S17-1 — Medium — `app/Modules/Staff/Actions/StaffRecords.php:121-143` (`linkAccount`)**
- **Problem:** the assignment scope is tied to the staff record, and the record is mapped to a sign-in account through `staff.user_id` (`EloquentSchoolAssignments.php:517`). `linkAccount` needs only `staff.manage`. The HR Officer template has `staff.manage` but neither `class_subjects.assign` nor `sponsors.assign` (`RoleTemplates.php`, the hr_officer line).
- **Exploit:** an HR Officer opens teacher T1's staff record, which holds Class Sponsor and class-subject assignments, and relinks it to another staff account T2. T2 immediately inherits:
  - visibility of every learner in those classes (`StudentAuthority::restrict`);
  - grade-entry scope for those subjects (`ScopeEvaluator` class_subject);
  - Class Sponsor grade-sheet scope.
- **Why it matters:** this sidesteps §10.3.1 ("made by an authorized school administrator") and the separation of duties in §16.2. T2 is not checked with `TeachingStaff::isTeaching`. Unlinking a record that still has open assignments also silently drops scope (`recordLeaving` refuses in that case, line 159, but `linkAccount` does not). `linkAccount` also skips `requireActive`.
- **Fix:** refuse to link or unlink while the record has open class-subject or sponsor assignments or timetable entries (reuse the line 159-161 check). Alternatively, require `sponsors.assign` and `class_subjects.assign` in addition to `staff.manage`. Also require `isTeaching` for the new account when assignments exist, and `requireActive`. Add a negative test: an HR Officer cannot move a sponsor's scope to another account.

**S17-2 — Medium — `app/Modules/ClassSponsors/Scope/EloquentSchoolAssignments.php:523-527`, `app/Support/Database/Concerns/DatedRecord.php:67-72`, `app/Modules/AcademicCalendar/Actions/AcademicYears.php:110-126`**
- **Problem:** `activeOn()` checks only `effective_from` and `effective_to`. It never compares against the academic year's `ends_on` or status. Closing a year does not end its class-subject or sponsor assignments, and the year's enrolments stay open until promotion (P17-F2, Prompt 22).
- **Failure:** in year 2, a teacher keeps an open-ended year-1 assignment. They still see every year-1 learner through `StudentAuthority::restrict`/`canSee`, because restrict ignores the year and uses only open enrolments. They also keep Class Sponsor scope over year-1 grade sheets with no time limit. This contradicts §10.3.1 ("access always follows the active assignment") and D17-1.
- **Fix:** bound `activeFor` to assignments whose academic year is not Closed and whose `ends_on >= $on`. Alternatively, have `AcademicYears::close` end open assignments in the same transaction. If post-close compiling needs scope, record that as an explicit decision. Add a test: after a year closes, the teacher no longer sees that year's learners.

**S17-3 — Low — `ClassSubjects.php:331` (`end`), `Sponsors.php:95` (`end`), `Sponsors.php:112/137` (`grant`/`revoke`), `Enrollments.php:111` (`end`), `Timetable.php:97/173/182` (`removeSlot`/`remove`/`moveLessons`)**
- **Problem:** none of these call `OpenYear::require`.
- **Failure:** a holder of the permission can rewrite closed-year history (assignment end dates, enrolment status, assistant grants, lessons), against §9.11 and §10.2.3. Every change is audited, which reduces the impact.
- **Fix:** add `OpenYear::require($assignment->section->academicYear)` (or the equivalent) to these paths. If S17-2 is fixed by ending assignments when a year closes, do that inside `close()` before the status flip.

**S17-4 — Low — `app/Modules/Staff/Livewire/StaffMemberPage.php:69-77` (and every RecordsPage `mount`)**
- **Problem:** Livewire 4.4.10 runs the component's `mount()` before the trait hooks (`SupportLifecycleHooks` lines 34-35: `callHook('mount')` and then `callTraitHook('mount')`). So `findOrFail` and `recordRead('staff.record_viewed')` run before `AuthorizesComponent` and `FeatureGatedComponent`, which are where `isSchoolStaff` and the feature checks happen.
- **Mitigation:** the route middleware `authz.permission` already checks the permission and feature, so the gap is defence-in-depth only. A refused request can still leave a sensitive-read audit row.
- **Fix:** start each `mount` with `abort_unless($this->authorizeComponent(), 403)`, as `StudentPage::mount` already does.

**S17-5 — Low — `app/Modules/Identity/Admin/IdentityAdministration.php:76-95` and `app/Modules/Identity/Activation/AccountActivations.php:74`**
- **Problem:** `resetSecondFactor` sets `activation_required = true` outside the `AdministrationContinuity::guarded()` lock. `holders()` counts only accounts with `activation_required = false`.
- **Race:** admin B removes admin A's `roles.manage` role while A resets B's MFA. B's removal passes, because B still counts as activated. Afterwards no activated holder remains. If B has no deliverable channel, `issue()` returns false and the school is locked out permanently.
- **Fix:** run the reset inside `guarded()` with `requireAfterSuspension($target)` semantics. Alternatively, refuse an MFA reset of the last activated holder when no channel can be delivered to.

**S17-6 — Low — `app/Modules/Enrollment/Livewire/EnrollmentPage.php:295-303`**
- **Problem:** a custom school role with `enrollment.manage` but no school-wide student scope can list every student's name and Student ID (candidate search plus the enrolled list), bypassing the D17-1 restriction. The built-in Registrar is already school-wide, so templates are not affected.
- **Fix:** either require `StudentAuthority::seesAll` (or `students.view` with school-wide scope) for the page, or document `enrollment.manage` as school-wide scope in the PermissionCatalog description.

**S17-7 — Low — `tests/Isolation/SchoolRecordsIsolationTest.php:105-135` (coverage gaps, TEN-03 and the rule 10-tenancy)**
The following actions or variants have no test that passes school A ids while signed in to school B:
- `StaffMemberPage`: `linkAccount` with A's user id, plus `save`, `changePosition`, `savePhoto` and `recordLeaving` (covered only indirectly by the mount 404);
- `StaffPage::create` with A's `department_id`, and `savePattern`;
- `ClassesPage`: `addLevel` (A's academic level), `addSection` (A's year or level), `editLevel`/`updateLevel`, `updateSection`;
- `SubjectsPage`: `add`/`update` with A's level ids;
- `ClassSubjectsPage` in the change and end modes;
- `SponsorsPage` in the change and `end:<A id>` modes, and `toggleMultiple`;
- `EnrollmentPage::submit` in `move:<A id>` / `end:<A id>`;
- `TimetablePage`: `addSlot`/`copyMonday` with A's year, `place` with A's slot or room, `addRoom`;
- the widgets `SponsoredClassWidget`, `UnsponsoredClassesWidget` and `MyLessonsTodayWidget`.

The last test (lines 137-143) reuses user A's object in B. It does not exercise the N17-5 memo scenario of one evaluator resolving A and then B (that is covered elsewhere, in `Prompt17FollowUpsTest` per N17-5). Fix: add these A-vs-B cases.

**S17-8 — Low (privacy, needs an AfroLandTech confirmation) — `resources/views/students/show.blade.php:12-21, 102-107` and `StudentPage.php:46, 76, 221-226`**
- **Problem:** D17-1 lists the limited record as "name, IDs, class, status, photo". The limited view also shows date of birth, sex, preferred name, admission date and age. It sends `details` and `id_after` (DOB and sex) as public Livewire properties.
- **Not leaking (verified):** guardians, previous schools, custom fields (emptied in `fillFrom`), status history and external ids.
- **Fix:** confirm with AfroLandTech. If DOB and sex are not part of the limited record, blank them for `! seesAll` in `fillFrom` and the view.

**S17-9 — Low — `app/Modules/ClassSponsors/Actions/Sponsors.php:117-129`**
- **Problem:** `grant()` checks `effective_to` and the type on the caller's unlocked model, then locks the row (line 122) without checking again. The duplicate check has no unique index backing it.
- **Race:** a grant can land on an assistant assignment that was ended at the same moment, and duplicate active grant rows are possible. Impact is minimal, because the scope requires an active assignment and revoke updates every row.
- **Fix:** check the type and `effective_to` again on the locked row, and add a generated-column unique index for (assignment, report_type, action, open).

### Checked and found sound
- **Routes** (`routes/school-records.php`): full chain of domain, auth, tenant, session, device and MFA, plus `authz.permission` with the feature state on every route. ULID constraints are in place, and all 8 routes have rows in `tests/Authorization/matrix.php`.
- **Page authorization:** the RecordsPage base re-authorizes permission, staff type, tenant binding, not-suspended and feature state on every hydrate. Every service action calls `SchoolRecordsAuthority::require` with Write. `toggleMultiple` and `savePattern` check again. Ids are always looked up through tenant models, so another school's id is not found.
- **Class Sponsor model:** exactly one open primary per class is enforced by the database (`one_open_primary_sponsor_per_class` generated column) plus a section-row lock, and the overlap check covers dated ends. An assistant starts with no grants. Grants are validated per report type × action (`ReportType::permission`). Sponsorship never covers class_subject: `covers()` matches only the ClassSubject type. The Master-sheet subject teacher cannot compile.
- **ScopeEvaluator:** bound scoped, so it is flushed per request and per job. The memo key is tenant|user|date. It fails closed when the tenant id is null or a different school's, and for suspended or non-staff accounts. The fail-closed `NoSchoolAssignments` default is used. The memo is invalidated on assignment or grant saves and on revoke.
- **D17-1:** `restrict()` uses a single whereExists on open enrolments in the user's assigned sections, with a sentinel when the user has none. `StudentPage` checks `canSee` on mount and on every action and render, and returns 404 otherwise. `photoUrl` refuses non-visible learners. Custom fields are never hydrated for limited viewers. Edit actions need `students.edit`, which is school-wide.
- **Staff privacy:** `staff.view` and `staff.manage` are under `hr.staff_records`, flagged MFA ('M'), and held only by administrator, Principal (view only) and HR Officer. The update audit records field names only. The record view is audited as a sensitive read. Photo upload checks extension and finfo MIME match, a 2 MB limit, and a 4000 px limit read before decoding, then the GD re-encode strips EXIF and XMP. The callers of the shared `PhotoSanitizer` (mapping, logo, students, staff) all map `UnreadablePhoto` or `Throwable` to a plain refusal. Signed photo links last 300 s and are bound to the user and tenant; downloads are audited.
- **AdministrationContinuity:** `removeRole`, `revokePermission` and `suspend` run under a FOR UPDATE lock on the two permission rows. The holder query matches `Permissions::keysOf` semantics (active, activated, non-retired keys). Self-suspension is already blocked by `mayAdminister`. There is no role-delete or user-delete path in the school domain.
- **AtomicLimit:** `RateLimiter::hit` uses an atomic cache increment and compares the post-increment count. The invitation limit (20/h, keyed by tenant and actor) applies after validation. The learner-identity throttles were converted correctly, and the school counter short-circuits so it is not touched when the user's own limit refuses.
- **Tenant migration:** no binary columns, no floats, codes are strings, and every assignment table has real foreign keys.

Files referenced: `/home/afrolandtech/projects/sms2.0/app/Modules/Staff/Actions/StaffRecords.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/ClassSponsors/Scope/EloquentSchoolAssignments.php`, `/home/afrolandtech/projects/sms2.0/app/Support/Database/Concerns/DatedRecord.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/AcademicCalendar/Actions/AcademicYears.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Classes/Actions/ClassSubjects.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/ClassSponsors/Actions/Sponsors.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Enrollment/Actions/Enrollments.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Enrollment/Livewire/EnrollmentPage.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Staff/Livewire/StaffMemberPage.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Identity/Admin/IdentityAdministration.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Identity/Activation/AccountActivations.php`, `/home/afrolandtech/projects/sms2.0/tests/Isolation/SchoolRecordsIsolationTest.php`, `/home/afrolandtech/projects/sms2.0/resources/views/students/show.blade.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Students/Livewire/StudentPage.php`.

Needs an AfroLandTech decision:
1. **S17-2:** should a closed year's assignments keep grade-sheet scope after the close?
2. **S17-8:** may the limited record show DOB and sex?
3. **S17-1:** which permission should govern re-pointing assignment scope when a staff record's account link changes?
