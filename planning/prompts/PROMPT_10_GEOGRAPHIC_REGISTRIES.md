# PROMPT 10 — County, district and school registries, permanent codes and governance assignments

## 1. Purpose
Implement the central geographic registries with AfroLandTech's permanent hierarchical numeric codes (D-39, D-52), the dated current-district assignment, and governance assignment records (§8.6.4). Governance scope, onboarding, the map, Student IDs and reporting all depend on these.

## 2. Architecture sections to review
§8.5 (complete), §8.6, §8.6.4, §8.6.5, §8.8.5 (country reference), §10.2.2 B and the D-52 paragraph, §16.4, §22 (platform-standard registries), §26.2 (official lists, EV-05), §33.6 (Student ID and 100th-district tests).

## 3. Implementation objectives
- Codes are strings that are generated automatically, unique and permanent.
- Each parent has its own sequence, incremented inside a locked transaction.
- A county can have at most 99 districts.
- Redistricting is recorded as dated assignments with history.
- Officer assignments carry effective dates, and acting scope always has an end date.

## 4. Detailed tasks
1. **Countries.** A `countries` table, seeded with Liberia (§8.8.5).
2. **Counties.**
   - `counties`: id, country_id, code CHAR(2) UNIQUE, name, status (active, inactive for new registrations), audit timestamps.
   - The code is assigned from a platform-level counter in registration order. The initial county list is loaded **in the order AfroLandTech specifies**, so that for example 06 = Bong County.
   - Provide `database/seeders/data/counties.example.csv`, clearly marked as needing AfroLandTech confirmation (EV-05). Never present this list as official.
   - Import command: `registries:import-counties {file}`, which preserves file order.
3. **Districts.**
   - `districts`: code CHAR(5) UNIQUE = county code + 3-digit sequence from a per-county counter.
   - Refuse sequence ≥ 100 (D-52). Warn when a county reaches 90 districts.
   - Warn as any parent approaches its limit (§8.5): 99 counties, 99 districts per county, 999 schools per district. Refuse a county code beyond 99 and a school sequence beyond 999.
   - Name is editable through an audited action; the code never changes.
4. **Schools registry.**
   - `schools`: code CHAR(8) UNIQUE = district code + 3-digit sequence from a per-district counter (max 999).
   - `registration_district_id` is immutable (the code prefix).
   - Status fields used by later prompts.
5. **Counters.**
   - `code_counters` (scope_type, scope_id, next_value), incremented with `SELECT … FOR UPDATE` in a transaction.
   - Counters never move backwards and are never derived from counts.
   - Deactivated records keep their codes.
6. **Validation.**
   - Reject a missing or inactive parent, or a prefix mismatch.
   - Administrators never type codes.
   - Only platform administrators with `registry.manage` can create, edit or deactivate. Every action is audited.
7. **Redistricting (D-39).**
   - `school_district_assignments`: school_id, district_id, effective_from, effective_to, changed_by, reason, supporting_reference.
   - A `currentDistrictOn($date)` resolver. Reports, scope and the directory use the assignment as of their date.
   - District rename changes only the name. Merges and splits create new district records and reassign schools by dated assignment.
8. **Governance assignments (§8.6.4, GOV-01).**
   - `governance_assignments`: central user, role (Principal of school, DEO of district, County Education Officer of county, Ministry), target, effective_from, effective_to, assigned_by, reason, `is_acting` (must have effective_to), authorization_reference (required for Ministry-level roles; D-70 is enforced fully in Prompt 34, but the field and validation exist now).
   - Vacancy detection: districts with no active DEO are flagged to AfroLandTech.
   - Feed `GeoScope` (Prompt 07) from active assignments. Scope changes take effect immediately.
9. **Search and listing.** Platform UI for counties, districts and schools: lists, filters and an audited edit history.
10. **Student ID derivation helper (prepared now, used in Prompt 16).**
    - `StudentIdPrefix::fromSchoolCode('06001001') → '06-01-0001'`
    - CC = first 2 digits.
    - DD = district sequence (last 3 of the district code) as 2 digits; assert ≤ 99.
    - SSSS = last 3 digits of the school code, left-padded to 4.

## 5. Required Claude Code agents
database-architect (lead), laravel-backend-engineer, identity-access-specialist (scope wiring), code-reviewer.

## 6. Required skills
mysql-schema-migrations, auth-mfa-authorization, pest-testing.

## 7. Required external tools
MySQL row locking, Pest (parallel processes for concurrency tests).

## 8. Expected files and deliverables
`app/Modules/Registry/**`, migrations, the import command, the example CSV with an EV-05 warning header, the governance assignment service, the platform UI, and `docs/modules/registries.md`.

## 9. Database changes
Central: `countries`, `counties`, `districts`, `schools`, `code_counters`, `school_district_assignments`, `governance_assignments`, `governance_assignment_history`.

## 10. Security requirements
- Platform-only edits.
- Every change is audited.
- Codes are immutable at application and DB level (no update path; an optional DB trigger is documented in the ADR).
- Ministry assignments require an authorization reference field.

## 11. Tenant isolation requirements
These are central records. Schools only view their own profile through Prompt 12. The geo-scope filter tests from Prompt 07 are extended with real registry data.

## 12. Automated tests
- Concurrency: 50 parallel school creations in one district produce 50 unique sequential codes. The same applies to districts (§33.6).
- The 100th district in a county is refused (§33.6, D-52). The 100th county and the 1000th school in a district are refused, and the near-limit warnings fire.
- Leading zeros are preserved ("06", "06001", "06001001").
- Prefix mismatch is rejected.
- Deactivation keeps the code, and the counter never moves backwards.
- Redistricting history: a report dated before the change resolves the old district.
- Acting assignments require an end date.
- Student ID prefix derivation: 06001001 → 06-01-0001; 04002001 → 04-02-0001.

## 13. Manual verification
Import the example counties in a given order and check that the codes follow that order.

## 14. Acceptance criteria
- AC1: Codes generated per §8.5 rules, permanent, unique, and concurrency-safe.
- AC2: 99-district hard limit enforced, with a warning near the limit.
- AC3: Redistricting by dated assignment with full history.
- AC4: Governance assignments with dates, reasons, acting end dates and vacancy flags feed server-side scope.
- AC5: The official county list is not invented; the import is marked EV-05.

## 15. Dependencies on previous prompts
07 Passed (scope framework). May run in parallel with 09.

## 16. Conditions before proceeding
None. Real county order arrives later from AfroLandTech.

## 17. Documentation updates
Registry module doc, open-questions entry for EV-05, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the concurrency test evidence.
