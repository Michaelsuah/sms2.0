# ADR 0008 — Database-per-school tenancy: in-house resolver, accounts, provisioning, context

- Status: Proposed (awaiting chief-architect approval; see docs/reviews/prompt-05-architecture-review.md)
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71). D-11 (database-per-school) is the product decision it implements.
- **Date:** 27 November 2026 (Prompt 05, task 1)
- **Architecture:** §9.1–§9.9, §9.10.1, §9.10.7, §18.1, §18.4, §21, §23, §33.1, §33.6
- **Requirements:** TEN-01, TEN-02, TEN-03, TEN-04, TEN-05, TEN-06, TEN-07, TEN-10, TEN-11, IR-01, OFF-01 (status part), AUZ-05 (groundwork), AUD-01 (school audit per tenant), FS-01, SUB-08 (status gate)
- **Numbering note:** Prompt 05 names this ADR `0007-tenancy`. ADR 0007 was already used by Prompt 04 (exports, publication, errors), as recorded in ADR 0004's numbering note, so this is **0008**.

## 1. Package or in-house resolver

Prompt 05 asks for an evaluation of a thin in-house resolver against a package (for example stancl/tenancy v4 in multi-database mode), against seven requirements.

| Requirement | In-house | stancl/tenancy v4 (multi-database) |
|---|---|---|
| Central registry with our §9.10.7 statuses | Our `tenants` / `tenant_databases` tables, status enum from §9.10.7 | Own `tenants`/`domains` tables and data column; statuses would be layered on top |
| Per-tenant credentials (IR-01) | Each school has its own MySQL user, stored encrypted in the registry; the connection has no fallback credentials | Supported through a custom database manager / "permission controlled" MySQL manager; the default template connection reuses the central credentials, which is the fallback we must avoid |
| Per-request resolution | From the authenticated user's membership only (`ResolveTenant`) | Domain, subdomain, path or request-data identification; user-membership identification would be custom |
| Queue context | `TenantAware` + `WithTenantContext`: fail closed without a school | Queue bootstrapper; jobs dispatched without a tenant run in the central context instead of failing |
| Cache and file prefixing | `TenantCache` (`t:{tenant_id}:`) and the Prompt 04 `FileStore` tenant path | Cache tagging / prefix and filesystem suffixing bootstrappers; would duplicate the Prompt 04 FileStore |
| No shared operational tables | Enforced by `CentralModel`/`TenantModel` (ADR 0004) | Same idea, plus package tables |
| Explicit cross-tenant services | Code-level allow-list of exactly four, `CrossTenantGateway` | `tenancy()->runForMultiple()` lets any code iterate tenants; we would need our own guard on top |

**Decision (recommendation): in-house resolver.** The package's defaults (central-context fallback for jobs, shared template credentials, open `runForMultiple`) conflict with three fail-closed requirements, and its Prompt 04 overlaps (files, audit) would have to be switched off. The in-house code is small (one resolver, one context, one middleware, one job middleware) and is covered by the isolation suite. No new dependency.

## 2. Decisions

