# Prompt 05: Independent security review (database-per-school multi-tenancy)

Reviewer: security-engineer
Verdict: Pass with non-blocking findings
Open blocking findings: 0

- **Current status:** re-reviewed at commit `1083516`; see "Re-review (1083516)" at the end. The findings below record the first review of `11a33f1`.
- **Date:** 2026-11-27
- **Scope:** `git diff main...HEAD` on `prompt/05-multi-tenancy`, commit `11a33f1` (89 files). Uncommitted working-tree changes made during this review (resolver, gateway, reader, provisioner) are **not** part of this verdict. Preliminary observations on them are in the "Working-tree note" section.
- **Spec:** `planning/prompts/PROMPT_05_MULTI_TENANCY.md` §4, §10, §11, §14; ADR 0008
- **Architecture:** §9.1–§9.9, §9.2.1 (cross-school access rule), §9.3, §18.1, §18.4, §18.5 (Table 89: key management, security monitoring)
- **Requirements:** TEN-01..07, TEN-10, TEN-11, IR-01, AUZ-05, SEC-04, SEC-10
- **Method:**
  - **Code review.** I read every file under `app/Modules/Tenancy/**`, the config, MySQL init, compose, route and bootstrap changes, the runbook and ADR 0008, and all tests under `tests/Isolation`, `tests/Acceptance/Prompt05` and `tests/Feature/Tenancy`.
  - **Tests.** I ran the suites in the test stack.
  - **Probes.** I ran two throw-away tinker probes in the ephemeral test stack (`sms20-test`). No application code or tests were changed.
  - **Not read.** I did not read `.env` or `docker/secrets/*`. A hook correctly blocked one probe attempt that would have used the MySQL root secret inside the container. I did not retry it.

## Test and scan results

| Run | Result |
|---|---|
| `php artisan test --group=isolation` (test stack) | 34 passed (88 assertions) |
| `php artisan test tests/Acceptance/Prompt05 tests/Feature/Tenancy` | 45 passed, 1 failed. AC6 failed because this review did not exist yet |
| `scripts/scan.sh gitleaks` (history, 21 commits) | No leaks |
| composer / npm audit | Not re-run: the diff changes no dependency manifest |
| Probe A: provisioning fails at the `user` step (provisioner account lacking `CREATE USER`, simulated by swapping the provisioner connection to an account without it at that step) | `(string) $e` contains the school DB password: **yes**. `report($e)` log file contains the password: **yes**. `last_error` contains it: no |
| Probe B: allow-listed service (Learner Identity, **nothing declared**) reads table `secret_t` and inserts a row through `DB::connection('tenant')` inside `CrossTenantGateway::read()` | Read returned `["b-undeclared-secret"]`. The insert succeeded in school B |
| Probe B: `alt_provisioner` runs `ALTER USER 'alt_app'@'%' ACCOUNT UNLOCK` | Succeeded |

## What is sound (verified)

- **Fail-closed resolution.**
  - The `tenant` connection has no host, user, password or database in config.
  - The resolver re-reads the registry on every open.
  - Unknown school → 404. Refused status or database state → 403.
  - A second school in the same context throws and is logged (SEC-04).
  - The `beforeExecuting` guard looks up the live context on every statement. A stale connection object therefore cannot run against a different or cleared context (`DatabaseAccountIsolationTest`).
- **Identification comes only from the user's membership** (`HasTenantMembership`). Header, cookie and query values are ignored (`RequestIsolationTest`, §18.4).
- **Session binding** invalidates the session and returns 403 when a session arrives for another school.
- **IR-01 account separation.**
  - `alt_app` lost its `alt\_tenant\_%` grant.
  - Each school user has `ALL` on its own schema only, with `_` escaped (AC3 asserts the exact `SHOW GRANTS` line).
  - Identifiers are pattern-checked before they are spliced into DDL.
  - The password is alphanumeric and passed through `PDO::quote`.
  - I found no SQL injection path in `TenantProvisioner`.
