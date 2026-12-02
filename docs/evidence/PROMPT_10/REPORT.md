# Prompt 10 — County, district and school registries, permanent codes and governance assignments — Final Report

**Status:** Passed with recorded deferrals.
- EV-05: the official county order and lists are not yet supplied; the safe interim behaviour is built.
- EV-06 / D-70: production Ministry accounts are gated in Prompt 34.
- The manual §13 check by a person is still open (P10-F9).

## Branch, PR and commits

- Branch: `prompt/10-geographic-registries`, from `main` at 7112a82.
- Commits:
  - 53aa5e8: implementation and review fixes.
  - 19c8b83: tests.
  - A docs and evidence commit.
- PR: #11 (https://github.com/Michaelsuah/sms2.0/pull/11).

## Current state found at start

- Prompt 09 was merged (PR #10, 7112a82). Prompt 07 had Passed, so the dependency was met.
- No Registry module existed.
- `GeoScope` read the fail-closed `NoGeoAssignments` stub.
- `tenants.school_code` was a nullable column with no foreign key.
- `registry.manage` and `governance.users_manage` already existed. Their features, `platform.geography` and `governance.assignments`, were In development.
- Tests ran inside transactions, and the audit log is append-only. The 50-process concurrency test therefore needed its own database.
- An unrelated untracked `docs/evidence/PROMPT_16/` was in the working tree. It is not committed.

## Requirements addressed

Details: `requirement-verification.md`.

- **Done:** GEO-01, GEO-02, GEO-03 (the registry part; consumers in 14/33/34), GEO-06, GOV-01.
- **Partial, with named owners:**
  - AUZ-04: real scope data now; map queries 14, governance queries 34.
  - LID-03: prefix helper now; the generator in 16.
  - RPT-05 / D-70: the reference field and validation now; gating in 34.
- **Gated-EV:** EV-05 (public district statistics) and EV-06 (production Ministry accounts). Safe interim behaviour is built for both.

## What was built

Module `app/Modules/Registry`, ADR 0013.

- **Codes:**
  - `Codes/CodeAllocator.php`: per-parent counter rows locked `FOR UPDATE` inside the transaction. A counter row is inserted only when missing.
  - `Codes/CodeLimits.php`: the limits are fixed at 99 counties, 99 districts per county and 999 schools per district.
  - Warning thresholds are configurable in `alt.registry.warn_at`.
  - `Codes/StudentIdPrefix.php`: CC-DD-SSSS.
- **Writers:** `Actions/RegistryService.php` is the only writer of the registries.
  - It registers counties, districts and schools, with codes generated and never typed.
  - It renames, deactivates and reactivates, always audited with a reason.
  - It records redistricting. A district deactivation warns when schools or officers are still attached.
- **Supporting classes:**
  - `RegistryAuthority`: platform domain + permission + feature write. Console actors are limited to an allow-listed, running command.
  - `RegistryActor`, `CurrentDistrict`: the as-of-date resolver and the `asOf()` subquery.
- **Models:**
  - `PermanentCode`: no change to the code, sequence or parent, and no delete.
  - A prefix guard on districts and schools.
  - Append-only district assignments and assignment history.
  - The counter never moves backwards.
- **Assignments:**
  - `Assignments/GovernanceAssignments.php`:
    - assign, end, reassign;
    - acting scope requires an end date and the next-level officer for the whole period;
    - dependent acting scope ends with the covering assignment and when the school moves district;
    - Ministry authorization reference;
    - cancel before start;
    - history and audit.
  - `Assignments/RegistryGeoAssignments.php`: the real `GeoAssignmentSource`. The stub is deleted.
  - `Assignments/VacancyDetector.php`.
- **Governance repository:** `Governance/ScopedSchools.php`, the first real `GeoScopedRepository`. It scopes by the as-of-date district and builds its own scope.
- **Console:**
  - `registries:import-counties`: file order, `expected_code` check, `--dry-run`, example file refused outside local/testing.
  - `registries:flag-vacancies`: daily (`routes/console.php`).
- **Screens:**
  - Under `/platform/registry`: counties, county, districts, district, schools, school, history.
  - `/platform/governance/assignments`.
  - Views use `resources/views/registry/**` and the `x-alt` components. Every screen carries the EV-05 label.
- **Catalog:** feature catalog version 3. `platform.geography` and `governance.assignments` are in Pilot.
- **Example file:** `database/seeders/data/counties.example.csv`, with the EV-05 warning header and the example marker.

## Database changes

- **Central:** one migration, `2026_12_02_000001_create_registry_tables.php`, creating:
  - `countries` (Liberia seeded as the country reference);
  - `counties`, `districts`, `schools`;
  - `code_counters` (platform counter seeded);
  - `school_district_assignments`;
  - `governance_assignments`, `governance_assignment_history`.
  - CHECK constraints guard code format, sequences and limits, statuses, acting end dates, the single target per level and the Ministry reference.
- **Tenant:** none.

## Tests

Commands: `make test` and `make scan`, 2 December 2026. All green.

| Suite | Result |
|---|---|
| Pest | 989 passed, 0 failed, coverage gate passed |
| Isolation | 91 passed |
| Playwright + axe | 51 passed |
| Hook fixtures | 152 passed |
| Pint, PHPStan | clean |
| Gitleaks, Trivy (fs, config, image), composer/npm audit | 0 findings |

**Prompt 10 tests (83):**
- Acceptance: 42 (AC1 11 + concurrency 2, AC2 5, AC3 6, AC4 10, AC5 8).
- Feature: 22.
- Unit: 11.
- Arch: 2.
- Isolation: 6.

**Concurrency evidence:** `test-output/concurrency/`. 50 parallel processes produced exactly 01001001–01001050 for schools and 01001–01050 for districts, all unique.

**Isolation:** 6 new tests, A vs B at each level with real registry data. The whole group is 91, all passing.

## Acceptance criteria

All criteria pass. Details: `ACCEPTANCE_CHECKLIST.md`.

| Criterion | Result | Evidence |
|---|---|---|
| AC1: codes per §8.5, permanent, unique, concurrency-safe | PASS | `Ac1CodesGeneratedPermanentUniqueTest`, `Ac1ConcurrencyTest`, `StudentIdPrefixTest`, concurrency output |
| AC2: 99-district hard limit with near-limit warnings | PASS | `Ac2DistrictLimitTest` |
| AC3: redistricting by dated assignment with full history | PASS | `Ac3RedistrictingHistoryTest` |
| AC4: governance assignments feed server-side scope | PASS | `Ac4GovernanceAssignmentsTest`, `ReviewFixesTest`, `RegistryGeoScopeIsolationTest` |
| AC5: the county list is not invented; the import is marked EV-05 | PASS | `Ac5CountyListNotInventedTest` |

## Reviews

- Code review (`docs/reviews/prompt-10-code-review.md`): **Approve with changes**, no blocking findings.
- Security review (`docs/reviews/prompt-10-security-review.md`): **Approve with changes**, no blocking findings.
- All "should fix" findings are fixed and tested, and the nits are fixed or recorded: `REVIEW_RESOLUTION.md`.
- No separate architecture review was run. ADR 0013 records every [IMPL-REC], and no confirmed decision changed.

## External gates honoured

- **EV-05:**
  - No county list is seeded.
  - The import keeps the order AfroLandTech specifies and can verify `expected_code`.
  - The example file is marked and refused outside local/testing.
  - The screens say "AfroLandTech-maintained registry".
- **EV-06 / D-70:** Ministry assignments require the written authorization reference. Demonstration-data gating is in Prompt 34.

## ADRs written

ADR 0013, geographic registries, permanent codes, redistricting and governance assignments ([IMPL-REC] items).

## Deviations, open issues and questions for AfroLandTech

- **Questions:**
  - Q-115: the official county order and lists (EV-05).
  - Q-116: who may hold acting scope.
  - Q-117: several holders of one post.
  - Q-118: back-dated redistricting.
  - Q-119: no role template holds `registry.manage`.
- **Safe defaults applied:** Q-022 (refuse at the limit, configurable warning threshold, gaps never reused) and Q-024 (D-52 governs).
- **Edited tests outside Prompt 10:**
  - Prompt 08 AC1: the released list now also includes the two Prompt 10 entries, under the D9-1 rule. It is still exact.
  - Arch allow-list: +8 central tables, each justified.
  - Permission matrix: +8 routes.
- **Not in this prompt:**
  - The `tenants.school_code` foreign key and the onboarding profile, including categories and levels (P10-F1, Prompt 12).
  - Notification of warnings and vacancies (P10-F2, Prompt 18).
  - Database immutability triggers (P10-F10, Prompt 38).
- **Existing test quirk:** `tests/Arch/ViewsAndComponentsTest.php` errors when run on its own, but passes in the full suite (P10-F11).
- **Test-file wording:** the command guard blocks the literal drop-database SQL even in a test file. The concurrency test uses Laravel's schema builder methods instead, and the guard is unchanged (N10-8).
- **Existing development databases:**
  1. Run `make migrate` and `features:sync`.
  2. Set both registry entries to Pilot on the catalog screen.
- **Manual §13 check:** for a person, `MANUAL_CHECK.md`.

## Next prompt readiness

Yes:
- Prompt 11 (backup and monitoring baseline) does not depend on this work.
- Prompts 12, 14, 16 and 34 can build on the registry, `CurrentDistrict::asOf()`, `ScopedSchools` and `StudentIdPrefix`.
