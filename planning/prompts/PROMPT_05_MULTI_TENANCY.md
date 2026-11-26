# PROMPT 05 — Database-per-school multi-tenancy, resolver, provisioning, tenant-aware queues and isolation suite

## 1. Purpose
Implement the confirmed database-per-school architecture (D-11): a central tenant registry, the Tenant Database Resolver, automated provisioning, tenant-aware queues, cache and files, and the cross-tenant isolation test suite that runs on every change from now on.

## 2. Architecture sections to review
§9.1–§9.9 (all), §9.10.7 (registry status fields used by the resolver), §18.1, §18.4, §21 ("all school-level modules → multi-tenant architecture"), §23, §33.1, §33.6 (first bullet).

## 3. Implementation objectives
- A request, job, command or scheduled task for school A can only ever touch school A's database.
- Provisioning creates a new database, user and schema in one audited, idempotent operation.
- Moving a school's database to another host is a registry change (TEN-10).

## 4. Detailed tasks
1. **ADR `0007-tenancy`.**
   - Decide between a thin in-house resolver and a package (for example stancl/tenancy v4 in multi-database mode). Evaluate both against these requirements: central registry, per-tenant credentials, per-request resolution, queue context, cache and file prefixing, no shared operational tables, explicit cross-tenant services.
   - Default recommendation: in-house resolver unless the package fits without weakening isolation.
2. **Registry (central).**
   - `tenants`: ULID `tenant_id` (internal, never shown, §8.5), school_code reference (FK to the school registry, populated in Prompt 10/12), status (Active, Cancellation Requested, Suspended, Archived, Pending Deletion, Deleted), plan reference, timestamps.
   - `tenant_databases`: tenant_id, host, port, database name, username, encrypted password (Laravel encrypted cast; key outside the DB), status (provisioning, ready, migrating, archived, deleted), schema version.
   - Credentials are never serialized to responses, logs or audit payloads. Add a redaction test.
3. **Resolver.**
   - Middleware for the school domain. The tenant is resolved from the authenticated user's tenant membership (Prompt 06 adds the user model), or from the request host for public school sites (Prompt 33).
   - It sets the `tenant` connection config at runtime, purges and reconnects, and binds `CurrentTenant` in the container.
   - It fails closed: unresolved tenant → 404/403, never a fallback DB.
   - Status gate: Cancellation Requested → normal access (§9.10.1: access is suspended only when Cancelled takes effect). Pending Deletion → denied like Archived (§9.10.1, normal access remains suspended). Suspended → read-only login denied (except for viewing and paying the subscription, Prompt 26 / §13.5). Archived and Deleted → denied.
4. **Least-privilege DB users (IR-01).** Each tenant gets its own MySQL user with privileges on its own schema only. The central app user cannot `SELECT` tenant schemas. Cross-tenant platform services connect through the resolver using the target tenant's credentials, one tenant at a time, with an audit entry for each.
5. **Provisioning action (TEN-04).**
   - `ProvisionTenantDatabase` is idempotent and resumable: create the DB and user, grant privileges, run tenant migrations, run the default seeders hook (roles and permissions come in Prompt 07; academic defaults in Prompt 15), mark ready, audit.
   - It runs as a queued job on the `default` queue with tenant context.
   - Failures leave a recoverable state and an alert.
   - An artisan command `tenants:provision {tenant}` exists for local and dev use.
6. **Tenant migrations.**
   - `tenants:migrate [--tenant=] [--batch=]` runs `database/migrations/tenant` per tenant. It is resumable and records the schema version per tenant.
   - It refuses to run on production without an authorization record (Prompt 43); add the guard now.
7. **Tenant-aware infrastructure.**
   - Queue: a job middleware or trait `TenantAware` serializes `tenant_id`, re-resolves the tenant on handle, and throws if the tenant is missing.
   - Cache: key prefix `t:{tenant_id}:`.
   - Sessions: tenant-bound.
   - FileStore: the tenant prefix from Prompt 04.
   - Scheduler: `ForEachTenant` helper that iterates active tenants explicitly and logs each one.
   - Broadcasting is not used.
