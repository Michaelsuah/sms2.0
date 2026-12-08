# Prompt 15 — School configuration, academic years, versioned/lockable structure, levels and curriculum — Final Report

Status: Passed with recorded deferrals (8 December 2026)
Branch/PR/commit: `prompt/15-academic-structure` from `main` 4c89d8a. Code 17f8960, tests 0f4e714 and bbd4d85, docs f224eaf, review fixes 04811d5, evidence 6505edf. PR #20 (https://github.com/Michaelsuah/sms2.0/pull/20).

Current state found at start (`CURRENT_STATE.md`):
- **Reused:**
  - the D-60 `LockedStructureChange` operation and its approver permission;
  - the school permissions;
  - the three catalog entries (in development);
  - Prompt 12's `school_settings` table (extended by new keys, no migration);
  - the setup checklist item;
  - the provisioning hook slot (null, P12-F4);
  - `RoleManager`, `IdentityAdministration`, `AccountActivations`, `AuthSession`, `FileStore` and the audit log.
- **Missing:** everything academic (tables, services, contract, screens) and the school configuration screens.

## Requirements addressed

| ID | Status | Notes |
|---|---|---|
| ACS-01 | Done | Own labels, depth (≤ 4) and counts per year and level group; the three §9.11.1 examples in a guided builder |
| ACS-02 | Done | `final_examinations` is its own table; refused on a period by the server (Q-145) |
| ACS-03 | Done | Independent copies per year; version per structure |
| ACS-04 | Partial | Lock mechanism done and proven with a test-only model; real triggers come with Prompts 19 (P15-F2) and 20 (P15-F3). Q-143 |
| ACS-05 | Done | D-60 row 10 wired: request → a different approver → one-transaction change → full before/after audit. Q-142 |
| ACS-06 | Partial | The `Api` contract and the static test are done; consumed by Prompts 19–22 |
| ACS-07 | Partial | Levels from the platform list, numeric/descriptive, curriculum versions (future only, Q-146), "No national curriculum is built in". Subjects: Prompt 17 (P15-F4). Rules: Prompt 22 (P15-F5) |
| PLT-04 | Partial | Branding and logo, timezone, terminology, currency, staff invitations, roles screen, audit log viewer. SMS templates and channel preferences: Prompt 18 (P15-F1) |
| TEN-09 | Extended | Academic-structure hook wired with an empty default (Q-027; P12-F4 closed; D15-3) |
| TEN-03, TEN-06 | Extended | Isolation tests for every new path |

Register: D-60 row 10 is now "Wired in 15 ✔"; P12-F4 is closed.

## What was built

- **`app/Modules/AcademicCalendar`:**
  - `Actions`: `AcademicYears`, `AcademicStructures`, `AcademicLevels`, `Curricula`, `StructureCorrections`, `AcademicAuthority`.
  - `Structure`: `StructureDefinition`, `StructureWriter`, `StructureExamples`.
  - `Api`: `AcademicCalendar`, `YearRef`, `NodeRef`, `ExamRef`, `StructureLock`, `StructureReferences`, `ReferencesAcademicStructure`.
  - `Catalog/AcademicLevelCatalog`.
  - `Livewire`: years, the four-step structure builder with preview tree, levels and curriculum, corrections.
  - `Provisioning/AcademicStructureHook`.
- **`app/Modules/SchoolConfig`:** `SchoolSettings`, `SchoolConfiguration` (branding with contrast check, sanitised logo through `FileStore`, timezone, terminology, currency), `StaffAccounts` (invitations), Livewire settings, users, roles and audit log pages.
- **Elsewhere:**
  - `app/Modules/Identity/Livewire/RequiresRecentConfirmation`: password re-asked on sensitive actions.
  - `RoleManager` raises an alert when a role with approver or segregated permissions is assigned (S15-2, interim).
  - Routes `routes/academic.php` and `routes/school-config.php`; menu entries; 17 Lucide icons.
  - Feature catalog VERSION 6: three entries moved to pilot (D9-1).
- **Docs:**
  - ADR 0020;
  - `docs/modules/academic-structure.md`;
  - quick guide `docs/guides/set-up-your-academic-year.md`;
  - decisions `docs/decisions/2026-12-08-prompt-15-decisions.md`;
  - Q-141–Q-147;
  - CHANGELOG, traceability, register.

## Database changes

- **Tenant:** `2026_12_08_100001_create_academic_calendar_tables` creates `academic_levels`, `academic_years`, `academic_structures`, `academic_structure_levels`, `structure_levels`, `structure_nodes`, `final_examinations`, `curriculum_versions`, `curriculum_subjects` and `structure_correction_requests`. All are classified in `config/data_classification.php`.
- **Central:** none.

