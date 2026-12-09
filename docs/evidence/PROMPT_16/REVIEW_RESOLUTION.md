# Prompt 16 — independent reviews and their resolution

Prompt 16 touches several critical areas (governance rule 9):
- tenancy, through a cross-tenant read path (`learner_identity`);
- authorization, through D-60 row 3 maker-checker;
- documents and uploads, through student photos;
- privacy of minors' identity data.

Three independent reviews ran on 8 December 2026 against the uncommitted working tree on 83b6f67. They were static reviews: no reviewer ran tests on the shared stack.

| Review | File | Verdict |
|---|---|---|
| Code reviewer | `docs/reviews/prompt-16-code-review.md` | **Request changes**: 3 blocking, 7 should-fix, 4 nits |
| Security engineer | `docs/reviews/prompt-16-security-review.md` | **No critical or high**: 2 medium, 7 low, 2 info |
| Chief architect | `docs/reviews/prompt-16-architecture-review.md` | **Approve with conditions** C16-1 to C16-5: 2 blocking, 10 should-fix, 8 notes |

Several findings are the same defect seen by more than one reviewer, so they are resolved together:
- C16-1, C16-2 and S16-2;
- F16-2 and S16-5;
- C16-3, F16-7 and S16-8;
- C16-4, C16-9 and F16-3;
- C16-8 and S16-7;
- S16-1 and F16-6;
- C16-7 and F16-4.

Unless another test is named, each regression test is in `tests/Feature/Students/ReviewFindingsTest.php`.

## Code reviewer

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| C16-1 | Blocking | The approval was committed in its own transaction and the change applied in another. If applying failed, the change stayed Proposed with an unused Approved approval. | **Fixed.** `IdentityChanges::approve` and `reject` follow the Prompt 15 C15-1 pattern. The D-60 decision, `consume`, the merge, unmerge or correction, and the audit records are **one** central transaction. The proposer is refused by the framework before the transaction opens, so the refusal audit and alert are kept. Two proposals for the same identities are serialised: `propose()` locks the learner rows in id order and re-checks under the lock. Tests: "C16-1 / S16-2: when executing fails after the approval step …" and "C16-1: the proposer is still refused …" |
| C16-2 | Blocking | An expired approval left the change Proposed for ever and blocked both identities. | **Fixed.** `IdentityChanges::sync()` marks it `expired` and reopens the review item. `noOpenChange` and the review page call it first. The proposer can **withdraw** a change (`withdrawn`; a Withdraw button on the review page). Tests: "C16-2: an expired change is closed …" and "C16-2: the proposer can withdraw …" |
| C16-3 | Blocking | Every Teacher saw every student, guardian phone and photo. | **Fixed on the safe side; confirmed by AfroLandTech (D16-2, Q-151).** School-wide viewing needs `students.view` **and** one of `academic.school_wide_scope`, `students.register`, `students.edit` or `admissions.manage`. A Teacher sees no student records until class assignments exist (P16-F21, Prompt 17). The student page now refuses before it looks the learner up. The permission matrix teacher cells are 403. Tests: `StudentPagesTest` "C16-3 (interim, Q-151) …"; the list test now uses a Principal; `PermissionMatrixTest` |
| C16-4 | Should-fix | A retry after the central "activate" step failed never activated the registration. | **Fixed.** `LearnerIdentityService::reconcile()` and `CentralRegistrationSync` replace activate/depart/returned. A retry of the registration calls it, and a failure queues `SyncCentralRegistration`. Test: "C16-4: a retry completes …" |
| C16-5 | Should-fix | One accepted application could be registered twice. | **Fixed.** The application row is locked and re-checked inside the school transaction, and `students.applicant_id` is unique. Test: "C16-5: one accepted application gives one student …" |
| C16-6 | Should-fix | The student page offered Promoted, Repeating, Graduated and Transferred Out. | **Fixed.** `StudentLifecycle::manual()` and `StudentStatus::isManual()` allow only Enrolled, Withdrawn, Re-enrolled and Alumni. The page lists only those. Workflows (Prompts 22, 28) call `transition()`. Test: "C16-6 …" |
| C16-7 | Should-fix | The Learner ID YEAR: the code, the test and the ADR disagreed. | **Documented as built, decision asked (Q-152).** The year is the admission year entered at first registration. ADR 0021 §3 and the module doc now say so. The AC1 test already asserts this. |
| C16-8 | Should-fix | School Learner ID references could go stale after a merge or unmerge. | **Fixed.** `RelinkLearnerReference` reads the registration's current owner from the registry when it runs. If a merge happened while the registration was pending, the sync after the school commit queues a relink. Tests: `StudentsIsolationTest` relink test (rewritten so its B assertion can fail); "C16-8 / S16-7 …" |
| C16-9 | Should-fix | Central departure and return had no retry. The methods carried no authorization. | **Fixed.** The same state-based `reconcile()` is used, with a queued retry (10 tries). It is internal: no route or Livewire action reaches it, and it touches only the resolved school's registration row, found by the school's own registration key. Test: "C16-9: … a central failure queues a retry that converges" |
| C16-10 | Should-fix | Tests were missing for expiry, failure after approval, retry after a failed activate, double registration of an application and out-of-order relinks. The teacher test passed for the wrong reason. | **Fixed.** Those tests are above. The teacher test now asserts the refusal. |
| C16-11 | Nit | Check-then-insert on unique keys gives a server error. | Follow-up **P16-F15** (17) |
| C16-12 | Nit | Match-request hashes are pseudonymised personal data with no retention. | **Partly fixed.** The hash is now an HMAC keyed with the application key (`MatchFields::hash`). The purge and the retention classification are follow-up **P16-F14** (41, EV-01, Q-154). |
| C16-13 | Nit | The rate-limit check and hit are not atomic; the refusal audit had no actor. | **Partly fixed.** The refusal audit now records the actor. The atomic check is follow-up **P16-F16** (17). |
| C16-14 | Nit | Smaller points. | Follow-up **P16-F17** (17), plus P16-F11 for abandoned pending candidates. |