- **Registry credentials.**
  - The password uses the `encrypted` cast.
  - `password`, `username` and `tenant_id` are in `$hidden`.
  - `__debugInfo` is masked.
  - `tenants:list` shows host and port but no username or password (tested).
- **Jobs.**
  - The payload carries only `tenantId`.
  - `WithTenantContext` throws without a school and refuses a different school during sync dispatch.
  - The `Looping` listener and the scoped `TenantContext` reset state between worker jobs.
- **Support access.**
  - The gate is undefined, so access is refused (no `Gate::before` exists in `app/`).
  - The reason must be at least 10 characters.
  - Access lasts 1–120 minutes.
  - Expiry is enforced at the context and statement level (`OperationsTest`).
- **Production guard.** `realpath` plus a prefix check defeats `../` traversal and symlinks that point outside `docs/decisions/deployments/`.

## Findings

### S-1: Blocking. School database password written to logs and `failed_jobs` when provisioning fails at the user step

- **Where:**
  - `app/Modules/Tenancy/Actions/TenantProvisioner.php:123-127` builds `CREATE USER … IDENTIFIED BY '<password>'` and `ALTER USER … IDENTIFIED BY '<password>'` as literal SQL.
  - `:72-75` wraps any failure in `TenantProvisioningFailed` with the `QueryException` as `$previous`.
  - `app/Support/Logging/Redactor.php` deliberately leaves Throwables to the exception formatter.
- **Scenario (reproduced, probe A).** The `user` step fails for an ordinary operational reason:
  - the provisioning account is missing `CREATE USER` (production runbook step 1 incomplete);
  - a MySQL `validate_password` policy is active (common on managed hosts); `Str::password(40, symbols: false)` has no special character, so MEDIUM policy rejects it with error 1819;
  - a lost connection or a lock timeout occurs.

  Laravel's `QueryException` message embeds the full SQL, including the literal password. Then:
  - `TenantProvisioningFailed` is reported by the handler, and Monolog writes the previous-exception chain to the log. The `RedactingProcessor` only redacts context keys.
  - On the queue, `ProvisionTenantDatabase` (`$tries = 3`) stores `(string) $e`, which includes the "Next …" chain, in `failed_jobs.exception` up to three times.
  - A resumed run reuses the same registry password. The leaked value therefore becomes the live credential of that school's own MySQL user (full DDL/DML on the school schema).
- **Why it matters.** Prompt 05 §4.2 says "Credentials are never serialized to responses, logs or audit payloads". §10 says "Credentials are encrypted and never exposed". §18.1 restricts school database connection details to the platform layer. §18.5 Table 89 key management applies. The existing redaction test (`RegistryAndResolverTest` "TEN-02 … never … logged") does not cover this path.
- **Fix:**
  1. In `runUser()`, catch `QueryException` and rethrow a sanitized exception **without** `$previous`, carrying only SQLSTATE and driver code. Alternatively, run the two statements through a helper that does this for every provisioner statement that contains a secret.
  2. Also make the generated password satisfy a typical `validate_password` MEDIUM policy (mixed case, digit, symbol from a SQL-safe set), so the most likely production failure does not happen. Keep fix 1 as the control: pre-hashed `IDENTIFIED WITH … AS` is not portable across auth plugins.
  3. Add a test that injects a failure **inside** `CREATE USER`, using the same connection-swap technique as probe A. It must assert that the password is absent from:
     - the reported log output;
     - `(string)` of the thrown exception;
     - `last_error`.
  4. Keep the redact-then-truncate ordering for `last_error` (code review C-8).

### S-2: Blocking. The per-service field allow-list (§9.2.1) is not enforced, and an allow-listed service can write to the target school

- **Where:**
  - `app/Modules/Tenancy/CrossTenant/CrossTenantGateway.php:58-68` runs the service's closure while the `tenant` connection is a normal read-write connection to the target school, with the school's own `ALL`-privileged user.
  - `TenantDatabaseResolver::runForCrossTenantService()` (`:111-130`) adds no statement-level restriction.
  - `CrossTenantReader.php:115-133` checks only part of the builder.
