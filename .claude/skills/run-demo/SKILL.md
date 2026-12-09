---
name: run-demo
description: "Start the LOCAL AfroLandTech SMS 2.0 development app and print demo sign-in accounts (platform, governance and school) with their current two-step login codes. Use when the user asks to run/start/demo the app, wants demo or test logins, or needs fresh MFA codes. Local development only."
---

# run-demo

Starts the local development stack and gives the user working demo accounts. **Local only**: never run this against
staging or production, and never copy the demo password anywhere outside local development (governance rule 7).

Arguments (optional): `codes` = only print fresh two-step codes; `reset` = rebuild the local central database first.

## Steps

Run everything from the repository root. `D` below is `docker compose -f compose.yaml -f compose.dev.yaml`.

1. **Codes only** (`codes` argument, or the stack is already up and the user only wants new codes):
   `docker compose -f compose.yaml -f compose.dev.yaml exec -T app php artisan demo:accounts --codes`, show the table, stop.

2. **Start the stack**: check `make ps`. If `web` and `app` are not running/healthy, run `make up` (timeout 10 min).
   If it says local secrets are missing, tell the user to run `make init` themselves (it writes secret files; do not
   read or print them).

3. **Bring the databases up to date** (each command is idempotent):
   ```
   $D exec -T app php artisan migrate --force
   $D exec -T app php artisan db:seed --force          # catalogs, features, demo schools demo1–demo3 (local only)
   $D exec -T app php artisan tenants:migrate
   $D exec -T app php artisan authorization:sync --tenants
   ```
   If `migrate` fails with "table already exists" (a migration that half-ran earlier: MySQL DDL cannot roll back), or
   the user passed `reset`: **ask the user first**, because it deletes all local central data, then run
   `$D exec -T app php artisan migrate:fresh --seed --force` after confirming the guard from `make fresh-dev`
   (APP_ENV local, host `mysql`, database `alt_central`). Never do this without a yes in this conversation.

4. **Create or refresh the demo accounts**: `$D exec -T app php artisan demo:accounts`
   (`app/Modules/Identity/Console/DemoAccountsCommand.php`). It refuses to run outside the local `alt_central`
   database. It is safe to re-run: it resets the demo passwords and keeps the authenticators. It also releases, through
   the audited catalog path, any feature the local database still holds as In development while the code catalog
   releases it (a database created before that prompt); it never takes a feature back (but a feature deliberately set back to In development locally is released again).
   Centrally activated modules
   (for example Admissions) still need activation for the school under Platform → School features.

5. **Report to the user** (as a markdown table, not the raw artisan output):
   - App: http://localhost:8080 — sign-in pages `/platform/login`, `/governance/login`, `/school/login`
     (the school page also asks for the 8-digit school code). Mailpit (outgoing email): http://localhost:8025.
   - Each account: area, login (email or username), **password** (`demo only passphrase`, on every row), school code,
     role, and the 6-digit code shown.
   - Two-step codes last 30 seconds and each works once per account; for a new one re-run this skill with `codes`,
     or add the "Authenticator key" to an authenticator app. Teachers and registrars have no MFA (optional, §18.5).
   - The operator holds the onboarding approver role, so maker-checker (D-60) can be shown with superadmin + operator.

## Accounts created

Password for every account: `demo only passphrase`.

| Area | Login | Role(s) |
|---|---|---|
| Platform | superadmin@demo.test | platform_super_administrator + demo_all_platform_permissions (local demo role) |
| Platform | operator@demo.test | platform_operator + demo_onboarding_approver (local demo role) |
| Platform | billing@demo.test | finance_billing_officer |
| Governance | county.officer@demo.test | county_education_officer, assigned to "Demo County" |
| Governance | deo@demo.test | district_education_officer, assigned to "Demo District" |
| School demo1 | admin, principal, bursar, registrar, teacher | the matching school role templates |
| School demo2 | admin, registrar | school_administrator (shows tenant isolation); registrar (Prompt 16: a learner who already exists at demo1) |

## Rules

- No demo account is created by `db:seed`: the "no default account" rule for real installations still holds.
- Do not stop the stack at the end unless asked (`make down` keeps data).
- If a step fails, show the error and stop; never report the app as running when a step failed.
