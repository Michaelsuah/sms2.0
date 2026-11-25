# PROMPT 16 — Learner Identity Service, Student IDs, students, guardians, admissions

## 1. Purpose
Implement permanent learner identity across the network. That covers the central Learner Identity Service (ALT-YEAR-NNNNNNNN), the school-specific Student ID (CC-DD-SSSS-YY-NNNN), duplicate detection without auto-merge, maker-checker corrections and merges, student and guardian management with configurable custom fields, the student lifecycle, and the admissions foundation.

## 2. Architecture sections to review
§10.2, §10.2.1, §10.2.2 A–G (all), §10.2.3, §8.5 (code derivation), §9.2.1 (registry contents; Learner Identity is one of the four cross-tenant services), §14.4.2 (IDs assigned only by the server), §16.1.1 (Learner Identity Reviewer), §18.5 (maker-checker), §12.6 (duplicate review notifications), §26.2 (national identifiers, EV-07), D-08, D-52, §33.6 (concurrency and no-auto-merge tests).

## 3. Implementation objectives
- Learner IDs are generated only centrally, from one never-resetting sequence in a locked transaction, and are never reused.
- Student IDs are derived from the codes at issue time, with a per-school-and-year concurrency-safe sequence that is never reused.
- Similar names or dates of birth never trigger a match or merge.
- Students and guardians are managed with custom fields and lifecycle statuses.

## 4. Detailed tasks
1. **Central Learner Identity Registry.**
   - `learners`: learner_id CHAR(17) UNIQUE `ALT-YYYY-NNNNNNNN`, join year, legal name, known name variations (separate table), date of birth, sex (optional), status (active, merged-into, retired), merged_into, audit.
   - `learner_registrations`: tenant reference, School Student ID, admission and departure dates.
   - `learner_external_ids`: issuing authority, number, verification method.
   - **Never** store grades, attendance, finance, health, welfare or discipline data here.
   - Sequence: a single row in `code_counters` scoped `learner_network`, `SELECT … FOR UPDATE`. YEAR is informational; the 8-digit number is unique network-wide.
2. **Learner Identity Service (cross-tenant service #2).**
   - `match(fields)` accepts names and variations, DOB, sex, previous school and Student ID, guardian name and phone, an existing Learner ID, and external identifiers.
   - It returns "no likely match" or a short list with **masked minimal details** (initials, birth year, previous school name). It never returns another school's records.
   - `assignOrReuse(...)` reuses an ID only on positive verification (the Learner ID was presented, a transfer reference, or a verifiable document, confirmed by the registrar). Otherwise it creates a new ID.
   - Unconfirmed possible duplicates are flagged to `identity_review_queue` and identity reviewers are notified.
   - Rate-limited, audited, tenant-scoped per call.
3. **Corrections and merges (G).**
   - Permission `learner_identity.manage` (platform), requested by a school, with evidence, a reason and a second approver (maker-checker).
   - A merge keeps one surviving ID and marks the other "merged into"; the old ID is never reused.
   - Re-link registrations and history references. Store the original and corrected values.
   - An **unmerge** procedure works from the recorded history.
   - School academic records never move between DBs.
4. **School-specific Student ID.**
   - The `StudentIdGenerator` uses the Prompt 10 prefix helper with the school's codes **at issue time**.
   - YY is the admission year; store the full year too.
   - NNNN comes from the tenant `student_id_sequences` per admission year, under a row lock. Width is configurable per school (default 4) for **new IDs only**; CC, DD and SSSS are never widened.
   - Assigned only on the server (never offline). Never reused after the student leaves. Unaffected by later redistricting.
5. **Student Management (base set).**
   - Core relational fields (names, DOB, sex, photo via FileStore, guardians, class or enrollment links once Prompt 17 lands, IDs).
   - Custom fields (§10.2.1): `custom_field_definitions` (scope student/applicant, type, validation, required, order, options) and `custom_field_values` (typed storage), tenant-scoped. Shown in forms according to the school configuration.
   - Previous school references (F): name, code, previous Student ID, previous class, dates, documents.
   - External identifiers (E): optional, never required for registration (EV-07).
6. **Guardians.** Guardian records and many-to-many links with relationship and primary contact. Portal access is enabled later (Prompt 29). Store phone numbers in E.164 with Liberian validation.
7. **Lifecycle (§10.2.3).**
   - Statuses: Applicant, Registered, Enrolled (per year), Promoted, Repeating, Vacation School, Graduated, Transferred Out/In, Withdrawn (reason, date; read-only, not deleted), Re-enrolled, Alumni.
   - Re-entry rule: the same Learner ID; the same school keeps the original Student ID; a different school issues a new one.
   - Over-age learners are never blocked; over-age is a reporting attribute only.
8. **Admissions foundation (centrally activated).**
   - Applicant records with custom fields, a review workflow (received, under review, offered, accepted, rejected), and an offer letter placeholder (the document type comes in Prompt 27).
   - An accepted offer creates a registration through the identity flow.
   - The website Admissions integration comes in Prompt 33.
9. **Registration UI.** Registrar flow: enter details → call match → show masked candidates → registrar confirms "same learner" (with the verification method recorded) or "new learner" → IDs assigned. Clear, plain-language copy that explains why similar names are not enough.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), database-architect (sequences), multi-tenancy-specialist (cross-tenant service), security-engineer (mandatory), livewire-frontend-engineer, code-reviewer.