- **Scenario (reproduced, probe B).** Every service's `readable()` is empty. ADR 0008 decision 8 calls this "fail closed". Yet code inside `$gateway->read(CrossTenantService::LearnerIdentity, $schoolB, …, fn ($r) => DB::connection('tenant')->table('any_table')->get())`:
  - reads any table and column of school B, for example clinic, discipline or finance rows once those modules exist;
  - can `insert`, `update` or `delete` in school B.
- **The reader's own guard can also be widened** once a table is declared:
  - `where(DB::raw('(select … from other_table)'), …)` is type `Basic` with an `Expression` column, so it passes;
  - `orderByRaw`, `havingRaw`, `groupByRaw` and `orderBy(<subquery>)` are not inspected;
  - `where('undeclared_column', 'like', 'A%')` lets a caller infer undeclared values row by row.
- **Why it matters.**
  - §9.2.1: "Learner Identity Service (identity matching fields only) … reporting aggregation jobs (defined indicators only) … subscription synchronization (subscription records only)".
  - Line 3713 of the architecture: "Each reads only its defined fields, per tenant, with audit".
  - Prompt 05 task 9: "each declaring the fields or tables it may read".
  - The declarations are the control that Prompts 16/26/28/34 will rely on. As written they are advisory.
  - Same root cause as code review C-2.
- **Fix:**
  1. While the context purpose is `CrossTenantService`, the resolver's `beforeExecuting` must refuse every statement that the reader did not issue, and log `security.cross_tenant_denied`.
  2. Set the session read-only (`SET SESSION TRANSACTION READ ONLY`) or reject non-SELECT statements.
  3. In the reader, use an **allow-list** builder check instead of a block-list:
     - same `from`;
     - no joins, unions, groups, havings, orders, aggregates, locks, distinct or raw columns;
     - every where is a plain comparison on a **declared** column with scalar values;
     - optionally assert `$query->getConnection()` is the `tenant` connection.
  4. Make the statement-permission mechanism uncallable from service code, or arch-test its callers in the same way AC5 does for `runForCrossTenantService(`.
  5. Add isolation tests that prove the service closure cannot:
     - read an undeclared table directly;
     - write;
     - widen through raw where, order or having clauses;
     - reach the allow-statement mechanism itself.

### S-3: Non-blocking. `alt_provisioner` can take over `alt_app`, reads every school, and its password is loaded in every runtime process

- **Where:**
  - `docker/mysql/05-provisioner-user.sh:20-21` grants `CREATE USER ON *.*` and `ALL ON alt\_tenant\_% … WITH GRANT OPTION`;
  - `config/database.php` defines `provisioner` for every process;
  - the runbook states "No rights on `alt_central`".
- **Scenario (reproduced).** `alt_provisioner` can run `ALTER USER 'alt_app'@'%' …` because `alt_app` lacks `SYSTEM_USER`. Anyone holding the provisioner password can therefore:
  - reset `alt_app`'s password and gain full `alt_central` access (the registry, subscriptions and the platform audit log);
  - read and write every school schema directly.

  In local, and in production unless runbook step 3 is followed, PHP-FPM holds this password. The runbook's "No rights on `alt_central`" is therefore not true transitively. The production set-up (P05-F7, Prompt 43) should not inherit that wording.
- **Fix (Prompt 43, needs an AfroLandTech infrastructure decision):**
  - Replace global `CREATE USER` with a `SQL SECURITY DEFINER` stored procedure, owned by an admin account, that only creates, alters or drops users matching `alt_t_[0-9a-z]{26}` and grants a single escaped schema. The provisioner gets only `EXECUTE` on it and `CREATE` on `alt\_tenant\_%`.
  - Alternatively, protect `alt_app` with `SYSTEM_USER`. This is weaker, but blocks the takeover.
  - Load the provisioner credentials only in the worker/CLI container, not in `web`.
  - Correct the runbook table.
  - Tracked alongside P04-F4 (school users own DDL) and `TENANT_DB_USER_HOST='%'`.

