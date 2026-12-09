# Prompt 16 — Independent code review (code-reviewer)

- **Scope:** the uncommitted Prompt 16 working tree on `prompt/16-learner-identity-students`, on top of 83b6f67. Reviewed: `app/Modules/LearnerIdentity/**`, `app/Modules/Students/**`, `app/Modules/Guardians/**`, `app/Modules/Admissions/**`, the central migration `2026_12_08_000001_create_learner_identity_tables.php`, the tenant migration `2026_12_08_100002_create_student_tables.php`, `routes/students.php`, `routes/learner-identity.php`, `resources/views/students/**`, `resources/views/learner-identity/**`, and the changes to `config/alt.php`, `config/data_classification.php`, `FeatureCatalog.php`, `CodeLimits.php`, `StudentIdSequence.php`, `SchoolSettings.php`, `E2eIdentitySeeder.php`, `compose.test.yaml`, `tests/Authorization/**`, `tests/Arch/CentralTableAllowListTest.php` and `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php`. Tests reviewed: `tests/Acceptance/Prompt16/**`, `tests/Isolation/StudentsIsolationTest.php`, `tests/Feature/Students/**`, `tests/Unit/Students/**`.
- **Requirements:** LID-01, LID-02, LID-03, LID-04, STU-01, STU-02, STU-03, STU-04.
- **Architecture:** §9.2.1, §10.2, §10.2.1, §10.2.2 A–G, §10.2.3, §16.1.1, §18.5, §29.A.3, §33.2. Decisions D-08, D-52, D-60 (row 3). ADR 0021. Prompt 16 decisions N16-1 to N16-12, Q-148, Q-149.
- **Reviewer:** code-reviewer agent. Read-only; no source file was changed.
- **Tests:** none run by the reviewer (shared stack in use). This is a static review of the code and the tests.

## Verdict: REQUEST CHANGES

There are 3 blocking findings:

- **C16-1:** `IdentityChanges::approve()` repeats the Prompt 15 C15-1 defect. The D-60 decision commits in one transaction and the merge, unmerge or correction is applied in a second one.
- **C16-2:** a proposed identity change whose approval expires after 72 hours can never be approved, rejected or withdrawn. While it waits, it blocks every further change to both identities.
- **C16-3:** every holder of `students.view`, including every Teacher, sees every student of the school, with guardian phones and photos. STU-01 says "teachers view assigned students" and "guardian contact data restricted".

The rest is careful work:

- One network counter row is created by the migration and locked by `CodeAllocator`. The lock order in `reserve()` is documented and was proven by a 100-process test whose harness cannot mistake an error for an ID (N16-3).
- The Student ID sequence is locked inside the same school transaction that inserts the student. `prepare()` avoids the gap-lock deadlock.
- Learner ID, Student ID, sequence and identifier history are guarded against change and deletion in the models. `identity_merge_events`, `student_status_history` and `applicant_reviews` are append-only in the database, enforced by triggers.
- The central registry holds no guardian, contact, photo, grade or finance data (Q-149 keeps guardian matching in the school).
- Candidates are masked and behind opaque one-time references bound to the match request, the school and a hash of the fields.
- Every service re-checks staff-of-resolved-school + permission + feature state. Every Livewire component re-authorizes on hydrate.