## Security engineer

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| S16-1 | Medium | Any learner in the network could be probed by identifier. | **Fixed on the safe side; confirmed by AfroLandTech (D16-1, Q-150).** A candidate found only by a Learner ID, previous Student ID or external identifier is kept only when the entered date of birth or family name agrees. Each dropped identifier is counted in the check's audit record. Past 10 per user per day (config, IMPL-REC), `security.learner_identity_probe` is raised. Tests: "S16-1 / F16-6 …"; `StudentsIsolationTest` "B cannot probe A's learner …" (all three identifier kinds) |
| S16-2 | Medium | An expired or failed change stayed Proposed for ever. | **Fixed** with C16-1 and C16-2. |
| S16-3 | Low | Reuse rests on the registrar's word, and a pending registration gave the school standing. | **Partly fixed.** A `pending` registration no longer allows correction or duplicate requests or external identifiers (test "S16-3 …"). The review item or sampling for confirmed reuse, and the per-school reuse count, are follow-up **P16-F13** (18). |
| S16-4 | Low | School requests and external identifiers were not rate-limited, and one refusal was not audited. | **Fixed.** `SchoolRequestLimit` applies 30 per user per hour (config, IMPL-REC). The "owned by another learner" refusal is audited. Test: "S16-4 …" |
| S16-5 | Low | A retry of `reserve()` skipped the fields binding. | **Fixed** with F16-2. |
| S16-6 | Low | Photo upload: decompression bomb, and an uncaught refusal. | **Fixed.** Pixel dimensions are checked before decoding (at most 4,000 × 4,000, IMPL-REC). A cleaner failure becomes a plain field error. Test: "S16-6 …". The end-to-end metadata test is follow-up **P16-F18**. |
| S16-7 | Low | Relink jobs out of order, and pending registrations at merge time. | **Fixed** with C16-8. |
| S16-8 | Low | `students.view` is school-wide. | **Fixed on the safe side** with C16-3 (D16-2). |
| S16-9 | Low | Reviewers' reads of minors' identities were not audited. | **Fixed.** Each render of the review page writes a sensitive-read `learner_identity.review_viewed` record with identity ids only. Test: "S16-9 …" |
| S16-10 | Info | Personal data in central audit records; retention undefined. | Noted. Follow-up **P16-F14** with EV-01 and Q-154. |
| S16-11 | Info | Isolation tests proved less than they said. | **Fixed.** The request-id refusal asserts its "not found" message. The relink test's B assertion can now fail. Probe tests were added. The application row lock is C16-5. |

