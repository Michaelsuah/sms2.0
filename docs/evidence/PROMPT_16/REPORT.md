# Prompt 16 — Learner Identity Service, Student IDs, students, guardians, admissions — Final Report

**Status:** Passed with recorded deferrals (9 December 2026), pending AfroLandTech's answers to Q-148, Q-149 and Q-152 to Q-154 and the §13 manual check by a person. Q-150 and Q-151 were answered on 9 December 2026 (D16-1, D16-2).

**Branch and commit:** `prompt/16-learner-identity-students`, cut at 83b6f67, the head of Prompt 15, which was merged into `main` as PR #20 (26966c9). Code a855893, tests 48dcd87, docs a2c7bcc, evidence 2379947, decisions D16-1/D16-2 9f1ee3d. PR #21 (https://github.com/Michaelsuah/sms2.0/pull/21). The test outputs come from the runs described under Tests; the manifest names 9f1ee3d.

**Current state found at start** (`CURRENT_STATE.md`):
- **Reused:**
  - the D-60 `LearnerIdentityChange` operation;
  - the platform and school permissions with their role templates;
  - the four catalog entries;
  - `CodeAllocator` and `IssuanceGuard`;
  - `StudentIdPrefix`;
  - the Prompt 12 `student_id_sequences` table;
  - the Prompt 15 `AcademicCalendar` API;
  - `FileStore` and `PhotoSanitizer`;
  - `RequiresRecentConfirmation`.
- **Missing:** the central registry, all student, guardian, field and admissions tables, the services, the screens, and the documentation.

## Requirements addressed

| ID | Status | Notes |
|---|---|---|
| LID-01 | Done | One network Learner ID sequence (`ALT-YYYY-NNNNNNNN`), locked, created by the migration, never reused. The meaning of YYYY is Q-152 |
| LID-02 | Done | Matching on names, variations, date of birth, sex, previous school and Student ID, a presented Learner ID and external identifiers. Candidates are masked. Reuse happens only on positive verification, and there is never an automatic merge. An identifier alone needs the date of birth or family name to agree (D16-1). Reviewer notices are logged only until Prompt 18 |
| LID-03 | Done | `CC-DD-SSSS-YY-NNNN` from the school code at issue time, in the same transaction as the student. Width 4–6, grow-only, applies to new IDs only |
| LID-04 | Partial | Requests, two-person proposal and approval in one transaction, expiry, withdrawal, merge and unmerge, and relinking are done. Not done: transfers end to end (Prompt 28, P16-F5) and previous-school documents (P16-F4); notification channels come in Prompt 18 (P16-F2) |
| STU-01 | Partial | Records, guardians, photo, previous schools and external identifiers are done. Not done: previous-school documents (after malware scanning, P16-F4); teachers limited to assigned students (Prompt 17; until then a Teacher sees none, D16-2); guardian portal (Prompt 29) |
| STU-02 | Partial | One transition table, history, read-only after withdrawal, re-entry rules, manual changes only on the page. Workflow statuses have their callers in Prompt 22 (promotion, graduation) and Prompt 28 (transfers) |
| STU-03 | Partial | School-defined fields for students and applicants (nine types), no schema change per school, validated on every save. Not done: their use on ID cards (Prompt 27) and in offline registration (Prompt 30) |
| STU-04 | Partial | Applications received → accepted → registered once, with feature states tested. Not done: the offer letter as a document type (Prompt 27, P16-F3) and the website form (Prompt 33). Under the Q-148 default, no school can activate Admissions before Website |
| TEN-03, TEN-06, TEN-11 | Extended | Isolation tests for every new path. The `learner_identity` cross-tenant path reads the central registry and the calling school only |

D-60 row 3 is "Wired in 16 ✔" in the register, with the one-transaction wording.

## What was built

- **`app/Modules/LearnerIdentity` (central):**
  - `LearnerIdAllocator` and `RegistryMatcher`, with masked candidates and the identifier corroboration rule.
  - `LearnerIdentityService`:
    - `match`, `reserve` (lock order and deadlock retry), `reconcile`, `recordExternalId` and `current`;
    - rate limits and the probing alert.
  - `IdentityChanges`: requests, proposals, and approve / reject / withdraw / expire in one transaction; merge and unmerge.
  - `RelinkLearnerReference`, which reads the current owner.
  - `SchoolRequestLimit`.
  - The platform review page, with a sensitive-read audit.
- **`app/Modules/Students`:**
  - `Registration` (check and register), `StudentIdGenerator`, `StudentIdSettings` and `StudentLifecycle`;
  - `CentralRegistrationSync` with the `SyncCentralRegistration` retry job;
  - `Students`: details, photo with a pixel cap, and requests that follow school edits;
  - `CustomFields` and `LiberianPhone`;
  - Livewire pages for the list, registration, a student, and form fields with the Student ID width.