## 6. Required skills
mysql-schema-migrations, tenancy-isolation, laravel-security, data-privacy, laravel-module-development, pest-testing.

## 7. Required external tools
MySQL locking, Pest (parallel concurrency), Playwright.

## 8. Expected files and deliverables
`app/Modules/LearnerIdentity/**` (central), `app/Modules/Students/**`, `app/Modules/Guardians/**`, `app/Modules/Admissions/**`, the identity review UI (platform), registrar UI, `docs/modules/learner-identity.md`, and `docs/privacy/learner-identity.md`.

## 9. Database changes
Central: `learners`, `learner_name_variations`, `learner_registrations`, `learner_external_ids`, `identity_review_queue`, `identity_merge_events` (append-only), `identity_corrections`. Tenant: `students`, `student_identifiers`, `student_id_sequences` (used), `guardians`, `student_guardians`, `previous_school_references`, `custom_field_definitions`, `custom_field_values`, `student_status_history`, `applicants`, `applicant_reviews`.

## 10. Security requirements
- The registry holds the minimum data.
- Match responses are masked.
- No browsing or searching of other schools' learners.
- Merges are maker-checker with unmerge.
- Photos are restricted (minors).
- Every service call is audited and rate-limited.

## 11. Tenant isolation requirements
- The Learner Identity Service reads only the registry (central) plus the calling tenant.
- Tests: school B can't obtain school A's student fields via match, and only masked fields are returned.
- Student records are tenant-only.

## 12. Automated tests
- Concurrency: 100 parallel registrations across 3 tenants → unique Learner IDs and per-school Student IDs, with no gaps or duplicates where required (§33.6).
- Format tests, including leading zeros: school 06001001 admitted 2026 → `06-01-0001-26-0001`.
- Width change applies to new IDs only.
- Similar name or DOB never auto-merges (§33.6).
- Positive verification reuses the ID.
- Merge/unmerge round trip.
- Maker-checker enforcement.
- Lifecycle transitions, including withdrawal read-only and re-entry rules.
- Custom fields validate.
- Isolation tests.

## 13. Manual verification
A registrar registers a learner who already exists at another demo school (presenting a Learner ID) and a new learner with a similar name. Confirm the outcomes.

## 14. Acceptance criteria
- AC1: Learner IDs are central, sequential, locked, never reused (D-08, D-52).
- AC2: Student IDs derived per D-52 at issue time, concurrency-safe, never reused, width rule respected.
- AC3: Duplicate detection never auto-merges; maker-checker merges with unmerge.
- AC4: Students, guardians, custom fields, lifecycle and admissions foundation work.
- AC5: Isolation and privacy tests pass. Security review passed.

## 15. Dependencies on previous prompts
10, 12, 15 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, privacy note, a registrar quick guide, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the concurrency test evidence.