## Tests

`make test` (= `make test-fast` + `make e2e`) on commit 04811d5, on a quiet stack: **exit 0**.
- Hooks, Gitleaks, Pint and PHPStan (level as configured): pass.
- **Pest: 1,379 passed (18,761 assertions)**, 0 failed, 0 skipped. Fixtures 152/152.
- Coverage gate passed: `app/Modules` 86.2 %, `app/Support` 90.6 %, all of `app/` 86.8 %.
- **Isolation group: 127 passed (429 assertions).**
- **Playwright: 63/63 passed** on desktop and the throttled 360 px phone, axe included. This adds the builder journey (`tests/e2e/academic-structure.spec.ts`).

New for Prompt 15:
- `tests/Feature/AcademicCalendar`: 36 tests (including 10 review regressions);
- `tests/Feature/SchoolConfig`: 8;
- `tests/Acceptance/Prompt15`: 17;
- isolation: 8;
- 8 permission-matrix rows;
- 1 browser journey × 2 projects.

`make scan`: Gitleaks found no leaks; Trivy found 0 vulnerabilities in the file system, configuration and the app, backup and tiles images; composer audit and npm audit found none.

Outputs and SHA-256 are in `test-output/MANIFEST.md`.

Changed earlier tests, each for a recorded reason:
- **Prompt 12 AC2 and `onboarding.spec.ts`:** they now expect the wired hook, with stricter assertions (D15-3, answered by AfroLandTech).
- **Prompt 08 AC1:** adds the three pilot entries under the standing D9-1 rule.
- **`SetupChecklistTest`:** the academic step now has its screen.
- **Gallery baselines:** re-recorded for the new icons.

Nothing was skipped or weakened.

## Acceptance criteria

- AC1: configurable structures, separate final exams → **PASS** (`ACCEPTANCE_CHECKLIST.md`, `tests/Acceptance/Prompt15/Ac1StructuresConfigurableTest.php`, `tests/e2e/academic-structure.spec.ts`).
- AC2: versioning, locking, maker-checker correction with full audit → **PASS** (`Ac2VersioningLockingCorrectionTest.php`, `ReviewFindingsTest.php`).
- AC3: levels and curriculum per §10.3.2, no national curriculum built in → **PASS** (`Ac3LevelsCurriculumTest.php`).
- AC4: the API is the only access (arch test) → **PASS** (`Ac4AcademicCalendarApiOnlyTest.php`, with negative controls).
- §13 manual check (a person, under 10 minutes): **open**, see `MANUAL_CHECK.md` (P15-F8). It is not claimed.

## Reviews

All three are in `docs/reviews/prompt-15-*.md`. Resolution is in `REVIEW_RESOLUTION.md`.
- **code-reviewer:** request changes, 1 blocking (C15-1, a correction stuck after a failed apply). Fixed with all six should-fix items; nits fixed or accepted with reasons.
- **security-engineer:** no critical or high findings. Two medium: S15-1 fixed; S15-2 has an interim alert and the refusal rule is Q-144. Low findings fixed or recorded (S15-3 → Q-147 and P15-F10; S15-6 invitations → P15-F11).
- **chief-architect:** approve with conditions C-1 to C-6, all met. The manual check is recorded as open.

## External gates honoured

- No national curriculum, starter template, statutory grading rule or Ministry approval was invented (governance rule 5).
- No price or provider term is involved.
- No EV gate is affected.

## ADRs written

ADR 0020 (the prompt says 0014, which is already taken; N15-1).

## Deviations / open issues / questions for AfroLandTech

- **Decisions D15-1 to D15-3,** answered in the session:
  - D15-1: one Active year per school by default;
  - D15-2: keep the catalog permission name;
  - D15-3: keep the strengthened Prompt 12 test.
- **Open questions:**
  - Q-141: school levels vs academic levels;
  - Q-142: correction scope;
  - Q-143: references only in an Active year (Prompt 20 must handle grade changes after a year closes);
  - Q-144: an approver the requester set up;
  - Q-145: examinations only above periods;
  - Q-146: the meaning of a "future" year;
  - Q-147: a school locking itself out.
- **Follow-ups P15-F1 to P15-F12** (`docs/decisions/2026-12-08-prompt-15-decisions.md`).
- **Activation race:** C15-4 is fixed by locking the rows in order. It is argued in ADR 0020 §6, but no multi-process test proves it.

## Next prompt readiness

**Yes.** Prompt 16 (Learner Identity, students) depends on Prompts 10, 12 and 15 (10 and 12 have passed). The academic year contract is available (`AcademicCalendar::currentYearFor`, `years`), and nothing in Prompt 15 blocks it. Merging needs CI and AfroLandTech's PR approval.