### S-4: Non-blocking. `TenantContext::set()` is public. Spoofing it re-scopes cache and files without the resolver

- **Where:** `app/Modules/Tenancy/Support/TenantContext.php:242` (`@internal` only).
- **Scenario.** Inside school A's request, code calls `app(TenantContext::class)->set(new ActiveTenant($b->id, $b->tenantKey(), …))`:
  - database statements on A's connection are still refused by the `beforeExecuting` guard;
  - `TenantCache` reads `t:{B}:…` and `FileStore`/audit use B's key, because they trust `CurrentTenant`. B's cached data would be served to A.
- **Fix.** Add an arch test, like AC5, that only `TenantDatabaseResolver` calls `->set(` on `TenantContext`, or make the setter reachable only through a resolver-held token.

### S-5: Non-blocking. Support-access audit trail has gaps

- **Where:** `app/Modules/Tenancy/Support/PlatformContext.php:264-266`, `:277-284`.
- **Scenarios:**
  - The platform entry `support.access_started` is written **before** `activate()`. If the school is Archived, or its database is not Ready, activation throws, but the platform log says access started.
  - An expired session gets no school-side end or expiry entry. The school log has only the start entry with `expires_at`.
  - `endSupport()` deactivates whatever context is active, without checking that it is the session's school and purpose.
- **Fix:**
  - Write the platform start entry after a successful activation, or write `support.access_refused` on failure.
  - Record a school-side `support.access_expired` entry: briefly re-open with a non-expiring Support purpose for that single insert, or do it at the next platform touch.
  - Assert that the session matches the active context before ending it.
- **Prompt 07.** Add a test that `platform.support-access` is granted only by the individually granted permission. Any future `Gate::before` super-admin shortcut would otherwise silently open support access (§18.1).

### S-6: Non-blocking. Production guard fails open on the environment name and accepts replayed records

- **Where:** `app/Modules/Tenancy/Support/DeploymentAuthorization.php:21`, `:34`.
- **Scenarios:**
  - On the production host with `APP_ENV=prod`, `staging` or a typo, `isProduction()` is false and `tenants:migrate` runs without any record.
  - Any old record that contains the substring `tenants:migrate` authorizes every future run, indefinitely.
- **Fix.** Guard unless the environment is in `['local', 'testing']` (fail closed). Prompt 43 should fix the record format with:
  - the command;
  - the target;
  - a validity window;
  - the approver;
  - single use, for example a consumed-hash list.

### S-7: Non-blocking. `activate()` on the already-active school overwrites purpose and expiry

- **Where:** `app/Modules/Tenancy/Support/TenantDatabaseResolver.php:53-64`.
- **Scenario.** During a support context that expires at T, a call such as `activate($sameSchool, ResolutionPurpose::Request)` replaces the context with no expiry. Support access would then outlive its time limit. Today only `PlatformContext` calls `activate()`, so this is latent.
- **Duplicates** code review C-7.
- **Fix.** Refuse `activate()` whenever any context is present.

### S-8: Non-blocking. Test gaps against claims made in this prompt

1. **No test drives a real worker.** Nothing runs `queue:work --once` on Redis for job A and then job B to prove that the `Looping` reset, the scoped flush and re-resolution from the serialized payload work (C-5). All queue isolation tests use sync dispatch.
2. **Credential redaction is not tested on the exception path** (S-1).
3. **No test covers the provisioner's privileges.** Nothing asserts that it cannot alter `alt_app` (S-3), or documents this as an accepted risk.
4. **No isolation test covers Livewire `/livewire/update`**, the cross-tenant widening vectors (S-2) or `TenantContext::set()` misuse (S-4).
5. **Request isolation uses distinct ULIDs per school.** A record created with the **same primary key** in A and B, returning A's label for A's user, would prove resolution directly rather than by absence.

## Working-tree note (not part of this verdict)

Uncommitted changes appeared in the working tree during the review:

