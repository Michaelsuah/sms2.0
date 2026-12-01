# Prompt 16 — Requirement verification

- **Prompt:** 16 — Learner Identity Service, Student IDs, students, guardians, admissions
- **Date:** 2026-11-26
- **Branch / commit:** `prompt/02-claude-code-framework` @ `32b168c`
- **Verifier:** requirements-traceability-analyst (`/verify-requirements 16`)
- **Authority:** Architecture v1.4 (§10.2, §10.2.1, §10.2.2 A–G, §10.2.3, §8.5, §12.6, §18.5, D-08, D-52, D-60); catalogue `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`

## Method

1. Loaded every row of `planning/requirements-analysis/requirements_data.py` (248 rows) with `python3 -I`, splitting the `prompt` field on `/`. **10 rows** include prompt 16: 8 where 16 is the sole or primary prompt (STU-01..04, LID-01..04) and 2 shared rows (SEC-06, NOT-03). Cross-checked against `REQUIREMENTS_CATALOGUE.md` lines 79, 84–87, 89–92, 122: identical.
2. Searched `app/`, `database/`, `routes/`, `resources/`, `config/` and `tests/` (case-insensitive) for `learner`, `student`, `guardian`, `admission`, `applicant`, `LearnerIdentity`, `student_id`, `ALT-`, `maker-checker`, `custom field`. **Result: zero matches in any file.**
3. Searched the same directories for `TODO`, `FIXME`, `placeholder`, `NotImplemented`. Only matches are framework config (`config/logging.php` `replace_placeholders`); none relate to Prompt 16.
4. Codebase state: `app/Modules/` contains only `.gitkeep`; `database/migrations/central/` and `database/migrations/tenant/` contain only `.gitkeep`; the only migrations are the Laravel defaults (users, cache, jobs); `routes/web.php` has no Prompt 16 routes.
5. Test run in Docker (test stack):
   `docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test --filter='Learner|Student|Guardian|Admission|Applicant'`
   Output: `INFO  No tests found.` No Prompt 16 tests exist, so no test can be cited as passing.
6. EV check: `planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`. Only EV-07 (national learner identifiers, §26.2 row 7, §10.2.2 E) touches Prompt 16, and it has **no gate** ("Gate: None"; interim: manual recording only). No Prompt 16 row is therefore Gated-EV.

## Traceability table

| ID | § | Short requirement | Status | Evidence |
|---|---|---|---|---|
| STU-01 | 10, 10.2, 29.A.3, 29.B | Student core record + Parent/Guardian management (many-to-many, relationship, contacts); always-active base set | Not started | none (no model, migration, route or test) |
| STU-02 | 10.2.3, 10.4.13 | Student lifecycle Applicant→…→Alumni; withdrawn read-only; re-entry ID rules; over-age never blocks | Not started | none |
| STU-03 | 10.2.1, 22, 21 | Configurable form fields: relational core + tenant custom-field definitions/typed values, no per-school columns | Not started | none |
| STU-04 | 10.2, 10.2.3, 21, 29.A.3 | Applicant & Admissions (centrally activated): intake, review, offer/reject; accepted offer → registration via LIS; admission letter (website feed is Prompt 33) | Not started | none (Prompt 16 share; Prompt 33 share also not started) |
| LID-01 | 10.2.2 A, D-08, D-52 | Central Learner ID `ALT-YEAR-NNNNNNNN`, single never-resetting locked sequence, never reused; read-only in school DBs; minimal registry | Not started | none |
| LID-02 | 10.2.2 C | Duplicate detection on matching fields only, masked results, reuse only on positive verification, never auto-merge | Not started | none |
| LID-03 | 10.2.2 B, D-52, 8.5 | School Student ID `CC-DD-SSSS-YY-NNNN` derived at issue time, per school+year sequence, concurrency-safe, width rule | Not started | none |
| LID-04 | 10.2.2 D–G | Transfers keep Learner ID; manual external IDs (EV-07, ungated); previous-school refs; maker-checker merge/correction with unmerge | Not started | none (EV-07 interim: external IDs optional, manual only) |
| SEC-06 | 18.5, D-60 | Maker-checker list; Prompt 16 share = identity merge/correction | Not started | none (no maker-checker framework exists; Prompt 07 not started) |
| NOT-03 | 12.6 | v1.3 notification additions; Prompt 16 share = learner-identity duplicate review request notification | Not started | none (Notification Engine, Prompt 18, not started) |

## Counts by status

| Status | Count |
|---|---|
| Done | 0 |
| Partial | 0 |
| Not started | 10 |
| Gated-EV | 0 |
| **Total** | **10** |

## Blocking gaps

1. **No Prompt 16 implementation exists.** Zero code, migrations, routes, views or tests for learners, students, guardians, admissions or the Learner Identity Service (all 10 rows).
2. **Upstream prompts not done.** Prompt 16 §15 requires Prompts 10, 12 and 15 Passed; the execution register shows all three (and their foundations 03–09, 11) as Not started. In particular:
   - TEN-* (Prompt 05): no tenant resolver or central/tenant migration split, so LID-01 (CDB registry) and STU-* (SDB records) have nowhere to live and no isolation test is possible.
   - GEO-01..03 (Prompt 10): no county/district/school codes, so LID-03 Student ID derivation cannot be implemented or tested.
   - AUZ/permissions (Prompt 07) and FEA-* (Prompt 08): no permission model ('manage learner identity', identity reviewer) and no feature activation for STU-04 Admissions.
   - ACS-01 (Prompt 15): no academic-year structure for enrolment/lifecycle per year (STU-02).
   - Audit log / foundation (Prompt 04): required for maker-checker (SEC-06) and the LID-04 correction audit.
3. **Shared rows depend on later prompts.** NOT-03's Prompt 16 event needs the Notification Engine (Prompt 18); STU-04's website Admissions feed belongs to Prompt 33. Even after Prompt 16 these rows stay Partial until their owning prompts close.
4. **No acceptance tests.** None of the required tests exist: Learner ID concurrency/format (33.6), never-auto-merge (33.6), Student ID derivation (`06001001→06-01-0001-YY-`, `04002001→04-02-0001-YY-`), parallel issue, width change, redistricting invariance, merge/unmerge, lifecycle transitions, custom-field no-new-column, tenant isolation. A filtered Pest run in Docker returned "No tests found".
5. **AC1–AC5 of `planning/prompts/PROMPT_16_LEARNER_IDENTITY_STUDENTS.md` §14 all unmet**, including the mandatory security review (critical component: identity + PII of minors).

No placeholders, stubs or TODOs were found that could be mistaken for completion.

## Conclusion

Prompt 16 cannot be closed: 0 of 10 rows are Done (all Not started, none EV-gated), no Prompt 16 tests exist, and prerequisite Prompts 10, 12 and 15 (and their foundations) are themselves Not started. The register status "Not started" is confirmed against the code.
