# ADR 0005 — Audit log, idempotency store, money and currency

- Status: Accepted
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 26 November 2026 (Prompt 04, tasks 2, 4, 5)
- **Architecture:** §10.6.2 (dual currency, transaction recording), §14.3 (idempotency key per transaction), §18.1, §18.2, §18.5 ("audit of sensitive reads"), §24 (logging, auditability, financial accuracy), §29.A.6 (core data integrity), §9.10.4 (Category 2 retention)
- **Requirements:** AUD-01, IR-03, FIN-03 (currency fields part), SEC-10 (no personal data in clear in audit metadata)

## Audit log

| # | Choice | Reason |
|---|---|---|
| A1 | `audit_events` in the central DB (platform, governance, public actions) and the same table in each school DB (school actions). `AuditLogger::record()` / `recordRead()`; school-domain events need the resolved school and fail closed without it | §18.1/§18.2 separate platform and school audit trails; §9.2 keeps school data in the school DB |
| A2 | Columns: ULID id, `occurred_at` (UTC, microseconds), actor type/ID/display snapshot, domain (the four §16.3 domains), tenant key reference, dotted action name, subject type/ID, redacted `before`/`after` JSON, reason, request ID, HMAC-SHA256 hashes of IP and user agent, `sensitive_read` flag | Prompt 04 field list. Hashes keyed with the application key let support match "same address" without storing the address (SEC-10) |
| A3 | **Append-only in three layers:** (1) the model throws on save-after-create, update and delete; (2) its query builder (`AppendOnlyBuilder`) throws on bulk update, delete, upsert, increment/decrement and truncate; (3) MySQL `BEFORE UPDATE` and `BEFORE DELETE` triggers raise `SQLSTATE 45000`. No route updates or deletes audit rows | AUD-01 "tamper resistance". Tested in `tests/Acceptance/Prompt04/Ac2AuditAppendOnlyTest.php` |
| A4 | **DB privileges (assessed, "where feasible").** Revoking UPDATE/DELETE on just the audit tables is not possible while the app user holds database-level `ALL` grants: MySQL cannot subtract a table privilege from a database-level grant (partial revokes work only from global grants). Table-level grants for every table would have to be maintained for every school database. The triggers give the same protection for UPDATE and DELETE through the app user. TRUNCATE and DROP bypass triggers; the application never issues them on this table. Prompt 38/39 hardening moves production to a migration user (DDL) and a runtime user without DROP/ALTER/TRIGGER, and then removes TRUNCATE/DROP from the runtime user | Recorded honestly instead of claiming a privilege control that does not exist |
| A5 | MySQL runs with `--log-bin-trust-function-creators=ON` (`compose.yaml`). With binary logging on, MySQL otherwise refuses `CREATE TRIGGER` from a user without SUPER. Binlogs are used for point-in-time recovery (§19), not replication. **Production needs the same setting** (Prompt 39 provisioning runbook) | Needed for A3 layer 3 |
| A6 | Retention: Category 2 (§9.10.4). `config('alt.audit.retention')` = no deletion, gate **EV-01**. No retention job exists; Prompts 13/38 add it only after legal input | Never invent a legal retention period (governance rule 5) |

## Idempotency store (IR-03)

| # | Choice | Reason |
|---|---|---|
| I1 | `idempotency_keys` (central and school), unique on `(scope, idempotency_key)`, with SHA-256 request hash, status (`processing`/`completed`), response status, headers and body (encrypted with the application key), `expires_at` | The unique index makes two concurrent first requests impossible; the loser re-reads and gets "in progress" or the replay |
| I2 | HTTP middleware alias `idempotent`: unsafe methods need `Idempotency-Key` (8–255 visible ASCII); scope = `http:{user}:{METHOD route}`; guests get 401 (§18.4: APIs are authenticated); same key + same body = stored response with `Idempotent-Replayed: true`; same key + different body = 409 problem+json; still processing = 409 with `Retry-After`; 5xx responses are not stored | The IETF Idempotency-Key draft behaviour. Per-user scope means one user's key never replays another user's response |
| I3 | Lifetime 24 hours; a `processing` row older than 300 seconds counts as abandoned. Expired rows are pruned daily (`model:prune`, central; school tables from Prompt 05) | Long enough for offline-sync retries, short enough to keep the table small. Values in `config/alt.php`, revisable |
| I4 | Jobs: `RunOnce` job middleware for jobs implementing `IdempotentJob`. Webhooks and other code: `IdempotencyStore::once()` | One mechanism for HTTP, jobs and webhooks |

## Money and currency

| # | Choice | Reason |
|---|---|---|
| M1 | **PHP's built-in `BcMath\Number` (PHP 8.4), not `brick/money`** | The prompt allows bcmath or brick/money. bcmath is already compiled into the app image, gives exact arbitrary-precision decimals and a rounding API (`RoundingMode`), and adds no dependency. brick/money would add two packages for features we do not need (ISO currency database, contexts) |
| M2 | `Money` (final, readonly): decimal string + `Currency`. Accepts only `string|int` — a float is a `TypeError` under strict types. `of()` refuses more decimals than the currency scale; `ofRounded()` and `multipliedBy()` round with the configured mode; `allocate()` never loses a minor unit. An arch test forbids float types, casts, literals and float functions in `app/Support/Money` | §24 financial accuracy; CLAUDE.md rule 5 |
| M3 | Supported currencies (LRD, USD) and their default scale (2) and rounding (`half_up`) come from `config('alt.money')`. A school's own precision per currency (FIN-03) is passed as `Currency::of('LRD', $scale)`; Prompt 23 stores it in school configuration | §10.6.2: AfroLandTech defines the currencies; each school configures rounding and precision |
| M4 | `ExchangeRate` (from, to, rate, effective_at, entered_by, reference, optional note). One direction per rate; positive; at most 8 decimals | §10.6.2: two separate dated rates, never edited once used. No rate value is ever configured or fetched (§28) |
| M5 | `MonetaryAmounts` + `HasMonetaryRecord` + Blueprint macro `monetaryRecord()`: `original_amount DECIMAL(19,4)`, `original_currency CHAR(3)`, `rate_reference`, `rate_value DECIMAL(18,8)`, `operating_amount DECIMAL(19,4)`, `operating_currency CHAR(3)`. Once saved these columns can never change (corrections are new records) | §10.6.2 "every monetary record stores…"; §27 Phase 1 "currency fields exist on every monetary record"; column types from `docs/database/data-ownership.md` §6.1 |
