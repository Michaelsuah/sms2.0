# Prompt 10 — requirement verification (/verify-requirements 10)

Requirements from `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md` assigned to Prompt 10, and those Prompt 10 contributes to. The traceability rows are updated in `docs/traceability/TRACEABILITY_MATRIX.md`.

**Placeholder scan** (`TODO|FIXME|placeholder|NotImplemented|XXX|markTestSkipped|->skip(|->todo(`) over `app/Modules/Registry`, `routes/registry.php`, `resources/views/registry`, the Prompt 10 tests and fixtures, and the migration. The only matches are the `placeholder="All …"` attribute of select fields, the visible "choose one" text. No stub, TODO or skipped test.

| ID | § | Requirement (short) | Status | Code | Tests |
|---|---|---|---|---|---|
| GEO-01 | 8.5, 22, 33.6 | 2/5/8-digit string codes, platform-generated, unique, per-parent locked counters never derived from counts, permanent, never reused, prefix-consistent; missing/inactive parent rejected; counties loaded in AfroLandTech's order; platform admins only; audited; labelled AfroLandTech-maintained (EV-05) | **Done** | `Actions/RegistryService.php`, `Codes/CodeAllocator.php`, `Models/*` (PermanentCode, prefix guard), migration CHECKs, `Console/ImportCountiesCommand.php` | AC1 (11), AC1 concurrency (2), AC5 (8) |
| GEO-02 | 8.5, D-52 | 99-district hard limit; 99 counties, 999 schools per district; warnings near each limit; 100th district refused | **Done** | `Codes/CodeLimits.php`, `RegistryService::limitWarnings` | AC2 (5) |
| GEO-03 | 8.5, D-39 | Permanent code; current district as a dated assignment with history; scope, reports, directory and map use the assignment as of their date; issued Student IDs never change; rename = name only; merge/split by new districts + reassignment | **Done** for the registry. The consumers are built later: directory (33), map (14), reports (34). Each uses `CurrentDistrict::asOf()` (P10-F4) | `RegistryService::reassign`, `Actions/CurrentDistrict.php`, `Governance/ScopedSchools.php` | AC3 (6), isolation |
| GEO-06 | 7.2, 8.8.5, 28 | Country reference on counties | **Done** | `countries`, `counties.country_id`, `Models/Country.php` | AC1 "country reference" |
| GOV-01 | 8.4.1, 8.6.4, 16.4, 22.1, D-02 | Assignment records (Principal/DEO/County/Ministry) with from/to, assigning user and reason; reassignment ends the old one and starts a new one, history kept; unfilled posts flagged; acting scope for the next level with a mandatory end date | **Done.** Flags are delivered to people with the Notification Engine (Prompt 18, P10-F2). Creating governance user accounts is Prompt 06/12 | `Assignments/GovernanceAssignments.php`, `Assignments/VacancyDetector.php`, `Console/FlagVacanciesCommand.php`, `Livewire/GovernanceAssignmentsPage.php` | AC4 (10), ReviewFixes (14), isolation (6) |
| AUZ-04 | 8.6.4, 16.4 | Geographic scope as a mandatory server-side filter | **Partial** (owner 07/14/34). Real assignment data since Prompt 10 (`RegistryGeoAssignments`), and the first real repository (`ScopedSchools`). Map queries come in 14 and governance queries in 34 | `Assignments/RegistryGeoAssignments.php`, `Governance/ScopedSchools.php` | AC4, `tests/Isolation/RegistryGeoScopeIsolationTest.php`, `tests/Arch/GovernanceGeoScopeTest.php` |
| LID-03 | 10.2.2 B, D-52 | Student ID CC-DD-SSSS-YY-NNNN | **Partial** (owner 16). Prefix helper `StudentIdPrefix` and the §33.6 derivation tests | `Codes/StudentIdPrefix.php` | `tests/Unit/Registry/StudentIdPrefixTest.php` (11) |
| RPT-05 / D-70 | 8.6.1 | Ministry accounts only with a written authorization reference | **Partial** (owner 34, EV-06). The reference is required for Ministry assignments (service + CHECK). Demonstration-data gating is in 34 (P10-F3) | `GovernanceAssignments::assign` | AC4 D-70, ReviewFixes |

## External gates

- **EV-05** (official county and district lists): safe interim behaviour built.
  - No list is seeded.
  - The import keeps the order AfroLandTech specifies and can verify expected codes.
  - The example file is marked and refused outside local/testing.
  - Every screen says "AfroLandTech-maintained registry".
  - Question Q-115 asks AfroLandTech for the order.
- **EV-06 / D-70:** the reference field and its validation exist. Production Ministry accounts stay gated (Prompt 34).

## Questions raised

Q-115 to Q-119 (`docs/decisions/open-questions.md`).
