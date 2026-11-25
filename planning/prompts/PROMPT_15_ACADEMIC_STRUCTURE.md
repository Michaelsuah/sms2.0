# PROMPT 15 — School configuration, academic years, versioned/lockable structure, levels and curriculum

## 1. Purpose
Build the school-side base configuration: school settings, users and roles management UI, Academic Year and Session Management with a fully configurable, versioned and lockable academic structure (§9.11), final examinations as separate concepts, academic levels, and curriculum versions (§10.3.2).

## 2. Architecture sections to review
§9.11 and §9.11.1–§9.11.7 (all), §10.3 (Academic Year & Session Management row), §10.3.2, §10.4.12 (levels may be descriptive), §5 (terminology), §22 and §22.1 (configuration lists), §8.3, §18.5 (maker-checker for locked structure changes).

## 3. Implementation objectives
- No hardcoded hierarchy or labels.
- Each academic year keeps its own structure.
- The structure locks when meaningful data first appears.
- Corrections after locking go through maker-checker.
- Academic levels carry their own structure, subjects, curriculum version, grading model type and rule placeholders.

## 4. Detailed tasks
1. **School configuration (base set).**
   - School settings: display name and branding (logo and colours; tenant-side, §15.1), timezone display, operating currency (from Prompt 12 defaults), terminology preferences.
   - Users and roles UI built on Prompt 07: invite staff, assign roles, view the permission catalog, create custom roles (start empty).
   - The audit log viewer for school admins, including the platform support access history.
2. **Academic years.** `academic_years` (label such as "2026/2027", start and end dates, status: Draft, Active, Closed). Only one Active year per level group unless the school configures otherwise. Document the rule.
3. **Configurable structure model (§9.11.1, §9.11.7).**
   - `academic_structures` (per academic year and academic level group, version).
   - `structure_levels` (depth index, label such as "Semester", "Period", "Quarter", "Term", "Turn", "Tenue" or custom).
   - `structure_nodes` (tree instances with order, label, dates).
   - **`final_examinations`** as a separate entity linked to a structure node (for example Semester 1), never a node of the period level (§9.11.2).
   - Support the three example shapes from §9.11.1 in seeders used only for tests and demos.
4. **Versioning and locking (§9.11.3–§9.11.4).**
   - Structures are per year; copying last year's structure creates a new, independent version.
   - Lock trigger: the first grade, attendance record or exam record referencing the structure. Expose `StructureLock::assertEditable()` for modules, and wire the first triggers in Prompts 19 and 20.
   - Locked structures reject edits.
5. **Controlled correction (§9.11.5).** Correction request → authorization by a different user holding `academic.structure.approve_correction` → controlled change → audit (previous config, new config, requester, approver, time, reason). Uses the ApprovalRequest framework (a D-60 item).
6. **Academic levels and curriculum (§10.3.2).**
   - `academic_levels` per school, chosen from the platform list (ECE, KG, Primary, JSS, SSS, Alternative, TVET, plus additions).
   - Each level has: a structure (link), a grading model type (numeric or descriptive; the engines come in Prompt 20), a subject list (Prompt 17), curriculum versions, and placeholders for promotion rules and graduation requirements (Prompt 22).
   - `curriculum_versions` (name, effective year, subjects with core/optional status) apply only to future years and never relabel past results.
   - AfroLandTech starter templates are offered as suggestions and are never applied automatically. Clearly label "No national curriculum is built in".
7. **Cross-module reference contract (§9.11.6).** An `AcademicCalendar` service API that modules use: periods for a year and level, exam for a semester, node lookup. An arch test forbids fixed identifiers such as `'semester_1'` or `period_1` constants in modules.
8. **Setup checklist integration.** Tick "Academic year & structure" when it is configured.
9. **UI.** A guided structure builder with a step form, preview tree, and examples of the School A, School B and term-based models. Plain language throughout.

## 5. Required Claude Code agents
academic-rules-specialist (lead), laravel-backend-engineer, livewire-frontend-engineer, ux-accessibility-designer, code-reviewer.

## 6. Required skills
academic-calculations, laravel-module-development, mysql-schema-migrations, blade-livewire-tailwind, ux-accessibility, pest-testing.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/SchoolConfig/**`, `app/Modules/AcademicCalendar/**`, migrations (tenant), the structure builder UI, the `AcademicCalendar` API, ADR 0014 (structure model), and `docs/modules/academic-structure.md`.

## 9. Database changes
Tenant: `school_settings` (extend), `academic_years`, `academic_levels`, `academic_structures`, `structure_levels`, `structure_nodes`, `final_examinations`, `curriculum_versions`, `curriculum_subjects`, `structure_correction_requests`.

## 10. Security requirements
- Configuration needs school admin permissions.
- Corrections are maker-checker and audited.
- The users and roles UI respects segregated permissions.

## 11. Tenant isolation requirements
All records are tenant-only. Isolation tests on structure endpoints and Livewire actions.

## 12. Automated tests
- Each §9.11.1 example is modelled.
- An exam is not a period.
- Year 2027/28 changes don't alter 2026/27.
- The lock triggers on first referencing record (simulate with a test-only model).
- Locked edit rejected; correction workflow records before/after, requester ≠ approver.
- A curriculum change applies to the future only.
- Arch test against fixed period identifiers.
- Levels can mix numeric and descriptive types.

## 13. Manual verification
A school admin with limited experience configures "Semester → Period 1–6 + 2 final exams" using the builder in under 10 minutes. Record the observation.

## 14. Acceptance criteria
- AC1: Structures are fully configurable (labels, depth, counts) per year and level. Final exams are separate.
- AC2: Versioning per year; locking; maker-checker correction with full audit.
- AC3: Levels and curriculum versions per §10.3.2; no hardcoded national curriculum.
- AC4: The `AcademicCalendar` API is the only way modules access structure (arch test).

## 15. Dependencies on previous prompts
12 Passed (may run in parallel with 14).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module doc, ADR 0014, a school-admin quick guide "Set up your academic year", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