## §33.2 foundation check

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational data in the central DB | PASS. The eight central tables are identity-registry tables (§9.2.1) and on the allow-list. Student, guardian, form-field and admissions tables are tenant only, and the isolation test asserts it. |
| Learner IDs generated only centrally | PASS. `LearnerIdAllocator` is only called from `LearnerIdentityService::reserve()`, and schools store a read-only reference. See C16-7 on the YEAR part. |
| Codes/IDs permanent strings | PASS. `CHAR(17)` Learner ID and string Student ID. Updates of `learner_id`, `sequence`, `join_year`, `student_id`, `admission_year` and `registration_key` are refused, and the sequence never moves backwards. |
| Issued documents immutable; append-only histories | PASS. The three history tables have model guards and DB triggers, and identifier history can only be closed. |
| Authorization server-side (role + permission + scope + feature) | **FAIL** (C16-3: no assignment scope for teachers). Role, permission, tenant and feature are checked everywhere else. |
| Four domains | PASS. Seven routes are in `tests/Authorization/matrix.php`, the review page is platform-only, and governance/school accounts are refused in `IdentityAuthority`. |
| Maker-checker (D-60 row 3) | **FAIL** (C16-1, C16-2). Self-approval is correctly refused, but the approval lifecycle is not consistent with the change it guards. |
| No binaries in MySQL | PASS. Photos go through FileStore with metadata removed, and short-lived links are used. |
| Deactivation never deletes | PASS. Students, learners and sequences cannot be deleted, form fields are retired, and withdrawal makes the record read-only. |
| No invented values / EV gates | PASS. Rate limits and phone rules are labelled IMPL-REC, no national ID system is assumed (EV-07), and Q-148/Q-149 are raised. |

## Findings

### C16-1 — BLOCKING — An identity merge/correction is approved in one transaction and applied in another (C15-1 again)

- **Where:** `app/Modules/LearnerIdentity/Changes/IdentityChanges.php:196-236`. `$this->approvals->approve(...)` at :201 commits the approval in its own transaction (`ApprovalService::decide`, `transaction()` at `ApprovalService.php:280`). The apply transaction runs afterwards, at :206-224. `reject()` at :238-250 has the same split.
- **Scenario:**
  1. Two reviewers propose changes touching the same learner at the same moment. `noOpenChange()` at :382-390 is a plain read, not locked, so both proposals are created `PROPOSED`.
  2. A checker approves the first one, a merge. The learner becomes `merged`.
  3. A checker approves the second one. `ApprovalService::approve` commits `Approved`. Then `merge()`/`correct()` throws "must still be active" (:258-260 or :321-323), and the apply transaction rolls back.
  4. The correction stays `PROPOSED` with an `Approved`, unconsumed approval. Approving again throws `LogicException('This request is no longer pending')`, and so does `reject()`.
  5. `noOpenChange()` now refuses every future proposal on both identities, so the registry cannot be corrected without editing the database.
  6. A deadlock or lock-wait timeout in `lockPair()` or in the `lockForUpdate()` on registrations at :262/:300, which can race live registrations, has the same effect.
- **Fix:** use the pattern adopted in `StructureCorrections::approve()` for C15-1:
  - Keep the self-approval refusal before the transaction.
  - Run `approvals->approve()`, `consume()`, the change and the status update in ONE central transaction, after locking the correction and the learners and re-checking their state.
  - Do the same for `reject()`.
  - Lock the involved learner rows (in id order) inside `propose()` before the `noOpenChange()` check, so two proposals cannot coexist.
  - Add tests: an apply failure leaves the change approvable/rejectable, and concurrent proposals are refused.
- **Note:** the register entry ("executes in the same central transaction as `consume`") is true for `consume` but not for the decision. Correct it with the fix.

### C16-2 — BLOCKING — An expired approval leaves the change stuck forever and locks both identities

- **Where:** `IdentityChanges.php:431-438` (`approvalOf`), :196-201 and :238-241. There is no expiry handling anywhere in `app/Modules/LearnerIdentity`. The approval TTL is `alt.authorization.approval_ttl_hours = 72` (`config/alt.php:298`).
- **Scenario:**
  1. A merge is proposed on Friday and nobody approves it within 72 h.
  2. On Monday, `approve()` reaches `ApprovalService::decide`. That marks the request `Expired` (`ApprovalService.php:206-211`) and then throws `LogicException('This request is no longer pending.')`. `reject()` does the same.
  3. `IdentityCorrection.status` stays `PROPOSED`. There is no withdraw or sync, and the page keeps listing it under "waiting for approval".
  4. `noOpenChange()` refuses every new merge, unmerge or correction for both learners, permanently.
  5. A review item set to `merge_proposed` (:158) never returns to `open`.
- **Fix:** add a `sync()` like `StructureCorrections::sync`. When the approval is `Expired` (or `Rejected`/`Cancelled`), move the correction to a terminal status (e.g. `expired`), reopen the review item, and put a school request back to `requested`. Call it from `approvalOf()`/`approve()`/`reject()`/`noOpenChange()` and from the page. Optionally add a proposer withdraw action (`ApprovalService::cancel`). Add a test with `travel(73)->hours()`.

