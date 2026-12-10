# Prompt 15 — decisions, implementation notes, questions and follow-ups (8 December 2026)

Written by Claude Code during Prompt 15 (school configuration, academic years, a versioned and lockable academic structure, levels and curriculum). The implementation recommendations are in ADR 0020. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (8 December 2026)

Asked in the Claude Code session through the question dialog on 8 December 2026; each answer was the option marked "recommended", chosen by the AfroLandTech user running the session.

| ID | Question | Answer | What it means |
|---|---|---|---|
| D15-1 | How to read "only one Active year per level group unless the school configures otherwise" | **One Active year per school by default** (recommended) | A school setting allows several Active years (levels on different calendars, such as TVET). Even then a level is in at most one Active year (ADR 0020 §6) |
| D15-2 | The prompt calls the approver permission `academic.structure.approve_correction`; the Prompt 07 catalog, role templates and matrix use `academic.structure_correction_approve` | **Keep the catalog name** (recommended) | `academic.structure_correction_approve` stays. The prompt's spelling is treated as wording only |
| D15-3 | The wired provisioning hook changes what the Prompt 12 acceptance test AC2 and `tests/e2e/onboarding.spec.ts` assert ("pending_hook" → done) | **Keep the change** (recommended) | Both tests now require the `academic_structure` step to be DONE, with the hook name, "empty (Q-027)" and the checklist step, and the SMS step to stay `pending_hook`. This is stricter than before. Closes P12-F4 |

## Implementation notes (recorded during the work; details in ADR 0020)

| ID | Note |
|---|---|
| N15-1 | The prompt names the ADR "0014", but ADR 0014 already exists (Prompt 10). This ADR is **0020**, the next free number |
| N15-2 | Prompt 08 AC1's list of released modules gains `school_configuration`, `users_roles` and `academic_year` (D9-1: the prompt that builds a module moves it to pilot). Feature catalog VERSION 6 |
| N15-3 | Limits on one structure: 4 depths, 24 parts under one parent, 300 parts in total. They are protection limits, not product rules (ADR 0020 §3) |
| N15-4 | The lock path is proven with a test-only model (`tests/Fixtures/AcademicCalendar/AttendanceStub.php`, table `p15_reference_stubs` created by the test). Real grade, attendance and examination records register in Prompts 19 and 20 (P15-F2) |
| N15-5 | No starter curriculum template exists. AfroLandTech has not supplied one, and the prompt forbids applying one automatically. The levels screen says "No national curriculum is built in." |
| N15-6 | The Lucide icons the new screens use were added to `scripts/sync-lucide-icons.mjs` and synced. The component gallery lists every icon, so its visual baselines were re-recorded (`make e2e-update-snapshots`) |
| N15-7 | Found by the browser test: the levels form used to write the platform name into "Your name for it" when a level was picked. On a slow link that response arrived after the person had typed and overwrote their text. The name is now never written from the server: an empty name takes the platform name when the level is added, and the help text says so |
| N15-8 | PHPStan found two column comments chained after `constrained()`, which attached them to the foreign key and dropped them. They now come before `constrained()` |
| N15-10 | Independent review fixes, each with a regression test in `tests/Feature/AcademicCalendar/ReviewFindingsTest.php` (details in `docs/evidence/PROMPT_15/REVIEW_RESOLUTION.md`): approving and applying a correction is one transaction, so a failed change leaves the correction Pending and decidable (C15-1/S15-1); request, reject and withdraw are each atomic and serialised (C15-5/S15-5); a level cannot join a second year in use (C15-2); a reference is checked under the structure lock, and moving a record is checked again (C15-3); activations lock the year rows in order instead of deadlocking (C15-4); the builder's levels and parts are saved together (C15-6); the curriculum check runs inside its transaction (C15-10); an examination on a period is refused on the server (C-2); the record-type registry refuses a second model and counts soft-deleted rows (S15-7); correction requests cannot be changed or deleted (C15-12); the logo is stored without metadata (S15-4); a curriculum version has at most 100 subjects (S15-6); assigning a role with approver or segregated permissions raises a security alert (S15-2, interim) |
| N15-9 | PLT-04 also lists "SMS templates, channel preferences". Prompt 18 builds both (its task list names them), so PLT-04 is **partial** after Prompt 15 (P15-F1) |

## Open questions raised

Q-141 (§8.5 school levels and §10.3.2 academic levels), Q-142 (what a correction may change), Q-143 (references only in an Active year), Q-144 (an approver the requester set up), Q-145 (final examinations only above periods), Q-146 (what counts as a "future" year for a curriculum change), Q-147 (a school locking itself out of administration). See `docs/decisions/open-questions.md`.

## Follow-ups

| ID | Follow-up | Owner prompt |
|---|---|---|
| P15-F1 | SMS templates and notification channel preferences in school configuration (PLT-04 remainder, §22) | 18 |
| P15-F2 | Register attendance records in `StructureReferences` and create them through `ReferencesAcademicStructure`, so the first one locks the structure | 19 |
| P15-F3 | The same for grades and examination records (examination records reference `final_examinations`) | 20 |
| P15-F4 | Link class subjects to `curriculum_subjects.subject_ref` for the year's curriculum version | 17 ✔ |
| P15-F5 | Fill the promotion and graduation rule placeholders on `academic_levels` | 22 |
| P15-F6 | Show school branding (display name, colours, logo) and terminology on the school's pages, documents and public website | 27, 33 |
| P15-F7 | Decide whether the operating currency can still change once money records exist (today it can, and the change is audited) | 23 |
| P15-F8 | The §13 manual check: a person configures "Semester → Period 1–6 + 2 final exams" in under 10 minutes (`docs/evidence/PROMPT_15/MANUAL_CHECK.md`) | 15 (a person) |
| P15-F9 | Move `PhotoSanitizer` from `app/Modules/Mapping` to a shared support namespace; the school logo uses it too | 17 ✔ |
| P15-F10 | Refuse removing or suspending the last holder of `roles.manage` / `users.manage` in a school, and alert on suspending an administrator (Q-147, security review S15-3) | 17 ✔ |
| P15-F11 | Rate-limit staff invitations per school administrator (security review S15-6) | 17 ✔ |
| P15-F12 | Attendance, grade and examination records must keep their reference inside their own year and level, and store node ids, never `sequence` numbers (a correction renumbers sequences) (architecture review F-1, F-4) | 19, 20 |
