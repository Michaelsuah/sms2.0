# Prompt 05 — Database-per-school multi-tenancy, resolver, provisioning, tenant-aware queues and isolation suite — Final Report
Status: Passed
Branch/PR/commit: prompt/05-multi-tenancy, PR #4 (https://github.com/Michaelsuah/sms2.0/pull/4), merged to main 2026-11-27 on AfroLandTech's approval. Evidence commit 90415af (implementation 11a33f1, review fixes 1083516 and 90415af, decision D5-2 41cf420). CI green on 41cf420: all 9 jobs (run 45971609130).

Current state found at start:
- Prompt 04 foundations were in place (CentralModel/TenantModel, a `tenant` connection with no database, CurrentTenant bound to NoResolvedTenant, tenant migrations for audit, idempotency and files).
- No registry, resolver or provisioning existed.
- The central app user had ALL on `alt_tenant_%`, which contradicts IR-01.
- The isolation group was a Prompt 03 `todo` placeholder.

Requirements addressed:
- Done: TEN-01, TEN-02, TEN-04, TEN-05, TEN-07, TEN-10 (resolver), IR-01.
- Partial: TEN-03, TEN-06, TEN-11, OFF-01, AUZ-05, AUD-01, SUB-08, FS-01. The remaining work and its owners are in `requirement-verification.md`.
- Gated-EV: none.

What was built:
- `app/Modules/Tenancy/`:
  - registry models (Tenant, TenantDatabase, TenantStatusChange) and status enums;
  - `TenantDatabaseResolver`, `TenantContext` (bound as CurrentTenant) and `ResolutionPurpose` (status gate);
  - `ResolveTenant` middleware (`tenant`, `tenant:subscription`, `tenant:optional`; runs before route model binding; persistent for Livewire);
  - `TenantAware` / `WithTenantContext` jobs, `TenantCache`, `ForEachTenant`;
  - `CrossTenantService` (exactly four), `CrossTenantGateway`, `CrossTenantReader` (mediated, read-only, rebuilt queries);
  - `PlatformContext` support access (refused until Prompt 07);
  - `TenantProvisioner`, `TenantMigrator`, `ProvisionTenantDatabase` job, `RegisterTenant`, `ChangeTenantStatus`;
  - commands `tenants:provision`, `tenants:migrate` (production guard), `tenants:list`.
- Infrastructure:
  - a separate `alt_provisioner` account (`docker/mysql/05-provisioner-user.sh`);
  - `alt_app` lost its school-schema rights;
  - `make tenancy-accounts`;
  - a `mysql-alt` network alias in the test stack.
- Scheduler: school idempotency keys are pruned per school; failed jobs are pruned after 7 days.
- `database/seeders/DemoTenantSeeder.php` seeds demo1 to demo3.

Database changes:
- Central: `tenants`, `tenant_databases`, `tenant_status_history` (append-only, with triggers).
- Tenant: the baseline set (`audit_events`, `idempotency_keys`, `file_objects`) plus `migrations`, now created in every school by provisioning.
- Accounts: `alt_provisioner` plus one `alt_t_<ulid>` user per school. The production equivalent is in `docs/runbooks/tenancy-database-accounts.md`.

Tests:
- `make test-fast`: Pest main 429 passed (parallel, coverage gate passed: app/Modules 71.3%, app/Support 90.8%); Pint and PHPStan clean.
- `make e2e`: 10 passed.
- Isolation (`make isolation`): **57 tests, 0 failures**.
  - Route types: authenticated school routes (read and write), implicitly bound models, subscription-only routes, the signed file download route, and the Livewire persistent-middleware wiring.
  - Job types: sync-dispatched and real database-queue worker tenant-aware jobs, the scheduler loop, and the provisioning job.
  - Also: cache, DB accounts, cross-tenant services.

Acceptance criteria:
- AC1 PASS, AC2 PASS, AC3 PASS, AC4 PASS, AC5 PASS, AC6 PASS.
- Mapping of each criterion to its evidence: `docs/evidence/PROMPT_05/ACCEPTANCE_CHECKLIST.md`.

Reviews:
- chief-architect: Approve with conditions, 0 blocking. ADR 0008 Accepted; conditions C-1 to C-4 applied.
- code-reviewer: first review Request changes (2 blocking); re-review Approve, 0 blocking. C-10 and C-11 were fixed afterwards.
- security-engineer: first review Fail (2 blocking: S-1 password leak, S-2 allow-list bypass); re-review Pass with non-blocking findings, 0 blocking. S-9 was fixed afterwards.
- Resolution of every finding: `REVIEW_RESOLUTION.md`.

External gates honoured: none applicable (no EV row touches Prompt 05). No price, term or capacity value was introduced.

ADRs written:
- 0008-tenancy (implementation recommendation; Accepted by chief-architect).
- Numbering note: Prompt 05 names it 0007, but that number was already taken.

Deviations / open issues / questions for AfroLandTech:
- D5-1 (answered in session): the Prompt 00 AC5 test looks up school schemas through the provisioning account.
- New open questions:
  - Q-097: which §9.10.1 stage "Pending Deletion" is (Prompt 13).
  - Q-098: whether Suspended and Archived schools count in governance aggregation (Prompt 34).
  - Q-099: production design of the provisioning account. **Answered (D5-2):** queue/CLI only, never PHP-FPM, now enforced in code; Prompt 43 keeps the password out of the web tier.
- Follow-ups: P05-F1 to P05-F13 (`docs/decisions/2026-11-27-prompt-05-decisions.md`).
- Behaviour to note: a failed tenant migration leaves that school `migrating` (refused) until a re-run succeeds.

Next prompt readiness: **yes** for Prompt 06. The school-domain user must implement `HasTenantMembership` (P05-F1), and school routes use the `tenant` middleware.