### C16-3 — BLOCKING — Teachers see every student, guardian phone and photo of the school (no assignment scope)

- **Where:**
  - `app/Modules/Students/Livewire/StudentsPage.php:48` (unscoped `Student::query()`).
  - `StudentPage.php:90/196` (any student id).
  - `resources/views/students/show.blade.php:39-41` (guardian names and phones).
  - `Students::photoUrl()`, `app/Modules/Students/Actions/Students.php` (`requireView` only).
  - `StudentAuthority::allows()`: permission + feature + tenant, no scope.
  - The Teacher template holds `students.view` (`RoleTemplates.php:128`).
  - Codified by `tests/Acceptance/Prompt16/Ac4StudentsLifecycleTest.php:65` ("a teacher can view") and the matrix row `school:teacher => 200` for `school.students.index`/`show`.
- **Scenario:** any teacher opens `/school/students` and can page through every learner of the school, including minors' photos (signed link) and every guardian's phone number. STU-01 (§10.2, §29.A.3) gives teachers "view assigned students" with "guardian contact data restricted". `.claude/rules/20-authorization.md` requires assignment scope in every check. Enrolment into classes (Prompt 17) does not exist yet, so no teacher has an assigned student today. The correct interim reach is therefore "none", not "all".
- **Fix (smallest compliant one):** grant the school-wide list, record page, guardian contacts and photo only to holders of `students.view` who also hold `academic.school_wide_scope` (or `students.edit`/`students.register`). Teachers get none until Prompt 17 adds assignment-scoped access through enrolment.
  - Update the matrix row and the Ac4 test to assert the refusal.
  - Alternatively, if AfroLandTech wants teachers to see all students in the interim, record that as an open question/decision and cite it. It cannot be left implicit.

### C16-4 — SHOULD-FIX — A retry after the central "activate" step fails never activates the registration

- **Where:** `app/Modules/Students/Actions/Registration.php:78-81` (early `return $existing`) and :138 (`activate()` after the school commit). ADR 0021 §7 (line 82) says "trying again completes it".
- **Scenario:**
  1. The school transaction commits the student with Student ID 06-01-0001-26-0042.
  2. `activate()` then fails (central DB restart, lock wait timeout).
  3. The registrar retries with the same check. `register()` finds the student by `registration_key` and returns it at :80 without calling `activate()`.
  4. The central registration stays `pending` with `student_id = null`:
     - `depart()`/`returned()` (keyed on `student_id`) silently do nothing.
     - The learner is never shown as "registered here".
     - `match()` never shows this school as the recent school.
     - The matcher's previous-Student-ID reference (`RegistryMatcher.php:48`, `status != pending`) can never find it.
     - Nothing reports it; P16-F11 lists only abandoned pending rows.
- **Fix:** on the `$existing` path, call `reserve()` (idempotent; it returns the same registration id) and `activate()` (no-op unless pending) before returning. Add a test that makes `activate` fail once and then retries.

### C16-5 — SHOULD-FIX — One accepted application can be registered twice

- **Where:** `Registration.php:83-90` reads the applicant without a lock, outside the school transaction. :130 sets `registered_student_id` inside it, with no re-check. `students.applicant_id` and `applicants.registered_student_id` are not unique (tenant migration :45, :170).
- **Scenario:** two registrars (or a double submit after "check" was run twice, giving two match requests) register the same accepted applicant. Both pass the `registered_student_id === null` check, both reserve, and two students, two Student IDs and possibly two new Learner IDs are created from one application. The second write overwrites the link to the first student.
- **Fix:** inside the school transaction, `lockForUpdate()` the applicant and re-check `Accepted` and `registered_student_id IS NULL`. Add a unique index on `students.applicant_id` (nullable). The central reservation already made is left `pending`, which is the documented P16-F11 behaviour.

### C16-6 — SHOULD-FIX — The student page lets any `students.edit` holder set Promoted, Repeating, Graduated and Transferred Out

