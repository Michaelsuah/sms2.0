# Learner identity, students, guardians and admissions (Prompt 16)

Modules `app/Modules/LearnerIdentity` (central), `app/Modules/Students`, `app/Modules/Guardians` and `app/Modules/Admissions` (school database). Design and reasons: ADR 0021. Requirements LID-01 to LID-04 and STU-01 to STU-04. Sections §9.2.1, §10.2–§10.2.3, §29.A.3, D-08, D-52, D-60 row 3. Session decisions and notes: `docs/decisions/2026-12-08-prompt-16-decisions.md`. Privacy: `docs/privacy/learner-identity.md`.

## Two IDs

| ID | Format | Issued by | Rule |
|---|---|---|---|
| Learner ID | `ALT-YYYY-NNNNNNNN` | the central Learner Identity Service | One network-wide sequence (`code_counters` `learner_network`/`network`, `FOR UPDATE`). YYYY is the year of the admission date entered at the learner's first registration in the network (as built; Q-152) and is informative only. Never reused, including after a merge (D-08) |
| Student ID | `CC-DD-SSSS-YY-NNNN` | the school, at registration | `CC-DD-SSSS` from the school code **at issue time** (`StudentIdPrefix`); `YY` the admission year; `NNNN` from `student_id_sequences` per (prefix, admission year) under a row lock, in the same transaction that saves the student. Width 4–6 for new IDs only, grow-only (D-52) |

A learner keeps one Learner ID for life. Each school they attend gives them its own Student ID. Re-entry at the same school keeps the original Student ID; a different school issues a new one (§10.2.3).

## For other modules

- **Who is this student?** Use the school's `App\Modules\Students\Models\Student` (school database). `students.learner_id` is a read-only reference; never write it. It changes only through the relink job after an approved merge or unmerge.
- **Status changes** (class placement in Prompt 17, promotion in Prompt 22, transfers in Prompt 28) go through `StudentLifecycle::transition()` or, inside your own school transaction, `StudentLifecycle::record()`. The one transition table is `StudentStatus::next()`. A learner who has left (`hasLeft()`) is read-only until re-enrolled: call `StudentLifecycle::requireWritable($student)` before changing anything about them.
- **The central service** is `LearnerIdentityService` (`match`, `reserve`, `activate`, `depart`, `returned`, `recordExternalId`, `current`, `registeredHere`). It reads the central registry and the CALLING school only. The `learner_identity` cross-tenant path (TEN-11) is empty and fail-closed. Never add a read of another school's database here.
- **Follow a merged ID:** `LearnerIdentityService::current($learnerId)` returns the surviving Learner ID (or the same one).
- **School form fields:** `CustomFields::validate($scope, $input)` then `save()` inside your transaction; `valuesOf()` to read. Scopes `student` and `applicant`.

## Registration (three steps across two databases)

1. **Check:** `Registration::check()` validates the core and school-defined fields together, calls `match()` (rate-limited, audited) and adds the school's own similar students and applications. The result is "no likely match" or masked candidates with opaque references valid 30 minutes for this school only.
2. **Register:** the registrar confirms "new learner" or chooses a candidate with a verification method (`learner_id_presented`, `transfer_reference`, `verifiable_document`) and a note. `reserve()` creates or reuses the learner in the central database with a `pending` registration; the school transaction issues the Student ID and saves the student, identifiers, history, guardians, custom values and previous school; `CentralRegistrationSync` then calls `reconcile()`, which marks the registration active (a failure queues `SyncCentralRegistration`). Departure and return use the same idempotent sync.
3. **Retry:** the match request id is the registration key in both databases, so a retry returns the same student and learner, spends no number and completes a pending central registration. A retry must carry the same details as the check.

Lock order in the central step: the match request row, then an unlocked read of the registration, then the network counter (ADR 0021 §7). The Student ID sequence row is created before the school transaction opens. Both rules came from the 100-process concurrency test.

An identifier alone (a typed Learner ID, previous Student ID or external identifier) is a candidate only when the entered date of birth or family name agrees (interim, Q-150).

