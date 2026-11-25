---
description: "Review migrations and schema for placement, integrity and performance"
argument-hint: "[path]"
disable-model-invocation: true
---
Use database-architect with mysql-schema-migrations. Check: CDB vs SDB placement (§9.2.1); no cross-DB FKs; money DECIMAL+currency; codes as strings with UNIQUE; counters with row locks; append-only tables; indexes for filters; reversible migrations. Run fresh migrate on central + 3 tenants in the test stack and EXPLAIN the heaviest queries. Write `docs/reviews/db-<date>.md`.