| # | Choice | Reason |
|---|---|---|
| 1 | **Registry**: `tenants` (ULID `id` = internal tenant_id, never rendered; permanent technical `key`; `school_code` reference for Prompts 10/12; `status`; `plan_ref`), `tenant_databases` (host, port, database, username, encrypted password, status, schema version, provisioning step, sanitized last error), append-only `tenant_status_history` (model + triggers) | §9.3 Table 17, §9.10.7. The key, not the internal id, names the database and storage paths, so paths stay readable for operators while the id stays internal (§8.5) |
| 2 | **Three MySQL accounts.** `alt_app` (runtime): central schema only, no rights on any school schema. `alt_provisioner`: global `CREATE USER` and `ALL … WITH GRANT OPTION` on `alt\_tenant\_%` only, no rights on `alt_central`. One user per school, `alt_t_<tenant ulid>`: `ALL` on its own schema only (underscores escaped in the GRANT so no look-alike schema matches) | IR-01; Prompt 05 §10 "provisioning account separate from the runtime account". The provisioner's global `CREATE USER` is inherent to MySQL; it can alter accounts that lack `SYSTEM_USER`. Production narrows the host parts and keeps the provisioner password away from the web tier (runbook, Prompt 43) |
| 3 | **Connection** `tenant` has no host, port, database or credentials in config. The resolver fills them from the registry for one school, purges, reconnects, and clears them afterwards. Every statement first checks (`beforeExecuting`) that the context still names that school and has not expired | §9.1, §9.3, §18.1 fail closed; TEN-10: a host move is a registry update |
| 4 | **Resolution purposes and the status gate** (`ResolutionPurpose`): Request/Job/Scheduler → Active, Cancellation Requested. SubscriptionOnly/Support → those plus Suspended. Provisioning/Migration → every status except Deleted. Cross-tenant services → per service. Database must be Ready (Provisioning also accepts Provisioning; Migration also Migrating). Unknown school → 404, refused status → 403 | §9.10.1 Table 19 (access suspended only when Cancelled takes effect; Archived/Pending Deletion keep access suspended), §13.5 (overdue schools can always view and pay), Prompt 05 task 3 |
| 5 | **Identification**: only from the authenticated user's membership (`HasTenantMembership`, implemented by the Prompt 06 user). Never from URL, header, cookie or form. Host-based identification for public school sites is Prompt 33 | §18.4 "no endpoint may accept a cross-tenant identifier" |
| 6 | **Sessions** are bound to the first school they are used with; a session arriving for another school is invalidated and refused (403) | TEN-06 "tenant-scoped sessions" |
| 7 | **No school switch inside a context.** Activating school B while A is active throws and is logged as `security.cross_tenant_denied` (log + central audit). The only exception is `CrossTenantGateway` → `runForCrossTenantService`, one school at a time, restoring the previous school after | TEN-11, §9.2.1, SEC-04 |
| 8 | **Cross-tenant allow-list** `CrossTenantService`: exactly Transfer Verification, Learner Identity, Reporting Aggregation, Subscription Sync. Each declares readable tables and columns; the lists start **empty** (fail closed) and are filled by Prompts 28, 16, 34/37 and 26 within §9.2.1. Reads go through `CrossTenantReader` (declared table, declared columns, filters only: no joins, unions or subqueries). Each call is audited in the platform log and in the target school's log. Status gates per service: Transfer Verification also in Suspended and Archived (D-27: unexpired codes stay verifiable); Learner Identity and Subscription Sync also in Suspended; Reporting only with normal access | §9.2.1 cross-school rule; data-ownership §3.1 |
| 9 | **Jobs**: `TenantAware` trait stores only `tenantId`; its `WithTenantContext` middleware re-resolves the school from the registry before `handle()`, throws `MissingTenantContext` without one, and restores the previous context after. Queue workers clear any school on every loop (`Looping` event) | TEN-05, P04-F6 |
| 10 | **Cache**: `TenantCache` prefixes `t:{tenant_id}:` and throws with no school. **Files**: the Prompt 04 `FileStore` already binds paths and signed links to the school key; the download route now resolves the user's school (`tenant:optional`) | TEN-06, FS-01 |
| 11 | **Scheduler**: `ForEachTenant` visits schools with normal access and a Ready database, one at a time from a platform context, logs each, continues after a failure and reports failures at the end. It is not a cross-tenant service: no data moves between schools | TEN-05 |
| 12 | **Provisioning**: `TenantProvisioner` steps registry → database → user → grants → migrations → seeders → ready; each idempotent, step recorded, lock per school, failure keeps "provisioning" with a sanitized error, a `critical` log line (alert hook for Prompt 39) and a platform audit entry; a re-run resumes. `ProvisionTenantDatabase` job on the `default` queue; `tenants:provision` for local/dev (registers unknown keys only in local/testing) | TEN-04, §9.3, §9.4 |
| 13 | **Tenant migrations**: `tenants:migrate [--tenant=] [--batch=]` runs `database/migrations/tenant` as the school's own user, records `schema_version` (latest applied migration) per school, processes only schools behind the code, and resumes by re-running. In production it refuses without `--authorization=` naming an AfroLandTech record in `docs/decisions/deployments/` that names the command (Prompt 43 fixes the format) | Prompt 05 task 6, rule 8 |
| 14 | **Support access** (AUZ-05 groundwork): `PlatformContext::actAsSupportForTenant()` needs the ability `platform.support-access` (undefined until Prompt 07, so always refused), a written reason (≥ 10 characters), and a time limit (default 30, max 120 minutes: technical defaults, not product values). Start and end are audited in the platform and school logs; after expiry every school query and context lookup refuses | §8.4, §16.1, §18.1 |
| 15 | **Failed jobs** are pruned after 7 days (`queue:prune-failed --hours=168`); school idempotency keys are pruned per school through `ForEachTenant` | P04-F6, IR-03 |

## 3. Consequences

- Every later school route uses the `tenant` middleware; every school job uses `TenantAware`; every school cache entry uses `TenantCache`; each gets an A-vs-B test in `tests/Isolation/` (rule 10).
- Prompt 06 implements `HasTenantMembership` on the school-domain user. Prompt 07 defines `platform.support-access`. Prompts 16, 26, 28, 34/37 declare their service's readable fields, within §9.2.1.
- Prompt 13 builds the timed lifecycle (D-20, D-21) on `ChangeTenantStatus`. Prompt 33 adds host identification for public sites. Prompt 39 alerts on `tenancy.provisioning_failed` and `security.cross_tenant_denied`. Prompt 43 fixes the deployment record format and the production account set-up (docs/runbooks/tenancy-database-accounts.md).
- P04-F4 (split migration and runtime users) remains for Prompts 38/39: school users currently own their schema, including DDL, because they run their own migrations.
