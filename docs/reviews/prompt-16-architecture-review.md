# Prompt 16 — architecture review (Learner Identity Service, Learner and Student IDs, students, guardians, lifecycle, admissions foundation)

- Reviewer: chief-architect agent (independent of the implementing agent).
- Date: 8 December 2026.
- Scope:
  - all Prompt 16 work, **uncommitted** in the working tree of `prompt/16-learner-identity-students` on top of 83b6f67 (`git diff HEAD` and the untracked files)
  - the files reviewed in detail:
    - `app/Modules/LearnerIdentity/**`, especially `Service/LearnerIdentityService.php`, `Matching/RegistryMatcher.php`, `Ids/LearnerIdAllocator.php`, `Changes/IdentityChanges.php`, `Jobs/RelinkLearnerReference.php` and `Service/IdentityAuthority.php`
    - `app/Modules/Students/**`, especially `Actions/Registration.php`, `Ids/StudentIdGenerator.php`, `Actions/StudentLifecycle.php`, `Models/StudentStatus.php`, `Models/Student.php`, `Actions/Students.php` and `Actions/StudentAuthority.php`
    - `app/Modules/Guardians/**` and `app/Modules/Admissions/**`
    - the central migration `2026_12_08_000001_create_learner_identity_tables.php` and the tenant migration `2026_12_08_100002_create_student_tables.php`
    - the diffs to `FeatureCatalog` (VERSION 7), `CodeLimits`, `StudentIdSequence`, `SchoolSettings`, `config/alt.php`, `config/data_classification.php`, `CentralTableAllowListTest`, the Prompt 08 AC1 test, the register and the traceability matrix
    - ADR 0021, `docs/decisions/2026-12-08-prompt-16-decisions.md`, Q-148 and Q-149, `docs/modules/learner-identity.md`, `docs/privacy/learner-identity.md`
    - `tests/Acceptance/Prompt16/*`, `tests/Isolation/StudentsIsolationTest.php`, `tests/Unit/Students/StudentRulesTest.php`, `tests/Fixtures/Students/Learners.php`
- Method: static review only. No Docker, `make`, `artisan` or test run (a full run was in progress on the shared stack). § wording was taken from the digest `planning/architecture-review/ARCHITECTURE_REFERENCE.md` (§3, §4) and the requirements catalogue. The .docx was not opened or modified.
- Requirements: LID-01, LID-02, LID-03, LID-04, STU-01, STU-02, STU-03, STU-04 (Prompt 16 part).

## Verdict

| Item | Verdict |
|---|---|
| Prompt 16 architecture compliance (foundations, data placement, D-08, D-52, D-60 row 3, D-49, §10.2.2 A–G, §10.2.3) | **Approve with conditions.** The design is compliant. Two **Blocking** findings (F16-1, F16-2) must be fixed, and the Should-fix items F16-3 to F16-11 must be fixed or explicitly deferred with an owner prompt, before Prompt 16 is marked Passed |
| ADR 0021 | **Accept as an implementation recommendation** once F16-4 (Learner ID year) and F16-12 (unlabelled IMPL-REC items) are corrected. It changes no confirmed decision D-01…D-71 |
| Prompt 16 completion | **Not yet.** `docs/evidence/PROMPT_16/` does not exist, but every traceability row already cites `docs/evidence/PROMPT_16/ACCEPTANCE_CHECKLIST.md` (condition C16-3). The register status "In progress" is correct |

## 1. Foundations (§33.2) and confirmed decisions

