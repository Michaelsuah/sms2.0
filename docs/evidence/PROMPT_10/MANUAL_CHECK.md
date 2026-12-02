# Prompt 10 §13 — manual verification (for a person)

"Import the example counties in a given order and check that the codes follow that order."

Status: **not yet performed by a person** (follow-up P10-F9). Claude Code did not create accounts or import counties in the development database. The same flow is automated in `tests/Acceptance/Prompt10/Ac5CountyListNotInventedTest.php`:
- "importing the example keeps the file order and the codes follow it";
- "the order AfroLandTech specifies produces the intended codes (06 = Bong when Bong is sixth)".

## Steps (development stack, `make up`)

1. Run `make migrate`, then `make artisan cmd="features:sync"`. On an existing database, set **Global Registries & Codes** and **Governance Assignments** to **Pilot** on the feature catalog screen.
2. Dry run first; nothing is imported:
   `make artisan cmd="registries:import-counties database/seeders/data/counties.example.csv --dry-run"`
   The table should list 01 Bomi, 02 Bong, 03 Gbarpolu … 15 Sinoe, in file order. The EV-05 warning should be printed.
3. Import: `make artisan cmd="registries:import-counties database/seeders/data/counties.example.csv"`. The example file is accepted only in local and testing.
4. Create a platform account (`php artisan identity:create-user`) and give it a role holding `registry.manage` and `governance.users_manage` (granted individually). Sign in at `/platform/login`.
5. Open **Counties**. The codes should follow the file order. Every screen should show "AfroLandTech-maintained registry … (EV-05)".
6. Optional checks:
   - Open a county and add a district (code = county code + 001), then register a school on the district page (code = district code + 001).
   - On the school page, change the district with a date. Check the history and that the code did not change.
7. Check the order rule with your own file. Write a CSV with the header `name,expected_code` and six counties, Bong sixth with `expected_code` 06. Run it with `--dry-run` on a fresh database. Then change Bong's expected code to 05 and confirm that nothing is imported.
8. Record the result here and in the register: date, name, and screenshots if useful.

The real county order and list must come from AfroLandTech (EV-05, Q-115). The example file is not an official list.