- **Where:**
  - `StudentPage.php:185` offers all of `StudentStatus::next()`.
  - `StudentLifecycle::transition()` at `StudentLifecycle.php:38` accepts any allowed transition with `students.edit`.
  - The class docblock at :24 says "Prompt 16 screens use Enrolled, Withdrawn, Re-enrolled and Alumni".
- **Scenario:**
  - A registrar marks an Enrolled learner `Graduated` or `Promoted` with no approved promotion outcome (PRO-04, §10.4.8: outcomes drive graduation and next-year enrolment only after class-list approval, Prompt 22).
  - A registrar marks a learner `Transferred out` with no transfer record, consent or packet (§10.9.5, Prompt 28).
  - `Graduated`/`TransferredOut` also close the central registration (`DEPARTING`, :30, :76). The registry then reports a departure that the governing workflow never approved.
- **Fix:** let the UI path (a `transitionByStaff()` or an allow-list argument) accept only `Enrolled`, `Withdrawn`, `ReEnrolled` and `Alumni` until Prompts 22 and 28 call `transition()` from their own approved workflows. Assert this in Ac4.

### C16-7 — SHOULD-FIX — The Learner ID YEAR is the school admission year, not the year the identity was created (code, test and ADR disagree)

- **Where:**
  - `Registration.php:93` passes `$admitted->year` as `$joinYear`.
  - `RegistrationInput::validated()` allows admission dates from 2000 to one year ahead.
  - ADR 0021 §3 (line 42) says "the UTC year at creation".
  - `Ac1LearnerIdTest.php:34-39` asserts `ALT-2027-00000003` for a learner created in 2026.
- **Scenario:** back-registering an existing learner admitted in 2009 creates `ALT-2009-000004xx` today. Registering for next year's intake in December creates `ALT-2027-…` in 2026. These are permanent IDs (D-08), so the YEAR part becomes misleading forever, and different schools will apply different conventions.
- **Fix:** follow the ADR (`CarbonImmutable::now('UTC')->year`) and change the test, or, if the admission-year meaning is intended, change ADR §3 and raise an open question on D-08/D-52 "join year". The product meaning is AfroLandTech's to confirm, not the code's to choose.

### C16-8 — SHOULD-FIX — School Learner ID references can go stale after a merge or unmerge

- **Where:**
  - `app/Modules/LearnerIdentity/Jobs/RelinkLearnerReference.php:43-62`, which uses the target `toLearnerId` fixed at dispatch.
  - `IdentityChanges.php:226-233` (dispatch after commit, no outbox) and :342-350 (`relinks()` drops registrations with a null `student_id`).
  - `Registration.php:93-138`.
- **Scenarios:**
  - **(a) Jobs out of order.** Merge A→B dispatches J1 to school T. T's database is unavailable and J1 waits for a retry. Meanwhile the unmerge is approved and J2 (→A) succeeds. J1 then retries and sets the students to B. The school now holds B while the central registry says A, and nothing corrects it.
  - **(b) Lost job.** After 5 failed tries, or if `dispatch` itself fails after the central commit, the reference stays stale with no reconciliation.
  - **(c) Merge during a registration.** `reserve()` gives learner A (pending). A merge moves the pending registration to B, and `relinks()` skips it because `student_id` is null. The school transaction then stores A.
  - **(d) Stale reference used for new data.** `Students::addExternalId` → `recordExternalId($student->learner_id)` then attaches identifiers to the merged identity (`LearnerIdentityService.php:248` does not resolve `current()`).
- **Fix:**
  - The job reads the CURRENT learner of each moved registration from the central registry when it runs (the registration ids are in the merge event) instead of trusting a payload value. That makes it order-independent and idempotent.
  - `activate()` returns the current Learner ID, and `Registration` stores that.
  - `recordExternalId` resolves `current()`.
  - Consider a periodic reconciliation of `students.learner_id` against `learner_registrations`.

### C16-9 — SHOULD-FIX — The central departure/return has no retry or reconciliation, and its methods carry no authorization