| Check | Result |
|---|---|
| Database-per-school; no school-operational table in the central DB (§9.2.1) | **PASS.** Eight central tables, all identity-only and on the central allow-list. The eleven school tables (+ the existing `student_id_sequences`) are created only by the tenant migration and classified in `config/data_classification.php`. `StudentsIsolationTest` checks placement in both directions |
| Registry minimal (§9.2.1 "matching fields only", §10.2.2 A) | **PASS.** `learners` holds name parts, derived name/phonetic keys, DOB, optional sex and status. No guardian, contact, address, photo, grade, attendance, finance, health, welfare or discipline column. `Ac5PrivacySecurityTest` fails the build on a forbidden column name. `identity_match_requests` keeps a hash of the fields, not the fields (but see N16-R5) |
| Cross-tenant path #2 (§9.2.1) | **PASS.** `LearnerIdentityService` and `RegistryMatcher` read the central registry plus the resolved school only. The `learner_identity` entry of `CrossTenantService` stays empty and fail-closed. Guardian name/phone are matched only within the calling school (Q-149, conservative default) |
| Learner IDs generated only centrally (D-08, D-52) | **PASS.** One `code_counters` row (`learner_network`/`network`) created by the migration and locked `FOR UPDATE` through `CodeAllocator`. Never derived from a count. `reserve()` requires a consumed match request, so an ID is always issued after duplicate detection. Rows are never deleted and the ID columns are guarded. A merged ID is never reissued, because the counter only moves forward. **But see F16-4 and F16-5** |
| Student ID (D-52, §8.5, §10.2.2 B) | **PASS.** The prefix is taken from the school code at issue time through the Prompt 10 `StudentIdPrefix`. YY is from the admission year, and the full year is stored. The sequence is per (prefix, admission year), locked in the same school transaction that inserts the student, so a failure rolls back both. Issued only on the server (`LogicException` outside a transaction). The width is per school, for new IDs only. CC, DD and SSSS are never widened. A full width is refused, never truncated. The sequence model refuses going backwards and deletion |
| Codes and IDs are permanent strings | **PASS.** `CHAR(17)` / `VARCHAR(24)` with unique keys. `Student` guards `student_id`, `admission_year` and `registration_key` on update. Leading zeros are kept (`06-01-0001-26-0001` test) |
| Append-only history | **PASS.** `identity_merge_events` has DB triggers that refuse UPDATE and DELETE. `student_status_history` and `applicant_reviews` are append-only, and `student_identifiers` is valid_from/valid_to history. A student is never deleted |
| Server-side authorization, four domains (§8.7.3, §16) | **PASS** for the domains: `StudentAuthority` (school guard, staff, same tenant, permission, feature state) and `IdentityAuthority` (platform `CentralUser`, permission, `platform.learner_identity` released). Governance is refused. **Scope gap: F16-7** |
| D-60 row 3 maker-checker | **PASS.** Propose → `ApprovalService::open` bound to the exact payload. A different `learner_identity.manage` holder approves, and self-approval is refused by the framework. Execution runs in the approver's transaction through `consume()` with the same payload. Unmerge is also two-person. A school can only *request* (`requested` status). Covered by the `Ac3MatchingMergeTest` maker-checker and round-trip tests. The register's D-60 row 3 update is accurate |
| No binary files in MySQL | **PASS.** The photo goes through FileStore after `PhotoSanitizer`. Previous-school documents are not built (N16-10, see §3) |
| Deactivation never deletes data | **PASS.** Withdrawn, transferred-out and graduated records are read-only (`requireWritable`) and never deleted. Retiring a form field keeps its values |
| No invented prices, legal answers, national identifiers or numbering plans | **PASS.** External identifiers are optional with a free-text authority (EV-07). The Liberian phone check validates only the country code and length, with no operator prefix (IMPL-REC). Rate limits and TTL are labelled IMPL-REC in `config/alt.php` |
| D-49 (Admissions centrally activated) | **PASS** on classification: `admissions` stays `central`. `students` and `guardians` stay `base`. Moving the four entries to `pilot` follows D9-1, and the Prompt 08 AC1 list only grows. **The Q-148 consequence is not stated: F16-9** |

## 2. Answers to the specific questions

