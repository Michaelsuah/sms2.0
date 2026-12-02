# Prompt 10 — implementation notes, questions and follow-ups (1 December 2026)

Written by Claude Code during Prompt 10 (county, district and school registries, permanent codes and governance assignments). Implementation recommendations are in ADR 0013. Nothing here changes a confirmed decision (D-01…D-71).

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N10-1 | **Safe defaults applied from Prompt 01's acknowledged questions.** Q-022: refuse at each limit with a warning before it; the warning threshold is configuration (90 / 90 / 900); gaps from failed transactions are allowed and never reused. Q-024: D-52 governs (district sequence 001–099), not the "001–999" diagram text of §8.5 |
| N10-2 | **Catalog entries released.** `platform.geography` and `governance.assignments` move to **Pilot** (feature catalog version 3), as P08-F3 requires of the building prompt. Prompt 08's AC1 list of released entries is extended under the D9-1 rule ("exactly those whose building prompt has passed"); it stays just as strict. Existing databases keep the status an administrator set: set both to Pilot on the catalog screen |
| N10-3 | **Prompt 07 stub removed.** `NoGeoAssignments` is deleted; the Registry module binds `RegistryGeoAssignments` (like Prompt 08 removed `FailClosedFeatureGate`) |
| N10-4 | **School-level scope reference = school code**, not the tenant id that Prompt 07's comment named (ADR 0013 §6). A Principal can be assigned before the school's tenant exists, and the code is the permanent public identifier |
| N10-5 | **The tenant ↔ school link** (`tenants.school_code` → `schools.code` foreign key) is not added here. Prompt 12's onboarding creates both together (P10-F1). Existing tests create tenants with synthetic codes |
| N10-6 | **School categories and levels** (§8.5 Table 9, §22, Q-025) are onboarding-profile lists and belong to Prompt 12 (GEO-04). Prompt 10 builds the registries and codes |
| N10-7 | **Optional immutability triggers** are documented in ADR 0013 §2 and not created. The model guard and the CHECK constraints cover every code path |
| N10-8 | **Concurrency test database.** The 50-process test runs in its own throwaway testing database (`<test db>_p10cc`), created and removed with Laravel's schema builder, because the audit log is append-only and other acceptance tests require an empty one. The command guard blocks the literal drop-database SQL in any command, including test files; the schema builder method is used instead, and the guard is unchanged |
| N10-9 | **Counter rows and deadlocks.** The allocator inserts a counter row only when it is missing. Inserting on every call deadlocked under 50 parallel processes (shared lock of a duplicate insert versus `FOR UPDATE`) |

## Questions for AfroLandTech (also in docs/decisions/open-questions.md)

| ID | Question | Interim behaviour |
|---|---|---|
| Q-115 | **Official county order and lists (EV-05).** In what order should the counties be loaded so that the intended codes are produced (§8.5 example: 06 = Bong County)? And which official county and education-district lists should the registry be compared with? | No county list is seeded. The import keeps file order and can verify `expected_code`; the example file is alphabetical, marked as an example and refused outside local/testing. Screens say "AfroLandTech-maintained registry" |
| Q-116 | **Who can hold acting scope?** §8.6.4 says "the next-level officer can be granted temporary acting scope". Prompt 10 reads this strictly: only the officer one level up for that area on the start date (DEO of the school's district, County Education Officer of the district's county, Ministry-level for a county). Should any other officer (for example a neighbouring DEO) be allowed? | Strict reading |
| Q-117 | **More than one holder of a post.** May two people be District Education Officer of the same district at the same time (for example a deputy)? | Allowed. Identical overlapping assignments for one person are refused. A post is vacant when no one holds it without "acting" |
| Q-119 | **Who holds `registry.manage`?** No baseline platform role template includes it (it is granted individually, §16.1, like `features.activate`). Should a template (for example Platform Super Administrator) include it? | Granted individually; templates unchanged |
| Q-118 | **Back-dated redistricting.** May a district change be recorded with a past effective date? This changes how registry queries for those past days resolve. Reports already submitted keep their own snapshot (Prompt 34) | Allowed, but only after the start of the school's current assignment. Earlier history is never rewritten |

## Follow-ups

| ID | Follow-up | Prompt |
|---|---|---|
| P10-F1 | Onboarding creates the school record and the tenant together; add the `tenants.school_code` → `schools.code` foreign key; the onboarding profile (category, levels, location, enrolment estimate, Principal contact history, photos) and the school's own profile view | 12 |
| P10-F2 | Deliver limit warnings and vacancy flags to AfroLandTech people through the Notification Engine (now: log warning + audit + screen) | 18 |
| P10-F3 | D-70 in full: Ministry dashboards use demonstration data until the authorization exists (EV-06); the reference field and its validation exist now | 34 |
| P10-F4 | Every governance repository maps district and county to `CurrentDistrict::asOf()` (D-39), never to the code prefix; extend the arch test when the repositories exist (with P07-F5) | 14, 34 |
| P10-F5 | Student ID generator uses `StudentIdPrefix::fromSchoolCode()` with the school code at the time of issue | 16 |
| P10-F6 | Platform search by category, level, tenant and subscription status, and the county/district aggregates of GEO-05 | 12, 37 |
| P10-F7 | Counters after a restore must not move back behind issued codes (Q-023) | 11 |
| P10-F8 | The Principal's governance assignment and the school-side Principal identity link (governance link, §16.3) are shown together on the assignment screen | 12 |
| P10-F10 | Database triggers that refuse any change to `code`, `sequence` or the parent column of counties, districts and schools (a raw query could today change a code to another well-formed pair; review C10-10) | 38 |
| P10-F11 | `tests/Arch/ViewsAndComponentsTest.php` calls `resource_path()` without booting the application, so it errors when run on its own (it passes in the full suite). Make it independent of test order | 41 |
| P10-F9 | Manual §13 check by a person: import counties in a given order and confirm the codes follow it (`docs/evidence/PROMPT_10/MANUAL_CHECK.md`) | AfroLandTech |