- **Where:** `StudentLifecycle.php:73-79` calls `depart()`/`returned()` after the school commit. `LearnerIdentityService.php:217-246` (`activate`, `depart`, `returned`) are public, take no actor and check only the tenant context.
- **Scenario:** a withdrawal commits in the school, then `depart()` fails. The exception reaches the user after the change was saved. The central registration stays `active` with no departure date (§10.2.2 A history wrong), and nothing retries it. The methods are safe today only because every caller authorizes first.
- **Fix:**
  - Run the central follow-up as a tenant-aware queued job (retryable) or record an outbox row in the school transaction.
  - Give `activate`/`depart`/`returned` an `Identity $actor` and the `StudentAuthority` check, like `recordExternalId`, so a future caller cannot skip it.

### C16-10 — SHOULD-FIX — Missing tests for the failure paths above; one test codifies the scope gap

- Add tests for:
  - an approval that expires (C16-2);
  - an apply failure after approval (C16-1);
  - two concurrent proposals on one learner (C16-1);
  - a retry after `activate()` fails (C16-4);
  - one applicant registered twice (C16-5);
  - an out-of-order relink (C16-8).
- `Ac4StudentsLifecycleTest.php:65` and the `school:teacher => 200` matrix rows assert the behaviour C16-3 says is wrong. They pass for the wrong reason and must change with the fix.

### C16-11 — NIT — Check-then-insert on unique keys gives a server error instead of a message

`LearnerIdentityService::addExternalIds()` (:344), `storeVariation()` (:333) and `recordExternalId()` (:248) read and then insert into `learner_external_ids (authority_key, number_key)` and `learner_name_variations (learner_id, name_key)` without a lock. Two schools recording the same external number at the same moment hit a unique violation. The transaction rolls back, so the data stays safe, but `reserve()` retries only on deadlocks, so the registrar sees a 500. Catch `UniqueConstraintViolationException` and re-read, or use `insertOrIgnore`.

### C16-12 — NIT — Match-request hashes are pseudonymised personal data with no retention

`identity_match_requests.fields_hash` is SHA-256 of names + date of birth + guardian phone. That input space is small enough to confirm a guess, so it is pseudonymised, not anonymous (the migration comment says "the fields themselves are not kept"). The rows and their candidate learner ids are never purged. Purge consumed or expired requests after a short period (IMPL-REC), and describe the hash accurately in `docs/privacy/`.

### C16-13 — NIT — Rate-limit check and hit are not atomic; the refusal audit has no actor

`LearnerIdentityService::throttle()` (:362) calls `tooManyAttempts` and then `hit`, so parallel requests can exceed the limit slightly. The `match_rate_limited` audit record passes no `actor`/`tenant`. Use `RateLimiter::attempt()` (or `hit` and compare), and pass the actor and tenant key.

### C16-14 — NIT — Smaller points

- `IdentityChanges::unmergeable()` (:375) compares `occurred_at` with `>`. Two events in the same second are not ordered, so compare by id (ULID) as well.
- `Guardians::attach()` (:71) reuses an existing guardian by phone + names and silently drops the newly entered alternative phone, email and address. Show "existing guardian linked" or merge the empty fields.
- `StudentIdSettings::widen()` (:42) locks a settings row that may not exist yet, which takes a gap lock. Two first-time widens can deadlock. Create the row before the transaction (as `prepare()` does).
- Form fields of the `applicant` scope can be defined with only `config.manage` + School Configuration, even where Admissions is not activated. This is harmless, but gating on the `admissions` feature would match §29.A.3.
- Abandoned `pending` identities are still offered as match candidates (documented as P16-F11). Make sure the reviewer list from P16-F11 is tracked to Prompt 18.

## Placeholder / completion check

- No TODO, FIXME, `dd()`/`dump()` or skipped tests in the delivered paths. The concurrency test runs in the normal Pest run (group `concurrency`, not excluded).
- Partial items are declared as partial: previous-school documents (N16-10, P16-F4), the notifier (N16-12, P16-F2), the offer letter as a note (P16-F3) and the manual check (P16-F9).
- The register correctly shows Prompt 16 as "In progress". The D-60 wiring row's claim needs correcting with C16-1.