1. **Data placement.** Compliant (see §1). The extra central tables `identity_match_requests`, `identity_review_queue`, `identity_corrections` and `identity_merge_events` are operational records of the Learner Identity Service itself (§10.2.2 C, G), not school data. Acceptable as IMPL-REC. They are listed on the allow-list with § citations.
2. **D-08 / D-52.** The formats, the locking, the "never reused" rule and the width rule are compliant. Two defects: the YEAR part is derived inconsistently with the ADR (F16-4), and Learner IDs are spent on predictable school-side refusals (F16-5).
3. **D-60 row 3.** Compliant. Dismissing a review item ("not the same learner") is single-person with a reason. That is acceptable, because a dismissal changes no identity and D-60 row 3 covers merges and corrections. A platform `manage` holder may propose a merge with no school request or review item. §10.2.2 G's "on request from a school" is the normal path. A platform-initiated proposal still needs a second approver, so it is accepted as IMPL-REC; note it in ADR 0021 §8.
4. **D-49 and Q-148.** Raising Q-148 instead of changing the catalog is correct (governance rule 1). Two things are missing: the practical consequence of the safe default, and a test of the real activation path (F16-9).
5. **Lifecycle and N16-9 "Applicant".** The interpretation is faithful to Figure 7 and STU-02 ("Applicant → Registered (only when offer accepted)"): an applicant is an admissions record, and a student record exists from Registered. It must be labelled **IMPL-REC** in ADR 0021 §9, whose status list still names "Applicant" as if it were a student status (N16-R1). Over-age never blocks. Withdrawal is read-only with a reason and a date. Re-entry at the same school keeps the Student ID. At another school the Learner ID is kept and a new Student ID is issued. All of these are tested. **Transferred In is unreachable** (F16-8).
6. **Traceability honesty.** LID-01, LID-03 "Done", and STU-01, STU-03, STU-04, LID-04 "Partial", are honest **once the evidence exists** (C16-3). LID-02 "Done" is acceptable, but the row must say the §12.6 reviewer notice is log-only until Prompt 18 (P16-F2). **STU-02 "Done" is not honest** against its own acceptance text "All transitions implemented" (F16-8).
7. **IMPL-REC vs confirmed decisions.** No confirmed decision is changed. Several choices are IMPL-REC but not labelled (F16-12). Requiring a date of birth for every registration is a product-level rule that v1.4 does not fix (D16-Q3 below).
8. **Deferrals.**
   - Previous-school documents (N16-10, P16-F4): **acceptable.** Opening an unscanned upload path for minors' documents before malware scanning (§10.11.12) would be worse. It is honestly reported as Partial in STU-01 and LID-04.
   - Teachers seeing every student until Prompt 17: **not acceptable as an implicit deferral** (F16-7).
9. **Cross-database registration.** The order (central reserve → school transaction → central activate) and the lock order are sound. The deadlock fixes came from a real 100-process test, which is good engineering. But the retry path has two defects: one is Blocking (F16-2) and one is Should-fix (F16-3). The failure modes are under-documented (F16-3, F16-5).
10. **Module boundaries.** One Blocking violation of the Prompt 15 contract (F16-1). Coupling between the central and school modules is noted in N16-R4.
11. **Missing items.**
    - §9 database list: complete. All 7 central and 11 tenant tables exist, plus `identity_match_requests` (IMPL-REC).
    - §12 tests: present. Missing: a feature-state test for Admissions (F16-9), a retry-with-changed-details test (F16-2), and a step-3 recovery test (F16-3).
    - §13 manual check: open as P16-F9. It must not be reported as done.
    - Evidence: missing (C16-3).

## 3. Findings

### F16-1 — Blocking — Students and Admissions read AcademicCalendar models directly (§9.11.6; breaks Prompt 15 AC4)