A "new learner" with possible matches is flagged in `identity_review_queue` and the reviewers are notified (log-only notifier until Prompt 18). **Nothing is ever merged automatically.**

## Corrections, merges and unmerges (D-60 row 3)

| Step | Who | Service |
|---|---|---|
| A school asks for a correction or a duplicate review, with a reason and evidence | school `students.edit` | `Students::requestIdentityChange()` |
| A reviewer dismisses a review item or request ("different learners") | platform `learner_identity.review` | `IdentityChanges::dismissReview()` / `dismissRequest()` |
| A reviewer proposes a merge, correction or unmerge | platform `learner_identity.manage` (maker) | `proposeMerge()` / `proposeCorrection()` / `proposeUnmerge()` |
| A **different** reviewer approves (password re-asked if old) or rejects | platform `learner_identity.manage` (checker) | `approve()` / `reject()` |

An approved merge moves the merged identity's registrations, external ids and name variations to the survivor, marks the merged learner `merged` with `merged_into`, writes an append-only `identity_merge_events` row with exactly what moved, and dispatches a tenant-aware `RelinkLearnerReference` job to each affected school. An unmerge reverses exactly what the event recorded. School academic records never move between databases.

## Lifecycle (§10.2.3)

Registered → Enrolled (needs an academic year) → Promoted / Repeating / Vacation School → Graduated → Alumni; Transferred Out, Withdrawn (reason ≥ 5 characters) → Re-enrolled (reason, `students.register`). Every change is a row in the append-only `student_status_history`. Leaving closes the central registration (`departed`); re-enrolment reopens it. Over-age learners are never blocked; age is a reporting attribute only.

## Screens

| Path | Who | What |
|---|---|---|
| `/school/students` | `students.view` + school-wide scope (`academic.school_wide_scope`, `students.register`, `students.edit` or `admissions.manage`; a Teacher sees nothing until Prompt 17, Q-151) | Search by name, Student ID or Learner ID; filter by status |
| `/school/students/register` | `students.register` | Details → identity check → confirm → both IDs |
| `/school/students/register/applicant/{id}` | `students.register` + `admissions.manage` | The same, filled from an accepted application |
| `/school/students/{id}` | `students.view` (changes: `students.edit`) | Details, school fields, guardians, previous schools, history, identity, photo, status, "Ask AfroLandTech" |
| `/school/students/form-fields` | `config.manage` | School-defined fields for learners and applicants; Student ID number length |
| `/school/admissions` | `admissions.manage` | Applications: received → under review → offered → accepted / rejected |
| `/platform/learner-identity` | platform `learner_identity.review` / `.manage` | Review queue, school requests, proposals, approvals, merge history |

Every route is in `tests/Authorization/matrix.php`; every action is checked again in its service (role + permission + feature state + school).

## Features

`students`, `guardians` (school-activated), `admissions` (centrally activated; depends on Website, Q-148) and `platform.learner_identity` (platform). All four are `pilot` in feature catalog VERSION 7. Registration also needs `platform.learner_identity` released.

## Tests

- Acceptance: `tests/Acceptance/Prompt16/` (AC1–AC5), including `Ac2ConcurrencyTest.php` (group `concurrency`): 100 processes across 3 schools; evidence in `docs/evidence/latest/prompt16/concurrency-registrations.txt`.
- Isolation: `tests/Isolation/StudentsIsolationTest.php`.
- Screens: `tests/Feature/Students/StudentPagesTest.php`; browser: `tests/e2e/registration.spec.ts`.
- Rules: `tests/Unit/Students/StudentRulesTest.php`.
- Fixtures: `tests/Fixtures/Students/Learners.php` and the child process `tests/Fixtures/Students/register-learner.php`.

## Not in this prompt

Class and enrolment links (Prompt 17), notifications (Prompt 18), offer letter documents (Prompt 27), previous-school document attachments (Prompt 27/28, after malware scanning), transfers (Prompt 28), guardian portal access (Prompt 29), offline registration (Prompt 30), the website admission form (Prompt 33).
