# Prompt 15 — acceptance checklist

Test outputs: `docs/evidence/PROMPT_15/test-output/` (manifest with commit and SHA-256). Reviews and their resolution: `REVIEW_RESOLUTION.md`. Decisions: `docs/decisions/2026-12-08-prompt-15-decisions.md` (D15-1–D15-3); design: ADR 0020. Manual check (§13): `MANUAL_CHECK.md` (**open**, for a person).

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Structures fully configurable (labels, depth, counts) per year and level; final exams separate | PASS | `tests/Acceptance/Prompt15/Ac1StructuresConfigurableTest.php` (School A, School B, terms only, own words with 3 depths and uneven counts, different structures per level in one year, an examination is its own record and never a period). Builder in a browser: `tests/e2e/academic-structure.spec.ts` (desktop and throttled 360 px phone, axe on every step). Server refusal of an examination on a period: `ReviewFindingsTest` "C-2" |
| AC2 | Versioning per year; locking; maker-checker correction with full audit | PASS | `tests/Acceptance/Prompt15/Ac2VersioningLockingCorrectionTest.php` (2027/28 copy changed, 2026/27 unchanged; first referencing record via a test-only model locks; an examination record locks too; locked edit rejected and nothing changes; correction keeps before/after, requester ≠ approver, version 2, audit). Detail: `tests/Feature/AcademicCalendar/{StructureLifecycleTest,CorrectionsTest,ReviewFindingsTest}.php` |
| AC3 | Levels and curriculum versions per §10.3.2; no hard-coded national curriculum | PASS | `tests/Acceptance/Prompt15/Ac3LevelsCurriculumTest.php` (platform list with no subjects or rules, "No national curriculum is built in." on screen, numeric and descriptive levels mix, a curriculum change applies to future years only). Detail: `CurriculaAndLevelsTest.php` |
| AC4 | The `AcademicCalendar` API is the only way modules access the structure (arch test) | PASS | `tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php` (scan of `app/`, `routes/`, `config/`, `database/`, views; no internal class or table outside the module; no fixed period identifier; negative controls for each rule including grouped imports) |

## §12 automated tests

| §12 item | Test |
|---|---|
| Each §9.11.1 example modelled | AC1: "School A", "School B", "terms only" |
| An exam is not a period | AC1: "a final examination is its own record …"; `ReviewFindingsTest` "C-2" |
| 2027/28 changes don't alter 2026/27 | AC2: "changing the 2027/28 structure does not alter 2026/27" |
| Lock on first referencing record (test-only model) | AC2: "the first referencing record (test-only model) locks the structure" (`tests/Fixtures/AcademicCalendar/AttendanceStub.php`) |
| Locked edit rejected | AC2: "an edit to a locked structure is rejected and changes nothing"; `StructureLifecycleTest` |
| Correction records before/after, requester ≠ approver | AC2: "a correction records before and after …"; `CorrectionsTest`; `ReviewFindingsTest` |
| Curriculum change applies to the future only | AC3: "a curriculum change applies to the future only" |
| Arch test against fixed period identifiers | AC4: "no code assumes a fixed period identifier" + negative controls |
| Numeric and descriptive levels mix | AC3: "numeric and descriptive levels mix in one school" |

## §10 security and §11 isolation

| Requirement | Evidence |
|---|---|
| Configuration needs school admin permissions | `SchoolConfigServicesTest` "only a holder of config.manage …"; `StructureLifecycleTest` "only school staff of this school with the permission …"; permission matrix rows for the eight new routes (`tests/Authorization/matrix.php`) |
| Corrections are maker-checker and audited | AC2; `CorrectionsTest` (requester refused even holding the approver permission, audited and alerted); `ReviewFindingsTest` (atomic apply, requester refusal kept); recent password confirmation on approve/reject (`AcademicPagesTest`) |
| Users and roles UI respects segregated permissions | `SchoolConfigServicesTest` "a custom role starts with no permissions and nobody adds a segregated permission to a role they hold"; `ReviewFindingsTest` "S15-2" (alert on privileged role assignment) |
| Tenant-only records; isolation on structure endpoints and Livewire actions | `tests/Isolation/AcademicCalendarIsolationTest.php` (tables only in school databases; API, services, the structure page and HTTP route, corrections with a twin user id); `tests/Isolation/SchoolConfigIsolationTest.php` (settings, invitations, users page, audit page) |
