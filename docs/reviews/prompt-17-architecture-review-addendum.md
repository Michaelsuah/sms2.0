# Prompt 17 — architecture review addendum (ACS-06 contract fix)

Reviewer: chief-architect (independent agent), 10 December 2026, branch `prompt/17-classes-timetable-staff` at 1893460. This is a read-only delta review: I ran no tests, and I changed no code. It covers the fix for the Prompt 15 contract break found by the full gate (N17-14, ADR 0022 §2). It also briefly covers S17-5 and P17-F6. The original review is `docs/reviews/prompt-17-architecture-review.md`.

Requirements: ACS-06 (§9.11.6–9.11.7), CLS-01, CLS-02, CLS-03, STU-05, HR-01, AUZ-03; §9.1/§9.2.1 (data placement), §27 Phase 1.

**Verdict: PASS. The fix is REQ-compliant with §9.11.6 / ACS-06, and `CalendarReferences` is an acceptable IMPL-REC. The residual is acceptable for the Phase 1 exit (test school only). The earlier sign-off stands, with one added condition (C6, documentation only) and two follow-ups.**

## Answers

1. **§9.11.6 / ACS-06, letter and intent: satisfied.**
   - `Ac4AcademicCalendarApiOnlyTest.php` is unchanged (it is not in 2d25387, cfba9db or 1893460).
   - The test's regex misses aliased forms such as `'academic_years as y'`, so I also ran a wider grep over `app`, `routes`, `config`, `database` and `resources`. Outside the module and its own migration and routes, nothing names AcademicCalendar tables, models or actions. `Students` (`StudentLifecycle::endEnrolments`, `StudentPage`) and `ClassSponsors\Scope\EloquentSchoolAssignments` now go through `openYearIds()` / `yearOptions()`.
   - The intent of ACS-06 is that consumers depend on the configured structure only through the API, so the structure can change without breaking them. This holds:
     - consumers hold only ids;
     - they read `YearRef`/`LevelRef`;
     - the only coupling in the other direction is the registry that consumers fill in themselves (dependency inversion, in the `Api` namespace).
   - `E2eCalendarSeeder` lives inside the module, so it is legitimately exempt.
2. **Integrity: acceptable.**
   - **Years.** `AcademicYears::delete` locks the year row and then asks `CalendarReferences`. `ClassRecords::addSection` and `Timetable::addSlot` take the same row lock through `lockYear()`, so the two are serialised. `copyDay` delegates to `addSlot` per slot, so it also locks, and A17-5 option (a) still holds. Every other year-holding row (class-subject, sponsor, enrolment, timetable entry) copies its year from an existing section, which already references the year. A Draft year therefore cannot be deleted from under a Prompt 17 record. Closed and Active years are never deleted at all.
   - **Levels.** A used level is retired, never deleted, which matches §10.3.2 ("never re-labels past results"). The only gap is the race in the residual below.
   - **What the change gives up.** Replacing database FKs with an application-level check is a real loss of database enforcement. It is justified because §9.11.6 forbids the coupling, and because all of these tables live in the same school database (§9.2.1), so there is no cross-tenant aspect.
3. **Earlier sign-off: stands, with C6 added below.**

## Findings

**AX-1: Low. The residual is understated in ADR 0022 §2 / N17-14.**
- The add-versus-delete race also affects `subject_academic_levels`, not only `class_levels`. `Subjects` validates level ids through `AcademicCalendar::level()` and then calls `syncLevels()` without a lock, while `AcademicLevels::retire` checks usage without a lock and deletes when the level looks unused.
- Effect: a dangling level id, shown as "—". There is no data loss, no cross-tenant effect, and only `academic.manage` holders can trigger it.
- Acceptable for the Phase 1 exit (test school, Q-085).
- **Required (C6):** the ADR and N17-14 name both tables.
- **Follow-up under P17-F5 (Prompt 19, before attendance or grades consume levels):** lock the level row in `retire`, and expose a `lockLevel()` API that `addLevel` and subject saves use.

**AX-2: Low. Prompt 16 year/level holders are not registered.**
- These columns:
  - `student_status_history.academic_year_id`;
  - the applicants table's `academic_level_id` / `academic_year_id` (`2026_12_08_100002_create_student_tables.php` lines 77, 165–166).
- They are plain columns with no FK and no `CalendarReferences` entry. A Draft year or an unused level referenced only by an application can still be deleted.
- This existed before this change and is not a regression. It now has a ready mechanism.
- Follow-up (P17-F5): register them in the Admissions and Students providers.

**AX-3: Low. Registration is only a convention.**
- Nothing proves that every tenant column named `academic_year_id` / `academic_level_id` outside the module is registered.
- Follow-up (P17-F5): add a schema-scan architecture test (tenant columns compared with `CalendarReferences::recordTypes()`), with a negative control, in the style of the Prompt 15 AC4 test. This would have caught AX-2.

**AX-4: Info. The contract test's table regex only matches quoted bare names.**
- It misses aliases (`'academic_years as y'`) and raw SQL fragments. I found no such use today.
- Optional hardening when the test is next touched. The acceptance test must not be weakened (rule 6).

**AX-5: Info. S17-5 narrowing.**
- Refusing only when no activation link can reach the last activated administrator restores the ordinary D-61 recovery that Prompt 06 AC2 requires.
- No confirmed decision changes. The security-engineer owns the substance.

**AX-6: Info. P17-F6.**
- `--innodb-file-per-table=OFF` appears only in `compose.test.yaml`, not in `compose.yaml`. It is a test-environment IMPL-REC with no effect on production schema or the D-05 target.

## Sign-off

chief-architect — APPROVED WITH CONDITIONS (2026-12-10, addendum to 2026-12-09) — conditions 1–5 of the 2026-12-09 sign-off stand unchanged. Condition (3), green `make test-fast` and `make e2e` with counts recorded, must be met by the final gate run that includes this fix. Added: (6) ADR 0022 §2 and N17-14 state that the unserialised level residual covers both `class_levels` and `subject_academic_levels` (AX-1). AX-1 (locking), AX-2 and AX-3 are recorded as P17-F5 follow-ups owned by Prompt 19. AX-4 to AX-6 are notes only.