- `allowCrossTenantStatement()`;
- `SET SESSION TRANSACTION READ ONLY`;
- an allow-list `isPlainFilter()`;
- a same-school check in `activate()`;
- a purpose re-check in `run()`;
- redact-before-truncate;
- `ProvisionTenantDatabase::failed()`/`$timeout`;
- Livewire persistent middleware.

I re-ran the probes against that tree:

- **Direct `DB::connection('tenant')` in the service closure:** now refused (good).
- **S-2 residual:** the closure can still call `app(TenantDatabaseResolver::class)->allowCrossTenantStatement(fn () => DB::connection('tenant')->table('secret_t')->get())`, and that returned `["b-undeclared-secret"]`. The method is public and no arch test limits its callers. Writes are now blocked by the read-only session.
- **S-1:** unchanged. Probe A still finds the password in `(string) $e` and in the log. `last_error` is clean.

I will review these changes once they are committed. S-1 and S-2 stay open until the fixes and their tests are committed and re-verified.

## Closure conditions for AC6 (first review; superseded by the re-review below)

S-1 and S-2 must be fixed, each with the tests listed above, committed and re-reviewed by security-engineer. This file is then updated to `Open blocking findings: 0`. S-3 to S-8 may be tracked as follow-ups: S-3 and S-6 in Prompt 43, S-5 in Prompt 07, the rest in Prompt 05 or the next tenancy-touching prompt.

## Re-review (1083516)

- **Scope:** `git diff 11a33f1..1083516`. The working tree matched `1083516`; only the untracked `docs/evidence/PROMPT_16/` differed.
- **Method:** I read the code and test changes, re-ran my original probes A and B unchanged against `1083516`, and re-ran the suites in the test stack.

### Re-review evidence

| Run | Result |
|---|---|
| Isolation group (`--group=isolation`) | 55 passed (150 assertions) |
| `tests/Acceptance/Prompt05 tests/Feature/Tenancy tests/Arch` in one process | 137 passed, 1 failed. The failure is AC6, before this update. The ordering failure I saw in the first review did not recur |
| Probe A (provisioner account without `CREATE USER` at the `user` step) | `$previous` is the sanitized `RuntimeException` ("SQLSTATE 42000 … Details withheld"). Password in `(string) $e`: **no**. Password in the reported log: **no**. Password in `last_error`: **no** |
| Probe B: `DB::connection('tenant')` inside a gateway call | Refused (`CrossTenantAccessDenied`, "only through CrossTenantReader") |
| Probe B: the former public `allowCrossTenantStatement()` route | Gone (method no longer exists) |
| Probe B: `alt_provisioner` runs `ALTER USER 'alt_app'` | Still succeeds (S-3, tracked as Q-099) |

### Status of each finding

