# PROMPT 17 — Classes, subjects, timetable, Class Sponsors and base staff records (Phase 1 exit)

## 1. Purpose
Complete the base school record set: base staff records (HR), classes (with graduating flags), subjects, class-subject assignments, enrollment, timetable, and Class Sponsor and Assistant Sponsor assignments with their access model. Then pass the Phase 1 exit gate.

## 2. Architecture sections to review
§10.1 (Teacher & Staff Management), §10.2 (Enrollment Management), §10.3, §10.3.1 (complete), §10.10 (staff profile, employee number, employment types, teaching assignments), §16.1 (Class Sponsor and Assistant Sponsor), §16.2 (assignment scope), §21 (dependencies), §27 Phase 1 (HR base, Class Sponsor assignment, exit criterion), §29.B (base set includes HR staff records).

## 3. Implementation objectives
- Staff exist with server-generated employee numbers.
- Classes and subjects are configured per year and level.
- Teachers are assigned to class-subjects.
- Students are enrolled.
- A clash-checked timetable exists.
- Every class has exactly one primary sponsor per year, plus optional assistants whose permissions are granted individually.
- Sponsor and assignment scopes feed the authorization framework.

## 4. Detailed tasks
1. **Staff (HR base, §10.10 rows 1, 2 and 4; qualifications, contracts and employment history follow in Prompt 25 per §27 Phase 3).**
   - Staff profile, photo, contacts, emergency contact.
   - Employee number: school-configured pattern, server-generated from a counter, never reused.
   - Employment type: full-time, part-time, volunteer, government-paid.
   - Positions, departments, start and end dates.
   - Link a staff record to a tenant user account.
   - The rest of HR comes in Prompt 25. Mark those fields "coming in Prompt 25" for developers only.
2. **Classes.** Class levels mapped to academic levels (Prompt 15); sections (e.g. Grade 10A) per academic year; capacity; `is_graduating` flag (e.g. K-II, Grade 12) for Prompt 22.
3. **Subjects.** A subject catalog per school with codes and the level applicability. Core/optional status lives in curriculum versions (Prompt 15) and promotion rules (Prompt 22), not on the subject itself.
4. **Class-subject assignments.** Class × subject × teacher × academic year, with effective dates. These are the source of the class-subject **assignment scope** (Prompt 07 evaluator).
5. **Enrollment.** Student × class section × academic year, with status. Over-age learners are never blocked. Placement reasons are recorded for re-entry.
6. **Timetable.** Weekly periods (school-defined time slots), class × subject × teacher × room × slot. Clash detection for teacher, room and class. Views for class, teacher and student. Workload count feed for Prompt 25.
7. **Class Sponsors (§10.3.1).**
   - `class_sponsor_assignments`: class section, academic year, staff (must hold a teaching role), type (primary or assistant), effective_from/to, assigned_by, reason.
   - **Exactly one active primary per class per year**, enforced by a unique partial constraint or a transactional check.
   - A teacher may sponsor more than one class if the school allows it (school setting).
   - Mid-year change ends the current assignment and starts a new one with history.
   - Classes without an active primary sponsor are flagged on the admin dashboard.
   - Assistant permissions: individually granted view, compile, print and download for each of the three report types (`assistant_sponsor_grants` from Prompt 07). Defaults are none.
   - Sponsorship grants **no** grade entry or edit rights for subjects the sponsor doesn't teach.
8. **Scope evaluators.** Wire the class-subject and sponsor evaluators (Prompt 07) to these tables. Add authorization matrix rows for the grade-sheet routes as stubs. The routes come in Prompt 21, but the policy tests can start now using policy-level tests.
9. **Audit.** Every assignment change is audited. Sponsor report actions are audited later (Prompt 21).
10. **Phase 1 exit scenario test.** Onboard a test pilot school (Prompt 12). No real school is onboarded before the §33.6 must-pass list is green (Prompt 41). verify its location (Prompt 14), configure the structure (Prompt 15), add staff, classes, subjects, assignments and sponsors, and register learners with correct IDs (Prompt 16). Write `docs/evidence/PHASE_1_EXIT.md` and have chief-architect sign off.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), academic-rules-specialist, identity-access-specialist (scope wiring), livewire-frontend-engineer, qa-automation-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, auth-mfa-authorization, mysql-schema-migrations, blade-livewire-tailwind, pest-testing, playwright-browser-testing.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/Staff/**`, `app/Modules/Classes/**`, `app/Modules/Subjects/**`, `app/Modules/Enrollment/**`, `app/Modules/Timetable/**`, `app/Modules/ClassSponsors/**`, UIs, tests, module docs, and `docs/evidence/PHASE_1_EXIT.md`.

## 9. Database changes
Tenant: `staff`, `staff_positions`, `departments`, `employee_number_counters`, `class_levels`, `class_sections`, `subjects`, `class_subject_assignments`, `enrollments`, `timetable_slots`, `timetable_entries`, `rooms`, `class_sponsor_assignments`, `assistant_sponsor_grants` (used).

## 10. Security requirements
- Only school admins assign sponsors and teachers.
- Assistant grants default to none.
- Every change is audited.
- Staff personal data is restricted to HR and admin roles.

## 11. Tenant isolation requirements
All records are tenant-only. Isolation tests on every new route and Livewire action. Scope evaluators never accept IDs from another tenant.

## 12. Automated tests
- Exactly-one-primary-sponsor under concurrency.
- Mid-year change history.
- Unsponsored class flag.
- Assistant has no rights until granted, then exactly the granted actions.
- Sponsor has no edit rights on other teachers' subjects.
- Timetable clash detection.
- Employee number uniqueness under concurrency.
- Enrollment never blocked by age.
- Isolation.
- The Phase 1 exit E2E scenario (Playwright).

## 13. Manual verification
A school admin assigns a sponsor and an assistant, grants the assistant "view Periodic", and confirms in the UI that the assistant sees only that.

## 14. Acceptance criteria
- AC1: The base school record set is complete and always active (D-49).
- AC2: Sponsor model exactly per §10.3.1, with the assignment + permission rule enforced server-side.
- AC3: The timetable works with clash detection.
- AC4: **§27 Phase 1 exit:** a pilot school can be onboarded, located, configured and register learners with correct IDs. Evidence is recorded and signed off.

## 15. Dependencies on previous prompts
12–16 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, a school admin quick guide "Classes, subjects & sponsors", CHANGELOG, and the register (tag `phase-1`).

## 18. Final report requirements
Protocol section D, plus the Phase 1 gate verdict.
