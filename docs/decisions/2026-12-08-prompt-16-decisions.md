# Prompt 16 — decisions, implementation notes, questions and follow-ups (8 December 2026)

Written by Claude Code during Prompt 16 (central Learner Identity Service, Learner and Student IDs, students, guardians, school form fields, lifecycle, admissions foundation). The implementation recommendations are in ADR 0021. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session

Asked in the Claude Code session on 9 December 2026, after the reviews; the AfroLandTech user running the session chose the recommended option for each.

| ID | Question | Answer | What it means |
|---|---|---|---|
| D16-1 | Q-150: when does a typed identifier (Learner ID, previous Student ID, external identifier) count as a match, and may the school name be shown? | **(a) Only when the entered date of birth or family name also agrees** (recommended) | The rule built after security review S16-1 is the product rule, no longer an interim one. An identifier alone reveals no learner; uncorroborated identifiers are audited and raise a security alert past a configurable threshold |
| D16-2 | Q-151: which school roles see student records and guardian contacts before class assignments exist? | **(a) Only staff with school-wide scope; a Teacher sees none until Prompt 17** (recommended) | School-wide viewing needs `students.view` and one of `academic.school_wide_scope`, `students.register`, `students.edit` or `admissions.manage`. Prompt 17 lets teachers see their assigned students (P16-F21); what teachers see of guardian contacts is decided there |

Every other question has a safe default recorded as an open question (below) and in ADR 0021.

## Implementation notes (recorded during the work; details in ADR 0021)

| ID | Note |
|---|---|
| N16-1 | Feature catalog VERSION 7: `students`, `guardians`, `admissions` and `platform.learner_identity` move to `pilot` (D9-1: the prompt that builds a module releases it to pilot). Prompt 08 AC1's list of released modules is updated accordingly |
| N16-2 | **Found by the concurrency test: a deadlock in the central reservation.** The first version locked the not-yet-existing registration row (`FOR UPDATE` on a missing row takes a gap lock), then the network counter; parallel registrations deadlocked on the insert into that gap (75 of 100 processes in one run). The match request row is now locked first and the registration read without a lock; the step is retried up to three times on a deadlock. The network counter row is created by the central migration, and the Student ID sequence row of a new admission year is created before the school transaction opens (`StudentIdGenerator::prepare`). After the fix the test passed three runs in a row (ADR 0021 §3, §4, §7) |
| N16-3 | **Found by the same test: a blind spot in the child-process harness.** Laravel's console handler renders an uncaught exception but the process still exited with status 0, so the parent read the error text as an ID. The Prompt 16 child now catches every error and exits 1, and the parent checks the exact output format. The Prompt 10 harness compares exact codes, so it cannot be fooled the same way |
| N16-4 | The test stack's MySQL allows 400 connections (`compose.test.yaml`): 100 registration processes each hold a central and a school connection. Test stack only; this is not a production capacity figure (P16-F10) |
| N16-5 | The Student ID width is changed on **Student form fields → Student ID numbers** by a holder of `config.manage` (`StudentIdSettings::widen`: 4–6, grow-only, audited, serialised). The registration refusal points there |
| N16-6 | Masked candidates show the **first and family initials** only (not the middle initial), the birth year and the most recent school's name (§10.2.2 C "initials, birth year, previous school name") |
| N16-7 | `Registration::check()` reports the core-field and school-field errors together, so the registrar sees every problem at once (§30.3) |
| N16-8 | Name keys drop apostrophes before splitting a name ("O'Neal" = "ONeal"), so such spellings can still be shown as possible matches |
| N16-9 | §10.2.3 lists "Applicant" as a lifecycle status. It is the admissions `applicants` record (received → under review → offered → accepted / rejected), not a student status: a student record exists only from registration |
| N16-10 | **Previous-school documents are not built.** §10.2.2 F and task 5 list "documents" with a previous-school reference. Uploading PDFs about minors before malware scanning exists (§10.11.12, Prompts 31/40) would open an unscanned upload path, so Prompt 16 stores the reference with notes only (P16-F4). This part of task 5 is **partial** |
| N16-11 | The permission matrix runner gives `{student}` and `{applicant}` well-formed ids that match no record, so permitted roles get 404 and the others 302/403 |
| N16-12 | The interim notifier logs record ids only (`LogIdentityReviewNotifier`); the Notification Engine replaces it in Prompt 18 (P16-F2) |
| N16-13 | **Review fixes (8 December 2026; `docs/evidence/PROMPT_16/REVIEW_RESOLUTION.md`).** Identity changes are decided and executed in one central transaction, expire and can be withdrawn (C16-1, C16-2, S16-2); a retried reservation must carry the same details (F16-2, S16-5); the central registration follows the school record through one idempotent `reconcile()` with a queued retry (C16-4, C16-9); relink jobs read the current owner from the registry (C16-8, S16-7); one student per application (C16-5); the student page sets only manual statuses (C16-6); Students and Admissions read years and levels through the AcademicCalendar API only (F16-1) |
| N16-14 | **Restrictions built on the safe side after the reviews:** an identifier alone reveals no learner (Q-150); a holder of `students.view` alone (Teacher) sees no student records until class assignments exist (Q-151). Both were recorded first as implementation recommendations and then confirmed by AfroLandTech on 9 December 2026 (D16-1, D16-2) |
| N16-15 | A school's change to a learner's legal name, date of birth or sex files a correction request for AfroLandTech automatically (F16-10); the central registry still changes only through the two-person correction |
| N16-16 | The Student ID width being full is the one school-side refusal that can still spend a Learner ID (the number stays with a pending registration, never reissued, D-08). It is not pre-checked because the Prompt 16 AC1 acceptance test uses exactly this failure to prove "never reused"; changing that test needs an AfroLandTech decision. A warning before the width is full is P16-F12 |