8. **Support access (AUZ-05 groundwork).** A `PlatformContext::actAsSupportForTenant($tenant, $reason)` API that requires a platform permission (the gate is wired in Prompt 07), records an audit entry in both the platform and tenant audit logs, and is time-limited.
9. **Cross-tenant services registry.** Code-level allow-list `CrossTenantService` with exactly four entries (Transfer Verification, Learner Identity, Reporting Aggregation, Subscription Sync), each declaring the fields or tables it may read. Any other cross-tenant connection attempt throws and is logged as a security event (SEC-04).
10. **Local dev.** Seed three demo tenants into the registry pointing to `alt_tenant_demo1`, `alt_tenant_demo2` and `alt_tenant_demo3`. The dev command `tenants:list` shows status and schema versions.
11. **Isolation suite (TEN-06).** Build `tests/Isolation/` helpers that create tenants A and B with data and assert:
    - an HTTP request authenticated for A cannot read or write B's records by ID manipulation
    - a job dispatched for A never queries B (spy on the DB connection)
    - cache keys don't collide
    - A's signed file URLs fail when B is the current tenant
    - a job without tenant context fails
    - the central app user cannot read a tenant schema directly

    Tag everything with the `isolation` group and fill the placeholder from Prompt 03.

## 5. Required Claude Code agents
multi-tenancy-specialist (lead), database-architect, security-engineer (mandatory review), chief-architect, code-reviewer.

## 6. Required skills
tenancy-isolation, mysql-schema-migrations, laravel-security, pest-testing.

## 7. Required external tools
MySQL 8.4 (CREATE USER/GRANT), Redis, Pest.

## 8. Expected files and deliverables
`app/Tenancy/**` (or `app/Modules/Tenancy`), registry migrations, artisan commands `tenants:provision`, `tenants:migrate` and `tenants:list`, `tests/Isolation/**`, ADR 0007, and `docs/modules/tenancy.md`.

## 9. Database changes
Central: `tenants`, `tenant_databases`, `tenant_status_history`. Tenant: the baseline tenant migration set (audit_events, idempotency_keys, file_objects). The local MySQL init grants the provisioning user `CREATE`, `CREATE USER` and `GRANT OPTION`. Document the production equivalent for Prompt 43.

## 10. Security requirements
- Credentials are encrypted and never exposed.
- The resolver fails closed.
- The provisioning account is separate from the app runtime account.
- There are exactly four cross-tenant services, all audited.
- Support access is audited in both places.

## 11. Tenant isolation requirements
This prompt is the isolation foundation. 100% of tenant routes, jobs and files added later must extend this suite (rule 10).

## 12. Automated tests
- The isolation suite above.
- Provisioning is idempotent: running it twice causes no error and no duplicate.
- Resumable after an injected failure.
- Moving the DB host in the registry: the resolver connects to the new host (simulate with a second MySQL container in the test stack, or a different port alias).
- Status gates block access.
- Credential redaction.

## 13. Manual verification
`make artisan cmd="tenants:provision demo4"` creates `alt_tenant_demo4` with its own user. Inspect the result in MySQL.

## 14. Acceptance criteria
- AC1: A test school is provisioned into its own database (§27 Phase 0 exit, part 1).
- AC2: All cross-tenant access tests fail as expected: requests, queues, cache, files (§27 Phase 0 exit, part 2).
- AC3: The per-tenant DB user cannot access other schemas. The central runtime user cannot read tenant schemas.
- AC4: Tenant-aware jobs fail without context.
- AC5: Only the four whitelisted cross-tenant services can connect across tenants.
- AC6: Security review passed with no blocking findings.

## 15. Dependencies on previous prompts
04 Passed.

## 16. Conditions before proceeding
None beyond dependencies.

## 17. Documentation updates
`docs/modules/tenancy.md`, `docs/database/data-ownership.md`, ADR 0007, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the isolation test count and coverage of route and job types.