- **`app/Modules/Guardians`:** guardians, many-to-many links and the primary contact.
- **`app/Modules/Admissions`:** applications and their review history, with registration from an accepted application.
- **`app/Modules/AcademicCalendar/Api`:** `level()`, `levels()`, `yearOptions()` and `LevelRef`, for other modules (F16-1).
- **Routes and menus:** `routes/students.php` and `routes/learner-identity.php`, menu entries, and 7 permission-matrix rows.
- **Feature catalog VERSION 7:** `students`, `guardians`, `admissions` and `platform.learner_identity` move to pilot (D9-1).
- **Seeders and accounts:** the E2E seeder and a registrar demo account.

## Database changes

- **Central** (`2026_12_08_000001`):
  - `learners`, `learner_name_variations`, `learner_registrations`, `learner_external_ids`;
  - `identity_match_requests`, `identity_review_queue`, `identity_corrections`;
  - `identity_merge_events`, which is append-only through database triggers;
  - the `learner_network` counter row is created by the migration.
- **Tenant** (`2026_12_08_100002`):
  - `students` (unique `registration_key` and `applicant_id`), `student_identifiers`, `student_status_history`, `previous_school_references`;
  - `guardians`, `student_guardians`;
  - `custom_field_definitions`, `custom_field_values`;
  - `applicants`, `applicant_reviews`;
  - `student_id_sequences` is used as built in Prompt 12.
- **Classification and allow-list:** all are classified in `config/data_classification.php` (tenant) and in the central allow-list test.

## Tests

Each suite ran alone on a quiet stack on 9 December 2026. `make test-fast` was re-run on 9f1ee3d (D16-1/D16-2 commit, which renamed one acceptance test and added an assertion); `make e2e` and `make scan` ran on the code committed as a855893–a2c7bcc, and no screen, route or dependency changed after them. The manifest names 9f1ee3d:

| Run | Result |
|---|---|
| `make test-fast` | **exit 0** |
| Hooks, Gitleaks, Pint, PHPStan | Pass |
| Pest | **1,468 passed (21,592 assertions)**, 0 failed, 0 skipped |
| Coverage gate | Passed: `app/Modules` 85.5 %, `app/Support` 90.6 %, all of `app/` 86.1 % |
| Isolation group | **138 passed (488 assertions)** |
| `make e2e` | **65 / 65 passed** on desktop and the throttled 360 px phone, axe included, with the registrar journey (`tests/e2e/registration.spec.ts`) |
| `make scan` | Gitleaks: no leaks. Trivy: 0 vulnerabilities (fs, app, backup and tiles images) and 0 misconfigurations. composer audit and npm audit: none |

New tests for Prompt 16:
- `tests/Acceptance/Prompt16`: 45 tests, including the concurrency test.
- `tests/Feature/Students`: 30 tests (19 are review regressions).
- `tests/Unit/Students`: 7 tests with datasets.
- Isolation: 11 tests.
- Permission matrix: 7 rows.
- Browser: 1 journey × 2 projects.

Outputs and SHA-256 values are in `test-output/MANIFEST.md`.

### Concurrency evidence (§33.6, §18 of the prompt)

`tests/Acceptance/Prompt16/Ac2ConcurrencyTest.php` (group `concurrency`, part of the normal Pest run): 100 separate PHP processes register 100 new learners at the same moment across 3 schools, against a scratch central database.

Output of the final run (`test-output/concurrency-registrations.txt`, 9 December 2026, 31.1 s, on 9f1ee3d):

```
Learner IDs (sorted): ALT-2026-00000001 … ALT-2026-00000100
Unique Learner IDs: 100
School 1 (01-01-0001, code 01001001): 34 Student IDs 01-01-0001-26-0001 … 01-01-0001-26-0034, unique 34
School 2 (01-01-0002, code 01001002): 33 Student IDs 01-01-0002-26-0001 … 01-01-0002-26-0033, unique 33
School 3 (01-01-0003, code 01001003): 33 Student IDs 01-01-0003-26-0001 … 01-01-0003-26-0033, unique 33
```

The test asserts no duplicate and no gap for both kinds of ID. The child process exits non-zero on any error, and the parent checks the exact output format. Its first runs found:
- a real deadlock in the central reservation (N16-2), fixed by the lock order, the migration-created counter, `prepare()` and a retry on deadlock;
- a harness blind spot (N16-3).

After the fixes it passed three runs in a row, and again in every full run since.

### Changed earlier tests, each for a recorded reason

- **Prompt 08 AC1:** adds the four pilot entries (D9-1, N16-1).
- **Permission matrix:** 7 new rows. The Teacher cells for the student list and page are 403 (D16-2).
- **`StudentsIsolationTest` relink test:** rewritten so that its school B assertion can fail (S16-11).

The `tests/Acceptance/Prompt16` files were not changed after the reviews, and the Prompt 15 AC4 test is unchanged. Nothing was skipped or weakened.

