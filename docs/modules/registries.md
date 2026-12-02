# Registries and governance assignments (Prompt 10)

Module `app/Modules/Registry`. Decisions and design: ADR 0013. Requirements: GEO-01, GEO-02, GEO-03, GEO-06, GOV-01 (and AUZ-04 scope data, LID-03 prefix helper).

> The registry is **AfroLandTech-maintained**. The official Liberian county and education-district lists have not yet been compared with it (EV-05). Do not present it as an official list.

## Codes (§8.5)

| Level | Code | Example | Limit |
|---|---|---|---|
| County | 2 digits, platform sequence in registration order | `06` | 99 counties |
| District | county code + 3-digit sequence within the county | `06001` | **99 per county (D-52 hard limit)** |
| School | district code + 3-digit sequence within the district | `06001001` | 999 per district |

- Codes are generated automatically. Nobody types them, and they never change, even after deactivation.
- Warnings start at 90 counties, 90 districts in a county and 900 schools in a district (`alt.registry.warn_at`, environment `ALT_REGISTRY_WARN_*`).
- Deactivating a record closes it to new registrations. It keeps its code, and the counter never moves back.

## Loading counties (EV-05)

Counties get codes in the order of the file. AfroLandTech must supply the order.

```bash
make artisan cmd="registries:import-counties path/to/counties.csv --dry-run"   # shows the codes, imports nothing
make artisan cmd="registries:import-counties path/to/counties.csv"
```

The file is UTF-8 CSV with a `name` header and an optional `expected_code` column. With `expected_code`, the import fails completely if any generated code differs (for example, if Bong would not get `06`). `database/seeders/data/counties.example.csv` is an **example only**, in alphabetical order, and is refused outside local and testing.

## Screens (platform domain)

| Screen | Route | Permission / feature |
|---|---|---|
| Counties (list, filter, add) | `platform.registry.counties` | `registry.manage` / `platform.geography` |
| County (districts, add district, rename, deactivate) | `platform.registry.county` | same |
| Districts (list, filter) | `platform.registry.districts` | same |
| District (current and registered schools, register school, rename, deactivate) | `platform.registry.district` | same |
| Schools (search, filter by county and current district) | `platform.registry.schools` | same |
| School (codes, Student ID prefix, district history, change district, rename, deactivate) | `platform.registry.school` | same |
| Registry history (audit) | `platform.registry.history` | same |
| Governance assignments (record, end, vacancies) | `platform.governance.assignments` | `governance.users_manage` / `governance.assignments` |

No baseline role template holds `registry.manage`. It is granted to a person individually (§16.1). The Platform Super Administrator template holds `governance.users_manage`.

## Redistricting (D-39)

On a school's page, "Change the administrative district" asks for a new district, an effective date, a reason and a supporting reference. The old assignment ends the day before, and the new one starts on that date. The school code, its registration district and issued Student IDs never change. Reports, governance scope, the directory and the map use the district **as of their date** (`CurrentDistrict::currentDistrictOn()`, `CurrentDistrict::asOf()`).

- A rename changes only the name.
- A merge or split: create the new district(s), reassign each school with a dated assignment, then deactivate the old district(s). No code is edited or reused. Deactivating a district that still has schools or officers shows a warning listing them.
- A change with a future date cannot be cancelled before it takes effect. Correct it with a further change after that date (Q-118).
- Moving a school ends any acting Principal assignment for it the day before the move.

## Governance assignments (§8.6.4)

- Roles: Principal (school), District Education Officer (district), County Education Officer (county), Ministry-level (national).
- Each assignment has dates (the end date is inclusive), the assigning AfroLandTech user and a reason.
- Ministry-level assignments need the written authorization reference (D-70, EV-06).
- Acting scope always has an end date and is given only to the next-level officer, who must hold their own post for the whole acting period. Ending that post ends the acting scope too.
- An assignment that has not started yet is cancelled by ending it on the day before it starts. It never grants scope.
- Reassigning ends the old assignment and starts a new one. Nothing is edited or deleted, and history is kept in `governance_assignment_history` and the audit log.
- Vacant districts and counties are listed on the screen and flagged daily by `registries:flag-vacancies`.
- Scope (`GeoScope::for($user)`) is read from these records on every request, so changes apply immediately.

## For developers

- Write registry data only through `RegistryService` and `GovernanceAssignments`. Both authorise (platform domain, permission, feature write) and audit. Console callers use `RegistryActor::console('<command>')`.
- A governance repository extends `GeoScopedRepository` and maps `district`/`county` to the as-of-date assignment (`CurrentDistrict::asOf($date)`), never to the code prefix. Example: `Registry\Governance\ScopedSchools`.
- Student ID prefix: `StudentIdPrefix::fromSchoolCode($schoolCodeAtIssue)`.