| ID | Status | Notes |
|---|---|---|
| S-1 | **Closed** | `runUser()` unsets the provisioner's event dispatcher, disables the query log, and rethrows a new exception without `$previous`, carrying only the SQLSTATE. Verified by probe A and by the new AC1 test, which injects a failure inside the step and checks the chain, `(string) $e`, `QueryExecuted`, `last_error`, the audit table and the log. `last_error` is now redacted before it is truncated. MySQL itself rewrites `IDENTIFIED BY` in its general, slow and binary logs. |
| S-2 | **Closed** (one latent residual tracked as S-9) | While a school is open for a cross-tenant service, every statement is refused unless it runs through the per-call `$mediate` capability, and the refusal is logged. The capability exists only inside `runForCrossTenantService` and is held privately by the reader. Nesting is refused, so a service cannot mint its own capability. AC5 still restricts callers to the gateway. The session is `READ ONLY` after the gateway's audit write. The reader uses an allow-list builder check. All of this is covered in `CrossTenantServiceIsolationTest` (model, raw and write attempts; read-only layer; no public capability; nesting; nine widening vectors). Remaining bypasses: reflection or `Closure::bind` on the private property. That is deliberate circumvention, visible in review, and accepted. |
| S-3 | Open, non-blocking, accepted to Prompt 43 | The runbook now states the takeover risk correctly. The production design is open question Q-099. It needs an AfroLandTech infrastructure decision before production. |
| S-4 | Closed, with a note | The arch test exists, but it matches only `->set(null\|$active\|$previous` and `TenantContext::class)->set(`. A call through another variable, such as `$ctx = app(TenantContext::class); $ctx->set($x)`, would not be caught. Hardening: match any `->set(` on a value typed or resolved as `TenantContext`, or keep the setter behind a resolver-only token. Non-blocking. |
| S-5 | Closed | Activation happens before both "started" entries, and a failed audit write closes the access again. An expired session gets `support.access_expired` in the school log through a fresh short context. `endSupport` checks that the session is the active context. Tests were added. Prompt 07 condition stands: `platform.support-access` must be granted only by the individual permission, never through a `Gate::before` shortcut. |
| S-6 | Closed (fail-closed part) | Every environment outside local, testing, development and staging is treated as production (tested with `prod`, `live` and `Production`). Making a record single-use or time-bound is part of the Prompt 43 record format. |
| S-7 | Closed | `activate()` refuses any existing context. `run()` re-applies the new purpose's status gate (tested). |
| S-8 | Closed | Added: a same-primary-key request test, a real `database`-queue worker test (a job leaves A open, then B's job runs only against B), a `Looping` reset test, route-model-binding and Livewire persistent-middleware tests, and the S-1 exception-path test. Still no test for S-3, which is accepted as Q-099. |

### S-9: Non-blocking (latent). A reader constraint can still run code inside the mediated window

- **Where:** `app/Modules/Tenancy/CrossTenant/CrossTenantReader.php`. `read()` hands the caller's `$constrain` closure the live `Builder`, checks it with `isPlainFilter()`, then runs `($this->mediate)(fn () => $query->get())`. `isPlainFilter()` does not inspect any of the following, and all of them run **inside** the mediated window:
  - `beforeQueryCallbacks`, which `get()` → `runSelect()` → `toSql()` → `applyBeforeQueryCallbacks()` invokes after the check;
  - `afterQueryCallbacks`, which `get()` invokes on the result;
  - the public `$connection`, `$grammar` and `$processor` properties (Laravel 13 `Query\Builder`, lines 49, 56, 63, 235, 242).
- **Scenario (once a service declares a table):**
  - `$reader->read('learners', ['id', 'name'], fn ($q) => $q->where('id', $x)->beforeQuery(fn ($b) => $b->join('clinic_visits', …)->addSelect('clinic_visits.*')))` would pass the check and then widen the query.
  - An `afterQuery` or `beforeQuery` callback that calls `DB::connection('tenant')->table('any_table')->get()` would run with the guard open. Writes stay blocked by the `READ ONLY` session.
- **Why it is not blocking now:** every service's `readable()` is empty. `mayRead()` therefore denies every `read()` before `get()` runs, so there is no reachable path in Prompt 05.
- **Condition:** this must be closed before **any** service declares a table (Prompts 16, 26, 28, 34/37; P05-F3).
- **Fix:**
  - Do not run the caller's builder. After validation, build a fresh `DB::connection('tenant')->table($table)` and copy only the validated `wheres`, the where bindings, `limit` and `offset`.
  - Alternatively, let the constraint return a plain list of `[column, operator, value]` tuples plus limit and offset, rather than a `Builder`.
  - Reject any `beforeQueryCallbacks`, read `afterQueryCallbacks` by reflection, and assert that `$query->connection`, `grammar` and `processor` are the originals.
  - Add isolation tests for `beforeQuery`, `afterQuery`, and the connection, grammar or processor swaps.

### Re-review verdict

- No blocking findings remain.
- **Closed:** S-1, S-2, S-4, S-5, S-6, S-7, S-8.
- **Open, non-blocking:**
  - S-3 (Q-099, Prompt 43);
  - S-9 (latent; must close before the first `readable()` declaration);
  - the S-4 arch-test hardening note.

