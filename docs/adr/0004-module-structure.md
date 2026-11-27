# ADR 0004 — Module structure, base models and connections

- Status: Accepted
- Approved by: chief-architect, 26 November 2026 (review: docs/reviews/prompt-04-architecture-review.md)
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 26 November 2026 (Prompt 04, task 1)
- **Architecture:** §6 (design principles), §9.1, §9.2, §9.2.1 (data placement), §24 "Maintainability" and "Scalability", §29.A.6
- **Requirements:** TEN-01 (schema split, central part), AUD-01 (foundation placement), PLT-04 (configuration ownership: `config/alt.php` holds platform-standard values only)
- **Numbering note:** Prompt 04 names this ADR `0003-module-structure` and the set "0003–0006". ADR 0003 was already used by Prompt 03 (quality gates), so the Prompt 04 ADRs are **0004–0007**. Nothing else changes.

## Context

§24 asks for a modular structure "so a module can be modified without destabilizing unrelated ones", and §9 for an application that is tenant-scoped from day one. The document does not fix a code layout. Prompt 04 proposes one; this ADR records it.

## Decisions

| # | Choice | Reason |
|---|---|---|
| 1 | **Modular monolith.** One Laravel application. Each module lives in `app/Modules/<Module>/` with the sub-folders `Models, Actions, Http, Livewire, Policies, Jobs, Events, Listeners, Data, Support` (created as the module needs them). Code shared by every module lives in `app/Support/<Area>/` | One deployable unit fits the single KVM 4 host (D-05) while keeping module boundaries visible. Folder names follow Laravel conventions |
| 2 | **Module service providers are registered from `config('alt.modules')`**, never by auto-discovery. Each extends `App\Support\Modules\ModuleServiceProvider` and names a kebab-case `moduleKey()` (used for storage paths, audit actions and the Prompt 08 feature catalog). `ModuleRegistry` refuses a class that does not extend the base | The list of loaded modules is explicit and reviewable. Feature activation (Prompt 08) decides what a school can use; registration only decides what code exists |
| 3 | **Two base models.** `App\Support\Database\CentralModel` (connection `central`) and `App\Support\Database\TenantModel` (connection `tenant`). Both use ULID keys. `setConnection()` refuses any other connection name | The database of a record is decided by its class, so a school record cannot be written to the central DB by passing a connection name (rule 10-tenancy). Enforced by `tests/Arch/ModuleModelsTest.php` (every concrete model in `app/Modules` and `app/Support` extends one of the two). `App\Models\User` is the single exception until Prompt 06 redesigns identities across the four domains |
| 4 | **Connections renamed:** the default connection is `central` (fixed in `config/database.php`, not read from `DB_CONNECTION`). A second connection, `tenant`, has `database => null` and `url => null` until the Tenant Database Resolver (Prompt 05) sets the current school's database | A stale `DB_CONNECTION=mysql` in an old local environment file can no longer select a connection that does not exist. The tenant connection fails instead of falling back to the central database. `config/queue.php` batching and failed-job tables also use `central` |
| 5 | **Migrations by database:** `database/migrations/central/` (loaded by `FoundationServiceProvider`, run by `php artisan migrate`) and `database/migrations/tenant/` (never loaded by default; Prompt 05 runs them on each school database). The Laravel default `users`, `cache` and `jobs` migrations moved to `central/` | Central and tenant migrations run separately (TEN-01 acceptance). Prompt 06 redesigns `users` |
| 6 | **Shared table helpers** (`AuditEventsTable`, `IdempotencyTable`, `FileObjectsTable`) create the same table in the central and tenant migrations | The central and school copies cannot drift |
| 7 | **`config/alt.php`** holds platform-standard values only: supported currencies and their default precision, rounding, signed-URL lifetime, idempotency lifetime, audit retention gate, log redaction keys, sensitive-column patterns, export filters, suppression threshold placeholder (5, "suppress 1–4", D-59, Prompt 34), SMS segment sizes (160/70). **Never prices, fees, exchange rates or provider terms** (D-32, D-34, EV-11). A test checks that no price, fee or rate value appears in it | §22/§22.1 split between platform-standard and school-configurable items; governance rule 5 |
| 8 | **`App\Support\Tenancy\CurrentTenant`** is the one interface through which foundations learn the current school. Until Prompt 05 the bound implementation, `NoResolvedTenant`, always answers "no school" | School-only paths (school audit events, school files, school idempotency keys) fail closed until the resolver exists, instead of guessing |

## Consequences

- New modules start by copying the folder layout and adding their provider to `config('alt.modules')`.
- The Prompt 02 agent and skill data refer to `app/Modules/<Module>/`; P02-F7 can now be closed by regenerating them.
- Prompt 05 must: bind the resolver to `CurrentTenant`, set the `tenant` connection's database per school, run `database/migrations/tenant/` on each school database, and add isolation tests for the school audit, file and idempotency tables.
