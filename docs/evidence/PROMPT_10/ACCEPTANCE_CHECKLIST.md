# Prompt 10 — acceptance checklist

Each acceptance criterion with its tests and evidence. Test output: `test-output/`. `MANIFEST.md` lists the commit, the date and the SHA-256 of each file.

Commands:
- `make test`: hook fixtures, Gitleaks, Pint, PHPStan, Pest with coverage gate, isolation group, Playwright + axe.
- `make scan`: Gitleaks, Trivy (filesystem, config, image), composer audit, npm audit.

Run of 2 December 2026, all green:
- Pest: 989 tests, 0 failures.
- Isolation: 91 tests.
- Playwright: 51 tests.
- Hook fixtures: 152.
- Coverage gate: passed.
- Scans: 0 findings.

| Criterion | Status | Tests | Evidence |
|---|---|---|---|
| **AC1** Codes generated per §8.5 rules, permanent, unique and concurrency-safe | PASS | `tests/Acceptance/Prompt10/Ac1CodesGeneratedPermanentUniqueTest.php` (11 tests); `tests/Acceptance/Prompt10/Ac1ConcurrencyTest.php` (2); `tests/Unit/Registry/StudentIdPrefixTest.php` (11) | `test-output/pest/junit.xml`; `test-output/concurrency/concurrency-schools.txt` and `concurrency-districts.txt` |
| **AC2** 99-district hard limit enforced, with a warning near the limit | PASS | `tests/Acceptance/Prompt10/Ac2DistrictLimitTest.php` (5 tests) | `test-output/pest/junit.xml` |
| **AC3** Redistricting by dated assignment with full history | PASS | `tests/Acceptance/Prompt10/Ac3RedistrictingHistoryTest.php` (6 tests) | `test-output/pest/junit.xml` |
| **AC4** Governance assignments with dates, reasons, acting end dates and vacancy flags feed server-side scope | PASS | `tests/Acceptance/Prompt10/Ac4GovernanceAssignmentsTest.php` (10 tests); `tests/Isolation/RegistryGeoScopeIsolationTest.php` (6); `tests/Feature/Registry/ReviewFixesTest.php` (14) | `test-output/pest/junit.xml`, `test-output/pest/isolation-junit.xml` |
| **AC5** The official county list is not invented; the import is marked EV-05 | PASS | `tests/Acceptance/Prompt10/Ac5CountyListNotInventedTest.php` (8 tests) | `test-output/pest/junit.xml`; `database/seeders/data/counties.example.csv` header |

What each test file proves:
- **AC1, codes:** leading zeros ("06", "06001", "06001001"); a sequence per parent; prefixes; the country reference; no update or delete path; deactivation keeps the code; the counter never goes back; sequences are not derived from counts; missing or inactive parents refused; prefix mismatch refused by the model guard and the CHECK constraints; unique constraint; only `registry.manage` platform administrators; nobody types a code; audit.
- **AC1, concurrency:** 50 separate processes register schools in one district, then 50 create districts in one county. The codes are exactly 001–050 in each case.
- **AC1, Student ID prefix:** CC-DD-SSSS derivation.
- **AC2:** the 100th district is refused and warnings appear from the 90th, with log and audit entries; the 100th county and the 1000th school are refused with warnings; the threshold is configurable; the county page shows the warning.
- **AC3:**
  - registration creates the first dated assignment;
  - redistricting keeps the code and the Student ID prefix, and a date before the change resolves the old district;
  - governance scope follows the as-of-date assignment;
  - history is append-only;
  - a rename changes only the name;
  - a merge creates a new district and old codes are never reused.
- **AC4:**
  - the real source is bound;
  - assignments record dates, assigner, reason, history and audit;
  - scope works for every level;
  - reassignment takes effect immediately;
  - acting scope needs an end date (service, value object, CHECK) and goes only to the next-level officer for the whole period;
  - Ministry assignments need the D-70 reference;
  - only governance accounts hold assignments, and only `governance.users_manage` assigns;
  - assignments are never edited or deleted;
  - vacancy flags appear on the screen and from the command.
- **AC4, isolation:** officers of area A never see area B, and the reverse, at all three levels; ended and absent assignments see nothing; school users are refused; the tables exist only in the central database.
- **AC5:**
  - no county is seeded;
  - the example file carries the EV-05 header and marker;
  - the import keeps file order;
  - 06 = Bong when Bong is sixth;
  - an `expected_code` mismatch imports nothing;
  - dry run and duplicate handling work;
  - the example file is refused in production;
  - every screen is labelled "AfroLandTech-maintained".

## Prompt §12 automated tests

| Test asked for | Where |
|---|---|
| 50 parallel school creations → 50 unique sequential codes; the same for districts (§33.6) | `Ac1ConcurrencyTest` (separate processes, own test database) |
| 100th district refused (§33.6, D-52); 100th county and 1000th school refused; near-limit warnings | `Ac2DistrictLimitTest` |
| Leading zeros preserved | AC1 "leading zeros are preserved" |
| Prefix mismatch rejected | AC1 "a prefix mismatch is rejected on every insert path" |
| Deactivation keeps the code; counter never moves backwards | AC1 "deactivation keeps the code…" |
| Redistricting history: a report dated before the change resolves the old district | AC3 "redistricting keeps the code…" and "governance scope follows the assignment as of the date" |
| Acting assignments require an end date | AC4 "acting scope requires an end date" |
| Student ID prefix: 06001001 → 06-01-0001; 04002001 → 04-02-0001 | `tests/Unit/Registry/StudentIdPrefixTest.php` |

## Other tests

- **Screens:** `tests/Feature/Registry/RegistryScreensTest.php` (8 tests).
  - add county, district and school;
  - refusals;
  - rename, reassign, history;
  - assignments and vacancies;
  - 403 without permission;
  - 403 for governance and school users;
  - 404 for unknown codes.
- **Permission matrix:** 8 new routes in `tests/Authorization/matrix.php`, every role.
- **Prompt 07 AC2:** governance users get 403 on every platform route. It now includes the registry routes.
- **Arch tests:**
  - `RegistryConsoleActorTest`;
  - `GovernanceGeoScopeTest`, which now includes `Registry\Governance\ScopedSchools`;
  - `CentralTableAllowListTest`, with the 8 central tables justified.

## Manual verification (§13)

Not yet done by a person: see `MANUAL_CHECK.md` (P10-F9). The same flow is automated in AC5.

## Reviews

- Code review: `docs/reviews/prompt-10-code-review.md`.
- Security review: `docs/reviews/prompt-10-security-review.md`.

Both were "Approve with changes", with no blocking findings. Every finding is resolved or recorded in `REVIEW_RESOLUTION.md`.