## Open questions raised

Q-148 (which way the Admissions ↔ Website dependency goes; consequence added: Admissions cannot be activated before Prompt 33 under the default), Q-149 (matching guardian phones across schools), Q-150 (when an identifier counts as a match; answered, D16-1), Q-151 (who sees student records and guardian contacts before class assignments; answered, D16-2), Q-152 (the YEAR in a Learner ID), Q-153 (unknown date of birth), Q-154 (central identity data when a learner leaves or a school is deleted). See `docs/decisions/open-questions.md`.

## Follow-ups

| ID | Follow-up | Owner prompt |
|---|---|---|
| P16-F1 | Link students to classes and enrolments (`Enrolled` per year with a class) | 17 ✔ |
| P16-F2 | Replace `LogIdentityReviewNotifier` with the Notification Engine (possible duplicates and school requests to Learner Identity Reviewers) | 18 |
| P16-F3 | The offer letter as a document type (today a note on the application) | 27 |
| P16-F4 | Attach documents to previous-school references, after malware scanning of uploads exists | 27 / 28 (after 31/40) |
| P16-F5 | Transfers: use `StudentLifecycle` for Transferred Out/In and the transfer reference as a verification method end to end | 28 |
| P16-F6 | Guardian portal access from `guardians` / `student_guardians` | 29 |
| P16-F7 | Offline registration: queue the details offline, issue both IDs on synchronization only (§14.4.2) | 30 |
| P16-F8 | The website's online admission form, and Q-148 | 33 |
| P16-F9 | The §13 manual check: a registrar registers a learner who exists at another demo school (presenting the Learner ID) and a new learner with a similar name (`docs/evidence/PROMPT_16/MANUAL_CHECK.md`) | 16 (a person) |
| P16-F10 | Production database connection sizing for parallel registration, measured on the KVM 4 (no figure is assumed here) | 43 |
| P16-F11 | A reviewer list (or scheduled alert) of `pending` registrations older than a day, left when a registrar abandons a failed registration; and stop offering abandoned pending identities as match candidates (C16-14) | 18 |
| P16-F12 | Warn the school before the Student ID width is full for a year (from 90 % of the numbers), so no Learner ID is spent on that refusal (F16-5, N16-16) | 41 (moved from 17 by D17-4) |
| P16-F13 | Confirmed reuse by transfer reference or document: a sampled or low-priority review item and a per-school reuse count for monitoring (S16-3, first part) | 18 |
| P16-F14 | Purge consumed and expired `identity_match_requests`; classify the central identity tables for retention with EV-01 (C16-12, S16-10, N16-R5, Q-154) | 41 |
| P16-F15 | A plain message instead of a server error when two saves race on the unique keys of external identifiers and name variations (C16-11) | 41 (moved from 17 by D17-4) |
| P16-F16 | Atomic check-and-hit for the identity-check rate limit (C16-13; the refusal audit now has its actor) | 17 ✔ |
| P16-F17 | Smaller points from C16-14: order unmerge events by id as well as time; show "existing guardian linked" (or fill empty fields) when a guardian is reused; create the settings row before `widen()` locks it; gate applicant form fields on the Admissions feature | 41 (moved from 17 by D17-4) |
| P16-F18 | A test that student photos lose their EXIF/XMP metadata end to end (S16-6; the `PhotoSanitizer` itself is tested in Prompt 14) | 17 ✔ |
| P16-F19 | Screen copy asking registrars not to type document numbers or guardian details into free-text notes unless needed (N16-R6) | 41 (moved from 17 by D17-4) |
| P16-F20 | Loosen the direct dependencies between the Students, Admissions and Learner Identity modules (N16-R4) | 41 (moved from 17 by D17-4) |
| P16-F21 | Teachers see their assigned students once class assignments exist (D16-2); decide then what teachers see of guardian contacts | 17 ✔ |