- Evidence:
  - `app/Modules/Students/Actions/StudentLifecycle.php:7` (`use App\Modules\AcademicCalendar\Models\AcademicYear`, used for the Enrolled year check)
  - `app/Modules/Students/Livewire/StudentPage.php:7,186`
  - `app/Modules/Admissions/Actions/Admissions.php:7-8,55-58`
  - `app/Modules/Admissions/Livewire/AdmissionsPage.php:7-8,84-85`
  - `tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php` scans `app/` for `App\Modules\AcademicCalendar\` outside `Api\` and exempts none of these files. **The Prompt 15 acceptance test will fail.**
- Why: §9.11.6 (the cross-module contract) and ACS-06. Other modules reach academic structure only through `Api\AcademicCalendar`. Governance rule 6: an acceptance test may not be weakened to pass.
- Fix:
  - Use `Api\AcademicCalendar::year()` / `years()`, which already exist.
  - For levels, add a read-only `levels()` method (returning a `LevelRef`) to the AcademicCalendar `Api`, in that module.
  - Do not add these files to the AC4 exemption list.

### F16-2 — Blocking — a retried registration skips the field check, so one learner's ID can be bound to a different person (§10.2.2 C positive verification, LID-02)

- Evidence:
  - `LearnerIdentityService::reserve()` lines 128-134 return the existing registration for `(tenant, requestId)` **before** the checks of `fields_hash` (line 142) and of the reuse decision (line 146).
  - `Registration::register()` (lines 72-138) then builds the school student from the *current* input with `$reservation->learnerId`.
  - `RegisterPage::$requestId` is a public Livewire property, so the server cannot rely on the UI resetting it.
- Scenario: the check and reservation are made for learner X. The school step fails (for example, the width is full, or the issuance hold is on). The registrar then edits the name and date of birth and submits again with the same request id. The new student record gets X's Learner ID with no verification and no review item.
- Fix: in the "existing" branch, also require `hash_equals($request->fields_hash, $fields->hash())`. If the hash differs, refuse with "The details changed after the identity check. Check the learner again." Add an acceptance test for this.

### F16-3 — Should-fix — a step-3 or departure failure is never repaired, contrary to ADR 0021 §7 (§10.2.2 A registration history)

- Evidence:
  - `Registration::register()` lines 78-80 return the existing student early and never call `activate()`. If step 3 failed after the school commit, the central registration stays `pending` for good.
  - Pending registrations are excluded from "registered here" (`LearnerIdentityService.php:92,290,317`) and from previous-Student-ID matching (`RegistryMatcher.php:48`), so the learner is invisible to later transfer matching.
  - `StudentLifecycle::transition()` lines 149-153 call `depart()` / `returned()` after the school commit with no retry. A failure there leaves the central registration `active` while the school record is Withdrawn.
  - ADR 0021 §7 says "trying again completes it". That is true only for failures before the school commit.
- Fix:
  - In the early-return branch, call `activate()`. It is already idempotent and returns when the registration is not pending.
  - For depart/returned, either dispatch a tenant-aware idempotent job, or extend P16-F11 to reconcile school status against central registration status.
  - Correct ADR 0021 §7, and add a test for a step-3 failure followed by a retry.

### F16-4 — Should-fix — the Learner ID YEAR is described three ways (D-52, LID-01)

- Evidence:
  - ADR 0021:42 says "the UTC year at creation".
  - `docs/modules/learner-identity.md:9` says "the year the learner joined the network".
  - The code uses the registrar-entered **admission date** year: `Registration.php:93` passes `$admitted->year`, and `RegistrationInput.php:94` allows 2000 up to one year in the future. A backdated or next-year admission therefore produces, for example, `ALT-2024-…` or `ALT-2027-…` for a learner created in 2026.
- Why: YEAR is informative, and uniqueness rests on the eight digits, so D-52 is not broken. But the identifier is permanent, so the rule must be fixed now and stated once.
- Fix: choose one rule and make the ADR, the module doc and the code agree:
  - (a) the UTC year of creation (what the ADR says); or
  - (b) the year of first admission on the network (what the code does).
  - Label the choice IMPL-REC. If the v1.4 text of §10.2.2 A defines YEAR, follow it exactly. Otherwise list it for AfroLandTech (D16-Q1). Interim recommendation: (a) (Recommended), because it cannot be influenced by a typed date.

### F16-5 — Should-fix — Learner IDs are spent on predictable school-side refusals (D-08 "never reused" holds, but numbers are wasted and orphan identities are created)

- Evidence:
  - The central reservation (`Registration.php:93`) happens before checks that can be known in advance:
    - width exhausted (`StudentIdGenerator.php:278`)
    - issuance hold (`:259`)
    - school code missing (`:225`)
  - `Ac1LearnerIdTest.php:79-92` shows a full width spending `ALT-…-00000001` and leaving a `pending` registration.
  - If the registrar then starts a new check instead of retrying, a second identity is created. The orphan then appears as a "possible match" for that same learner network-wide.
- Fix:
  - Pre-check width, issuance hold and school code in `Registration::register()` (or `StudentIdGenerator::prepare()`) **before** `reserve()`. This cannot be race-free, but it removes the deterministic cases.
  - Extend P16-F11 to list learners with no active registration, so reviewers can retire orphans (status `retired` already exists).

### F16-6 — Should-fix — a presented Learner ID or a previous Student ID alone works as a network lookup (Prompt 16 §10 "no browsing or searching of other schools' learners"; §10.2.2 C)

- Evidence:
  - `RegistryMatcher.php:42-55` returns a *reference* candidate for any well-formed Learner ID, or for any previous Student ID with no school code, whatever the name and date of birth say.
  - `LearnerIdentityService::match()` then shows initials, birth year and the **current school name**.
  - Learner IDs are sequential, and Student IDs are derived from public school codes plus a sequence, so both can be enumerated. The rate limits (20/min per user, 600/h per school, IMPL-REC) slow this down but do not stop it.
  - The masked fields are what §10.2.2 C allows. The issue is that the lookup needs no corroboration.
- Fix (IMPL-REC, for the security-engineer to confirm):
  - Offer a reference candidate only when at least one entered detail agrees (birth year, or the family-name phonetic key).
  - Otherwise answer "this ID does not match the details entered", with no school name, and audit the mismatch.
  - Add an isolation test that a Learner ID typed with unrelated details reveals nothing.

### F16-7 — Should-fix — teachers see every student, guardian contact and photo in the school until Prompt 17 (STU-01 "teachers view assigned students", §29.A.3 least privilege, §16 / rule 20 "assignment scope")

- Evidence:
  - The `teacher` template holds `students.view` (`RoleTemplates.php:127-129`).
  - `StudentAuthority::allows()` has no scope check.
  - `Ac4StudentsLifecycleTest.php:65` *asserts* that a teacher can view.
  - STU-01 in the traceability matrix mentions the gap, but no follow-up ID owns it (P16-F1 is enrollment, not authorization scope).
- Why: v1.4 states the required behaviour, so no AfroLandTech decision is needed. A permission without its scope is the pattern rule 20 forbids.
- Fix (Recommended): fail closed now. A user without `academic.school_wide_scope` or `students.edit` sees no student records until Prompt 17 supplies class assignments. Change the Prompt 16 test accordingly; it is new in this prompt and uncommitted, so no recorded decision is needed.
- Minimum alternative: add follow-up P16-F12 owned by Prompt 17, with an acceptance test there, and make it a **Phase 1 exit-gate condition**. Until then, guardian phone numbers and photos are hidden on the server from viewers without `students.edit`.

### F16-8 — Should-fix — STU-02 is reported Done, but not every transition is reachable (STU-02 acceptance "All transitions implemented"; §10.2.3)

- Evidence: in `StudentStatus::next()` (`StudentStatus.php:55-67`), no status can become `TransferredIn`. Registration always starts at `Registered` (`Registration.php:104`). Promotion, repeating, vacation school, graduation and transfer outcomes have no caller until Prompts 22 and 28. ADR 0021 §9 says so itself.
- Fix:
  - Mark STU-02 **Partial**: the transition table, the read-only rule, re-entry and over-age are Prompt 16; Transferred In / Out and promotion-driven transitions are Prompts 22, 28 and 17 (P16-F1, P16-F5). This is the same treatment LID-04 already gets.
  - Add to LID-02's row that reviewer notices are log-only until Prompt 18 (P16-F2).

### F16-9 — Should-fix — Admissions: the Q-148 safe default makes the module unusable in pilot, and the tests bypass the real activation path (D-49, STU-04 "feature-state test")

- Evidence:
  - Catalog `admissions` depends on `website` (`FeatureCatalog.php`, Q-148 comment). `website` is still in development.
  - `ActivationService::assertActivatable()` (line 411 onward) checks release state and dependencies, so no school can activate Admissions through the real service until Prompt 33.
  - `tests/Fixtures/Students/Learners.php:32,39` enables `admissions` directly without `website`. The acceptance tests therefore prove behaviour in a state production cannot reach.
  - There is no test that an Inactive or Read-only Admissions refuses writes.
- Fix:
  - Add to Q-148 (and the decisions file) the consequence: "under the safe default (a), Admissions cannot be activated for any school until Website is released (Prompt 33)". AfroLandTech must see this when choosing (D16-Q2).
  - Add a feature-state test: Admissions Inactive → `receive`/`move`/registration from an application refused; Read-only → reads allowed, writes refused.
  - Add a test through `ActivationService` that records today's dependency behaviour.

### F16-10 — Should-fix — school edits to legal name and date of birth drift away from the registry silently (§10.2.2 G controlled corrections; LID-04)

- Evidence: `Students::updateDetails()` (`Students.php:50-63`) changes `first_name`, `last_name` and `date_of_birth` in the school record only. The central identity, which is used for matching, keeps the old values, and nothing prompts a correction request.
- Fix (IMPL-REC):
  - When a legal name or date of birth changes, file a central correction request (`IdentityChanges::requestCorrection`, status `requested`) with the before and after values, in the same action. Or require the registrar to choose "request a central correction" in the same form.
  - Never apply it centrally without D-60. Record the choice in ADR 0021 §8.

### F16-11 — Should-fix — central identity retention and school offboarding have no open question (§9.10, D-20/D-21, §18.2)

- Evidence: `docs/privacy/learner-identity.md:36` says retention of central identity records "is not defined in v1.4; nothing is deleted until AfroLandTech decides", but no Q-number exists. It is also not stated what happens to `learner_registrations` (tenant reference, Student ID) and to `identity_corrections` (`before`/`after` names and DOB) when a school is deleted on day 120.
- Fix: raise an open question with the safe default "the central registry is not touched by school deletion; Learner IDs are permanent (D-08); nothing is deleted while EV-01 is open". Cite it in the privacy note and in the Prompt 13 deletion workflow documentation (D16-Q4).

### F16-12 — Should-fix (documentation) — IMPL-REC items that are not labelled in ADR 0021 (governance rule 2)

- Not labelled:
  - at most five candidates (§5)
  - survivor defaults to the older Learner ID (§8)
  - photo JPEG/PNG ≤ 2 MB and a 5-minute signed link (§9)
  - date of birth required and in the past (§9; see D16-Q3)
  - first and family initials only (N16-6)
  - withdrawal and re-entry reasons of at least 5 characters
  - "Applicant is not a student status" (N16-9)
  - platform-initiated merge proposals without a school request (§2 answer 3)
  - learner `sex` limited to female/male
- Fix: mark each **[IMPL-REC]** in the ADR. No behaviour change is needed.

### Notes (no action needed for Prompt 16 to pass)

- **N16-R1.** ADR 0021 §9 lists "Applicant" among the statuses, but `StudentStatus` has none. Reword it to say "Applicant is the admissions record (N16-9, IMPL-REC)".
- **N16-R2.** The previous-school documents deferral (N16-10, P16-F4) is accepted. It keeps the no-unscanned-upload posture of §10.11.12. Keep it Partial until Prompts 27/28, after 31/40.
- **N16-R3 (Prompt 28 / P16-F11).**
  - A merge re-links only registrations that have a Student ID (`IdentityChanges::relinks` filters out nulls). A pending registration that completes later stores the merged ID. This is harmless because `current()` follows merges, but reconciliation should cover it.
  - A merge of two identities registered at the **same** school leaves that school with two student records under one Learner ID. §10.2.3 says the same school keeps one Student ID, so Prompt 28 or the review UI needs a school-side "duplicate record" step.
- **N16-R4 (Prompt 17 onward).** The modules depend on each other directly:
  - the central `LearnerIdentity` module imports school classes (`StudentAuthority`, `RegistrationInput`, `StudentRefused`, and `Student` in the relink job);
  - `Students` imports `Admissions` models;
  - other modules are told to use the `Student` model directly (module doc).

  Before Prompts 17 to 22 add consumers, consider an `Api\Students` read contract like Prompt 15's, and a small identity-authority interface, so the central module does not depend on school action classes.
- **N16-R5.** `identity_match_requests.fields_hash` is an unsalted SHA-256 of low-entropy personal data (name and DOB). It can be reversed by dictionary attack. Use an HMAC keyed with an application secret, and purge or expire consumed and expired requests after a fixed IMPL-REC period. The audit log already keeps the counts.
- **N16-R6.** Free-text `verification_note`, `reason` and `evidence` are stored centrally. The UI copy should tell registrars not to type document numbers or guardian details there, unless needed (§10.2.2 A minimisation).
- **N16-R7.** Unmerge deletes the name-variation row the merge created (`IdentityChanges::unmerge`). This is acceptable, because the append-only merge event keeps the record of it. Only `identity_merge_events` is declared append-only, which is consistent with the ADR.
- **N16-R8.** N16-4 (400 MySQL connections in `compose.test.yaml`) is a test-stack setting only. It is correctly not presented as a capacity figure (P16-F10, Prompt 43).

## 4. Conditions (before Prompt 16 is marked Passed)

- **C16-1.** Fix F16-1 and F16-2, with tests. Prompt 15 AC4 must pass unmodified.
- **C16-2.** Fix F16-3 to F16-12, or record each one in the decisions file as a follow-up with an owner prompt. F16-7 may be deferred only with a Phase 1 exit-gate condition, and F16-8 only by correcting the STU-02 status.
- **C16-3.** Completion evidence (governance rule 6, protocol section D):
  - `docs/evidence/PROMPT_16/` with ACCEPTANCE_CHECKLIST.md, the AC1–AC5 runs, the isolation group, the authorization matrix, E2E and the concurrency evidence the prompt asks for (§18);
  - the final report;
  - CHANGELOG and register completion.
  - The traceability rows cite this folder already. Until it exists, no row may stay "Done".
- **C16-4.** The §13 manual check (P16-F9) is recorded as open, unless a person has done it. It must not be reported as done.
- **C16-5.** Security-engineer and code-reviewer reviews are recorded (governance rule 9: identity, authorization and privacy are critical components). F16-6 goes to the security-engineer explicitly.

## 5. Items that need an AfroLandTech decision (not resolved here)

| ID | Question | Interim safe behaviour |
|---|---|---|
| D16-Q1 | What does YEAR in `ALT-YEAR-NNNNNNNN` mean: the year the identity was created, or the year of first admission on the network? (F16-4; only if §10.2.2 A does not already say) | The UTC year of creation (Recommended), labelled IMPL-REC |
| D16-Q2 | Q-148: the direction of the Admissions ↔ Website dependency, now with the stated consequence that under (a) Admissions cannot be activated before Prompt 33 (F16-9) | Catalog unchanged (Q-148 option (a)) |
| D16-Q3 | May a learner be registered without a known date of birth, or with only an approximate one? Today DOB is required at school and central level, and DOB is the core matching field (§10.2.2 A, C). An unknown DOB could block registration for some learners | Required (current behaviour), labelled IMPL-REC; raise as a new open question |
| D16-Q4 | Retention of central identity data (learners, registrations, corrections) after a learner leaves the network, and when a school is deleted (F16-11) | Nothing central is deleted; school deletion does not touch the registry (D-08 permanence; EV-01 open) |
| Q-149 | Match guardian phones across schools (already raised) | School-only (as built) |

## 6. Sign-off

Architecture compliance: **approve with conditions** (C16-1 to C16-5). Once the conditions are met, the chief architect re-checks F16-1, F16-2, F16-3, F16-7 and F16-8 only. Disputed points go to AfroLandTech.