## Chief architect

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| F16-1 | Blocking | Students and Admissions read AcademicCalendar models directly, breaking the Prompt 15 AC4 acceptance test. | **Fixed.** New `AcademicCalendar` API methods `level()`, `levels()` and `yearOptions()` with `LevelRef`. The four files use the API only. The Prompt 15 AC4 test passes unchanged. |
| F16-2 | Blocking | A retried registration skipped the field check. | **Fixed.** On the retry path, `reserve()` checks the match request's fields hash, and the reuse choice, before returning the existing reservation. Test: "F16-2 / S16-5 …" |
| F16-3 | Should-fix | Step-3 and departure failures were never repaired. | **Fixed** with C16-4 and C16-9. ADR 0021 §7 is rewritten to match. |
| F16-4 | Should-fix | The Learner ID YEAR was described three ways. | **Aligned** in ADR 0021 §3 and the module doc. Decision asked (Q-152). |
| F16-5 | Should-fix | Learner IDs are spent on predictable refusals. | **Partly fixed.** A wrong year, no school code or an issuance hold is refused before anything is reserved (`StudentIdGenerator::assertCanIssue`; test "F16-5 …"). A full Student ID width can still spend a number, which stays pending and is never reissued (D-08). The Prompt 16 AC1 acceptance test uses exactly this failure, so pre-checking it would need an AfroLandTech decision to change that test. A warning before the width is full is **P16-F12** (17). See N16-16. |
| F16-6 | Should-fix | An identifier alone worked as a lookup. | **Fixed** with S16-1. |
| F16-7 | Should-fix | Teachers saw every student. | **Fixed** with C16-3. |
| F16-8 | Should-fix | STU-02 was reported Done. | **Corrected.** STU-02 is now Partial in the traceability matrix: Transferred In/Out have no caller until Prompt 28, and Promoted, Repeating, Vacation School and Graduated none until Prompt 22. The LID-02 row says reviewer notices are logged only until Prompt 18. |
| F16-9 | Should-fix | Under the Q-148 default, Admissions cannot be activated before Prompt 33; there was no feature-state test. | **Fixed.** The Q-148 row states the consequence. Tests: "F16-9: Admissions follows its feature state …" (Read-only reads but refuses writes; Inactive refuses both) and "F16-9 / Q-148: … cannot be activated before Website through the real activation service" ("Activate these first"). |
| F16-10 | Should-fix | School edits to the legal name or date of birth drifted from the registry. | **Fixed.** `Students::updateDetails` files a correction request for AfroLandTech when the legal name, date of birth or sex changes. If filing fails, the page says so. Test: "F16-10 …" |
| F16-11 | Should-fix | Central identity retention had no open question. | **Raised as Q-154** (interim: nothing central is deleted). |
| F16-12 | Should-fix (documentation) | IMPL-REC labels were missing in ADR 0021. | **Fixed:** at most five candidates, the older ID survives by default, photo limits, the required date of birth (Q-153), the applicant interpretation (N16-9), and the new limits are labelled. |
| N16-R1 | Note | "Applicant" in ADR 0021 §9. | ADR 0021 §11 states that Applicant is the admissions record (IMPL-REC). |
| N16-R2, N16-R3, N16-R7, N16-R8 | Notes | Previous-school documents, transfers and pending registrations, unmerge of variations, test connection count. | Accepted as written; tracked in P16-F4, P16-F5, P16-F11 and P16-F10. |
| N16-R4 | Note | Coupling between modules. | Follow-up **P16-F20** (17). |
| N16-R5 | Note | The match hash was an unsalted SHA-256. | **Fixed** (HMAC, with C16-12). The purge is P16-F14. |
| N16-R6 | Note | Free text stored centrally. | Follow-up **P16-F19** (17). |

## Conditions of the architecture review

| Condition | Status |
|---|---|
| C16-1 | F16-1 and F16-2 fixed with tests: **met** |
| C16-2 | F16-3 to F16-12 fixed or recorded as owned follow-ups: **met** (above) |
| C16-3 | `docs/evidence/PROMPT_16/` exists with the acceptance checklist before any traceability row is Done: **met** (`ACCEPTANCE_CHECKLIST.md`) |
| C16-4 | The §13 manual check stays recorded as open unless a person has done it: **met** (`MANUAL_CHECK.md`, open, P16-F9) |
| C16-5 | The security-engineer and code-reviewer reviews are recorded: **met** (this file) |

## Questions for AfroLandTech

Answered on 9 December 2026: Q-150 (S16-1) → D16-1; Q-151 (C16-3, S16-8) → D16-2.

Still open, each with a safe interim default, as built:
- Q-148: consequence added.
- Q-152 (C16-7, F16-4).
- Q-153 (D16-Q3).
- Q-154 (F16-11).
