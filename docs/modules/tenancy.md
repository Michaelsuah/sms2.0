# Tenancy module (`app/Modules/Tenancy`)

Database-per-school tenancy (D-11, §9). Design and reasons: ADR 0008. Accounts and operations:
`docs/runbooks/tenancy-database-accounts.md`.

## How a school's data is reached

```
authenticated request ──► ResolveTenant ("tenant" middleware)
                            │  school = user's membership (HasTenantMembership), never request input
                            │  session bound to that school
                            ▼
                         TenantDatabaseResolver
                            │  re-reads tenants + tenant_databases (central)
                            │  status gate for the purpose (§9.10.1)
                            │  sets the "tenant" connection to the school's host/db/own user, purges, reconnects
                            ▼
                         TenantContext (bound as CurrentTenant)
                            │  audit, files, idempotency, TenantCache read the school from here
                            ▼
                         TenantModel queries on that school's database only
```

With no school resolved, the `tenant` connection has no host, database or credentials, so it cannot reach anything.

## What to use when

| You are writing | Use | Isolation test to add |
|---|---|---|
| A school route or Livewire page | `->middleware('tenant')` (or `tenant:subscription` for subscription screens). It runs before route model binding, and Livewire re-applies it to `/livewire/update` (persistent middleware) | A user of A cannot read/write B's record by ID (`tests/Isolation/RequestIsolationTest.php` pattern) |
| A queued job on school data | `implements TenantAwareJob`, `use TenantAware`; dispatch with `->forCurrentTenant()` or `->forTenant($t)`; carry record IDs only | Job for A never queries B; job without a school fails |
| A scheduled task per school | `app(ForEachTenant::class)->run('task-name', fn (Tenant $t) => …)` | — (each school runs in its own context) |
| A school cache entry | `app(TenantCache::class)` | Same key in A and B holds separate values |
| A school file | `FileStore` (Prompt 04) inside the school's context | A's signed link fails when B is resolved |
| A read of another school | Only the four `CrossTenantService` cases through `CrossTenantGateway::read()`, declared tables/columns only | Service reads only declared fields; audited in platform and school |
| Support access by AfroLandTech staff | `PlatformContext::actAsSupportForTenant()` (permission from Prompt 07, reason, time limit) | Audited in both logs; expires |

Never: `DB::connection()` with a computed name, a raw `USE`, a school picked from request input, or a second
school opened inside a school context (refused and logged as `security.cross_tenant_denied`).

## Registry

| Table | Content |
|---|---|
| `tenants` | `id` (internal tenant_id, never shown), `key` (permanent), `school_code` (Prompt 10/12), `status`, `plan_ref` |
| `tenant_databases` | host, port, database, username, encrypted password, status, schema version, provisioning step, last error |
| `tenant_status_history` | Append-only status changes with reason and actor |

Statuses: Active, Cancellation Requested, Suspended, Archived, Pending Deletion, Deleted (§9.10.7). Allowed
transitions are in `TenantStatus::allowedNext()`; `ChangeTenantStatus` records history and audit.

## Commands

| Command | Purpose |
|---|---|
| `tenants:provision {key} [--queue]` | Provision (idempotent, resumable). Registers unknown keys in local/testing only |
| `tenants:migrate [--tenant=] [--batch=] [--authorization=]` | Run tenant migrations on schools behind the code; resumable; production needs an authorization record |
| `tenants:list` | Status, database, host, schema version. No credentials |

## Tests

`make isolation` runs `tests/Isolation/` (group `isolation`), which CI runs as its own step. Acceptance tests:
`tests/Acceptance/Prompt05/`. Feature tests: `tests/Feature/Tenancy/`.

## Not yet built (owned by later prompts)

- Host-based school resolution for public websites and the document portal (Prompt 33).
- The `platform.support-access` permission and the support console (Prompts 07, 12).
- Readable fields of the four cross-tenant services (Prompts 16, 26, 28, 34/37); until then each reads nothing.
- Timed offboarding lifecycle, archive and deletion (Prompt 13); alerting on provisioning failures and cross-tenant
  denials (Prompts 38/39); production account set-up and deployment record format (Prompt 43).
