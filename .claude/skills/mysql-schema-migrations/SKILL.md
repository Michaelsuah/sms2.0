---
name: mysql-schema-migrations
description: "Design MySQL 8.4 schemas and Laravel migrations for central and tenant databases, including concurrency-safe counters and money columns."
---

# mysql-schema-migrations

Covers: MySQL database design + migrations. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Decide placement (CDB/SDB) using §9.2.1; record in docs/database/data-ownership.md.
2. Central migrations in database/migrations/central; tenant migrations in database/migrations/tenant.
3. Use DECIMAL(19,4) (or minor-unit BIGINT) + CHAR(3) currency; never FLOAT.
4. Codes/IDs as CHAR/VARCHAR with UNIQUE constraints.
5. Counters: a counters table row per parent/scope, incremented with SELECT … FOR UPDATE inside a transaction.
6. Append-only tables: no update/delete routes; DB user without DELETE on them where practical; triggers optional.
7. Add indexes for every foreign key and listed filter; EXPLAIN the top queries.
8. Migrations must be reversible or explicitly irreversible with a note; never destructive on shared data.

## Checklist
- [ ] utf8mb4
- [ ] Soft deletes only where history matters — prefer status fields
- [ ] Foreign keys within the same DB only (no cross-DB FKs)
- [ ] Tenant tables never reference central IDs except opaque references
- [ ] Large text/blob → file storage instead

## Quality bar
Fresh migrate on central + 3 tenants passes; migrate:rollback tested in CI test DB.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
