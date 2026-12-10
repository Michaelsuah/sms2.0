# Phase 1 exit — Platform and school foundation

- §27 Phase 1, Prompt 17 task 10 and AC4. Requirements: the Phase 1 rows of `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md` (listed below).
- **Exit condition (§27):** "a pilot school can be onboarded, located, configured, and can register learners with correct IDs."
- **Reading of "pilot school" (Q-085, N24, answered by AfroLandTech on 2026-12-10 as D17-8):** a *test* school in the local Docker stack. No real school is onboarded before the §33.6 must-pass list is green (Prompt 41). Production needs an authorization record (governance rule 7).
- **Date:** 9 December 2026.
- **Prompts:** 12 and 14–17, plus 13 (lifecycle). Prompts 12–16 are merged to `main` (PRs #14, #15/#16, #18, #20, #21/#22). Prompt 17 is on branch `prompt/17-classes-timetable-staff`.

## Exit gate

| Gate | Result | Evidence |
|---|---|---|
| **A pilot school can be onboarded** | PASS | Scenario step 1 below. Prompt 12 AC1 and AC2 in the same run (`tests/Acceptance/Prompt12/`) |
| **…located** | PASS | Scenario step 2. Prompt 14 AC1 (`tests/Acceptance/Prompt14/`) |
| **…configured** | PASS | Scenario step 3. Prompt 15 AC1–AC4 and Prompt 17 AC1–AC3 (`tests/Acceptance/Prompt15/`, `tests/Acceptance/Prompt17/`) |
| **…and can register learners with correct IDs** | PASS | Scenario step 4. Prompt 16 AC1–AC3, including the 100-process concurrency test (`tests/Acceptance/Prompt16/`) |

### The scenario test

`tests/Acceptance/Prompt17/Ac4PhaseOneExitTest.php` runs the whole path in one school. Onboarding, location verification, configuration, the Prompt 17 records, registration and enrolment all go through the production services.

Three things come from test fixtures. Each of them is proven on its own elsewhere:

| Fixture | What it skips | Where the real flow is proven |
|---|---|---|
| `Identities::schoolUser` creates the school accounts with their roles | Invitation, activation and two-step login | Prompt 06 AC (sign-in and MFA), Prompt 15 (staff invitations), `tests/e2e` sign-in journeys |
| `Features::enable` switches on the Prompt 16 features for the pilot | Central activation by AfroLandTech | Prompt 08 AC (activation framework) |
| `Maps::school` and `Onboarding::district` prepare the onboarding application | Typing the application on the screen | Prompt 12 AC1–AC2 and `tests/e2e/onboarding.spec.ts` |

1. **Onboarded.** An onboarding application is approved and provisioned into the school's own database (Prompt 12). The location is captured as Pending and not yet verified.
2. **Located.** A second platform user verifies the location through the D-60 approval (Prompt 14).
3. **Configured.** The scenario sets the time zone and the operating currency, then an academic year with its level and a structure, which is activated (Prompt 15). It then adds:
   - staff records with server-generated employee numbers: a teacher linked to a teacher account, and a bursar;
   - a class level and a class;
   - a subject;
   - the subject teacher and the Class Sponsor;
   - a timetable slot and a lesson (Prompt 17).
4. **Registers learners with correct IDs.** Two learners are registered (Prompt 16) and enrolled in the class (Prompt 17). The test checks each Learner ID against `ALT-YYYY-NNNNNNNN` and each Student ID against `CC-DD-SSSS-YY-NNNN`, with the school's code prefix.

Output of the run (the test writes `docs/evidence/latest/prompt17/phase1-exit-scenario.txt`; the copy for this exit is `docs/evidence/PROMPT_17/phase1-exit-scenario.txt`):

```
School code 01001001: onboarded (approved, provisioned), location verified, configured (time zone, currency, year, level, structure, staff, class, subject, teacher, Class Sponsor, timetable)
Learner 1: ALT-2026-00000001 / 01-01-0001-26-0001
Learner 2: ALT-2026-00000002 / 01-01-0001-26-0002
Both enrolled in Grade 10A.
```

In the browser, `tests/e2e/phase1-exit.spec.ts` runs the configure-and-register part on the seeded, already onboarded school 01001001, as an administrator and then as the teacher. Onboarding and location run in their own browser specs (`onboarding.spec.ts`, `map.spec.ts`). Results are in `docs/evidence/PROMPT_17/REPORT.md`.

## Phase 1 scope, item by item

### §27 Phase 1 bullets

| §27 Phase 1 item | Prompt | Evidence |
|---|---|---|
| Central Platform administration and school onboarding with approval and provisioning | 12 | `docs/evidence/PROMPT_12/REPORT.md` |
| School location capture, verification and the School Network Map | 14 | `docs/evidence/PROMPT_14/REPORT.md` |
| School configuration and guided setup checklist | 12 (checklist), 15 | `docs/evidence/PROMPT_12/REPORT.md`, `docs/evidence/PROMPT_15/REPORT.md` |
| Academic years and configurable academic structure; levels and curriculum | 15 | `docs/evidence/PROMPT_15/REPORT.md` |
| Central Learner Identity Service, Student IDs, students and guardians | 16 | `docs/evidence/PROMPT_16/REPORT.md` |
| Admissions foundation | 16 | `docs/evidence/PROMPT_16/REPORT.md` (the website's online admission form is Prompt 33, P16-F8) |
| School profile and website foundation | 12 (profile, unpublished public profile) | Partial: the school website is Prompt 33 (Q-091) |
| Currency fields on monetary records | 04 (Money type), 15 (operating currency) | `docs/evidence/PROMPT_04/REPORT.md`, `docs/evidence/PROMPT_15/REPORT.md`; there are no school money records until Phase 3 |
| HR base: staff records | 17 | `docs/evidence/PROMPT_17/REPORT.md` |
| Classes, subjects, timetable; Class Sponsor assignment | 17 | `docs/evidence/PROMPT_17/REPORT.md` |
| Lifecycle, offboarding, retention, deletion and export (Phase 0–1) | 13 | `docs/evidence/PROMPT_13/REPORT.md` |

### Phase 1 catalogue requirements

These are the requirements the catalogue assigns to Phase 1 (`requirements.csv`, column `phase`). The statuses are copied from `docs/traceability/TRACEABILITY_MATRIX.md`.

| Requirement | Prompt | Status (traceability matrix) |
|---|---|---|
| PLT-01 Platform Administration console | 12 | Done |
| PLT-02 Approval before provisioning; Student ID sequences initialised | 12 | Done |
| PLT-03 School profile and change requests | 12 | Partial: the transfer directory is used in Prompt 28 |
| GEO-04 Onboarding profile | 12 | Done |
| TEN-09 What onboarding produces | 12, 15 | Partial: the initial SMS allocation waits for Prompt 18 and EV-gated pricing (Q-124); grading and promotion rule approval is Prompt 22 |
| OFF-03 Reactivation | 13 | Done |
| OFF-04 Data classification before deletion | 13 | Done |
| OFF-05 Self-service export | 13 | Partial: spreadsheet (XLSX) exports and generated documents come with Prompt 27 |
| OFF-06 Two-person permanent deletion | 13 | Done |
| MAP-01 Location capture and verification | 14 | Done |
| MAP-02 Self-hosted tiles | 14 / 43 | Partial: built and measured locally; the KVM 4 deployment is Prompt 43 (P14-F3); production release waits for EV-12 (Q-135) |
| MAP-03 Internal and governance maps | 14 | Partial: the public map is Prompt 33 and waits for EV-12 |
| MAP-04 Map failure never blocks onboarding | 14 | Done |
| AUT-04 Device registration | 06 | Partial: the device console, the school notice (D-42) and anonymisation (D-41) are Prompt 30 |
| ACS-01, ACS-02, ACS-03, ACS-05 Academic structure | 15 | Done |
| STU-01 Student and guardian records | 16, 17 | Partial: previous-school documents wait for malware scanning (P16-F4); guardian portal access is Prompt 29. Teachers limited to their assigned students: done in Prompt 17 (D17-1) |
| STU-02 Student lifecycle | 16, 17 | Partial: Transferred In/Out have their workflow in Prompt 28; Promoted, Repeating, Vacation School and Graduated in Prompt 22. Class placement for Enrolled: done in Prompt 17 |
| STU-03 School form fields | 16 | Partial: use on ID cards is Prompt 27, offline registration Prompt 30 |
| LID-01, LID-02, LID-03 Learner ID, matching, Student ID | 16 | Done |
| LID-04 Corrections, merges, transfers | 16 | Partial: transfers are Prompt 28 |
| HR-01 Base staff records | 17 | Done; the rest of HR (qualifications, contracts, history) is Phase 3 (Prompt 25) per §27 |
| CLS-01 Classes, subjects, class-subject assignments | 17 | Done |
| CLS-02 Class Sponsor model | 17 | Done; the view/compile/print/download audit of grade sheets comes with them in Prompt 21 |
| CLS-03 Timetable | 17 | Done; period attendance and exam scheduling use it from Prompts 19 and 20 |
| STU-05 Enrolment | 17 | Partial: placement in a class per year is done. Per-learner optional subjects are P17-F4 (Prompt 20). Next-year enrolment from promotion outcomes is Prompt 22 |

## What Phase 1 does not claim

- **No real school** is onboarded, and **nothing is deployed**. The §33.6 must-pass list runs in Prompt 41. Production needs EV-20, EV-21 and an authorization record.
- **A real school.** Q-085 / N24 was answered on 2026-12-10 (D17-8): the Phase 1 exit uses a test school, and "before the first school is onboarded" in §33.6 means the first real school in production (Prompts 41–44).
- **Human checks (§13)** for Prompts 12 and 14–17 are open: each prompt has a `MANUAL_CHECK.md` for a person to do.
- **Partial requirements** are listed above, each with its owning prompt. None of them is needed for the exit condition.
- **Notifications** (applicant notices, identity reviews, feature notices) are log-only until the Notification Engine exists (Prompt 18).

## Verdict

**Phase 1 exit condition (§27): MET with a test school,** as AfroLandTech decided on 2026-12-10 (D17-8, Q-085). No real school is onboarded and nothing is deployed.

Final gate run, 10 December 2026, on laravel/framework 13.46.0 (code of commit b26c101; later commits change only documents):

| Gate | Result |
|---|---|
| `make test-fast` | Exit 0. Hook fixtures 152/152; Gitleaks no leaks; Pint 1,010 files; PHPStan no errors |
| Pest | 1,518 passed (22,764 assertions), 0 failed, 0 skipped |
| Coverage | `app/Modules` 84.6 %, `app/Support` 90.5 % (minimum 60 %) |
| Isolation group | 144 passed (567 assertions) |
| `make e2e` | 67 passed with the axe gate, including `phase1-exit.spec.ts` on desktop and mobile |
| `make scan` | Clean: Gitleaks, Trivy fs/config/images (app, backup, tiles), Composer audit (two malformed-range advisories ignored under N17-15), npm audit |
| Exit scenario | `Ac4PhaseOneExitTest`: school 01001001 onboarded, location verified, configured; learners `ALT-2026-00000001` / `01-01-0001-26-0001` and `ALT-2026-00000002` / `01-01-0001-26-0002` (`PROMPT_17/test-output/phase1-exit-scenario.txt`) |

Outputs and SHA-256 values: `docs/evidence/PROMPT_17/test-output/MANIFEST.md`.

Status of the sign-off conditions (`docs/reviews/prompt-17-architecture-review.md`, `docs/reviews/prompt-17-architecture-review-addendum.md`):

| Condition | Status |
|---|---|
| 1. A17-1 to A17-4 fixed | Met (`PROMPT_17/REVIEW_RESOLUTION.md`) |
| 2. A17-5 resolved | Met by option (a): `addSlot` locks the year; 20 parallel overlapping slots, 1 added |
| 3. `make test-fast` and `make e2e` green, counts recorded | Met by the final run above, which includes the ACS-06 fix |
| 4. Independent code and security reviews recorded | Met (`docs/reviews/prompt-17-code-review.md`, `prompt-17-security-review.md`) |
| 5. Valid for a test school only until Q-085 is answered | Answered (D17-8): the Phase 1 exit uses a test school; §33.6 applies before the first real school in production (Prompts 41–44) |
| 6. ADR 0022 §2 and N17-14 name both level tables (AX-1) | Met |

Still open, and not part of the exit condition: the §13 manual checks (`MANUAL_CHECK.md` for Prompts 12 and 14–17), the follow-ups P17-F1 to P17-F6, and the partial requirements listed above with their owning prompts. The `phase-1` tag is created only after AfroLandTech approves and merges the Prompt 17 pull request.

Sign-off: chief-architect — APPROVED WITH CONDITIONS (2026-12-09), addendum PASS with condition 6 (2026-12-10). The condition statuses above were checked against the final gate run; the chief architect has not reviewed them again. AfroLandTech approval: pending the pull request review.