## Acceptance criteria

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Learner IDs are central, sequential, locked, never reused | **PASS** | `Ac1LearnerIdTest.php`, `Ac2ConcurrencyTest.php` |
| AC2 | Student IDs per D-52, concurrency-safe, never reused, width rule | **PASS** | `Ac2StudentIdTest.php`, `Ac2ConcurrencyTest.php` |
| AC3 | No automatic merge; maker-checker merges with unmerge | **PASS** | `Ac3MatchingMergeTest.php`, `ReviewFindingsTest.php` |
| AC4 | Students, guardians, custom fields, lifecycle and admissions work | **PASS** | `Ac4StudentsLifecycleTest.php`, `StudentPagesTest.php`, `registration.spec.ts` |
| AC5 | Isolation and privacy tests pass; security review passed | **PASS** | `Ac5PrivacySecurityTest.php`, `StudentsIsolationTest.php`, security review with no critical or high findings and its must-fix done |

The test-by-test mapping is in `ACCEPTANCE_CHECKLIST.md`.

The §13 manual check (a registrar registers a learner from another demo school with the Learner ID, and a new learner with a similar name) is **open**: see `MANUAL_CHECK.md` and P16-F9. It is not claimed.

## Reviews

All three reviews are in `docs/reviews/prompt-16-*.md`, and their resolution is in `REVIEW_RESOLUTION.md`.

- **Code reviewer: request changes.**
  - The 3 blocking findings are fixed: a change stuck after a failed apply, a change stuck after expiry, and teachers seeing every student.
  - The 7 should-fix findings are fixed or partly fixed.
  - The nits are fixed or recorded as owned follow-ups.
- **Security engineer: no critical or high findings.**
  - S16-2 (must-fix) is fixed.
  - S16-1 is fixed on the safe side; AfroLandTech confirmed the rule (D16-1).
  - The low findings are fixed, except the reuse review sampling (P16-F13) and the end-to-end metadata test (P16-F18).
- **Chief architect: approve with conditions C16-1 to C16-5.** All are met. F16-5 is partly fixed: a full Student ID width can still spend a Learner ID, which is documented in N16-16 and P16-F12, because the AC1 acceptance test relies on that failure.

## External gates honoured

- No Ministry identifier format or national learner ID was invented. External identifiers are optional and recorded manually (EV-07).
- No Liberian numbering-plan prefix was invented: phones are validated by country code and length only.
- No retention period for central identity data was invented (Q-154, EV-01).
- No production capacity figure: the 400 MySQL connections are a test-stack setting (N16-4, P16-F10).
- No price or provider term is involved.

## ADRs written

ADR 0021 (`docs/adr/0021-learner-identity-students.md`), updated after the reviews: §3, §5, §7, §8, §9, §11 and §12. Implementation choices are labelled IMPL-REC.

## Deviations, open issues and questions for AfroLandTech

- **Decisions answered in the session (9 December 2026, recommended option each):**
  - D16-1 (Q-150): an identifier counts only when the date of birth or family name also agrees.
  - D16-2 (Q-151): only staff with school-wide scope see student records until class assignments exist in Prompt 17.
- **Open questions.** Each has a safe interim default, as built:
  - Q-148: the Admissions ↔ Website direction. Consequence: Admissions cannot be activated before Prompt 33.
  - Q-149: guardian phones across schools.
  - Q-152: the YEAR in a Learner ID.
  - Q-153: unknown date of birth.
  - Q-154: central identity data when a learner leaves or a school is deleted.
- **Restrictions confirmed by AfroLandTech:**
  - a Teacher sees no student records until Prompt 17 (D16-2);
  - an identifier alone reveals no learner (D16-1).
- **Deferrals:** previous-school documents until malware scanning exists (N16-10, P16-F4); notifier channels in Prompt 18.
- **Follow-ups:** P16-F1 to P16-F21 (`docs/decisions/2026-12-08-prompt-16-decisions.md`).
- **One acceptance-test title was corrected after D16-2.** "AC4 students: a teacher can view …" now reads "a teacher cannot view (until class assignments, D16-2), register or edit", and the test also asserts that viewing is refused. This makes it stricter, not weaker.
- **Older outputs in the manifest.** The backup, monitoring, infrastructure and map outputs date from Prompts 11 and 14. Prompt 16 does not touch those areas, so they were not re-run.

## Next prompt readiness

**Yes, with conditions.** Prompt 17 (classes, enrolment, subjects) can start:
- `StudentLifecycle::transition()` and the student records are ready;
- the teacher restriction is designed to be lifted by class assignments (P16-F21).

Before Prompt 16 is merged:
1. Commit and open the PR.
2. CI must pass.
3. AfroLandTech must approve.
4. A person must do the §13 manual check.
5. Q-150 and Q-151 are answered (D16-1, D16-2), so Prompt 17 can build teacher scope on them.
