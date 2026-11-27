# Prompt 05 — Architecture compliance review (database-per-school multi-tenancy)

Reviewer: chief-architect
Verdict: Approve with conditions
Blocking findings: 0

- **Date:** 27 November 2026
- **Scope:** branch `prompt/05-multi-tenancy`, `git diff main...HEAD` (commit 11a33f1); ADR 0008 (`docs/adr/0008-tenancy.md`); `docs/modules/tenancy.md`; `docs/database/data-ownership.md` §2.4 and §3; `docs/decisions/2026-11-27-prompt-05-decisions.md`.
- **Authority:** architecture v1.4 (read-only), checked against the text extract for §8.4, §8.4.1, §9.1–§9.10.9, §10.9.5, §13.5, §16.2, §18.1, §18.4, §23, §33.2, §33.6.
- **Requirements:** TEN-01–TEN-07, TEN-10, TEN-11, IR-01, OFF-01 (status part), AUZ-05 (groundwork), SUB-08 (status gate), FS-01.
- **ADR 0008 decision:** **Accepted** as an implementation recommendation (IMPL-REC). It implements D-11 and changes no confirmed decision. Conditions C-1 to C-4 below are documentation and follow-up obligations. They do not hold the ADR back.

## Tests run for this review (Docker test stack)

| Command | Result |
|---|---|
| `make isolation` (group `isolation`) | 34 passed (88 assertions) |
| `php artisan test tests/Acceptance/Prompt05 tests/Acceptance/Prompt00/Ac5DatabasesTest.php tests/Feature/Tenancy` (test compose stack) | 50 passed, 1 failed: `Ac6SecurityReviewTest` (expected, because `docs/reviews/prompt-05-security-review.md` does not exist yet; see A-12) |

## §33.2 foundations touched by this change

| Foundation | Result |
|---|---|
| Database-per-school tenancy (D-11, §9.1) | Kept. The central DB holds only registry tables (`tenants`, `tenant_databases`, `tenant_status_history`). School tables are tenant migrations only |
| Permanent codes and IDs | Kept. ULID `tenant_id` is internal (§8.5). `school_code` is `string(8)` (D-52 8-digit). The `key` is permanent and validated |
| Append-only records | Kept. `tenant_status_history` is append-only through the model and triggers |
| Server-side authorization | Kept. The tenant comes only from the authenticated membership and never from request input (§18.4). The resolver fails closed |
| Separation of authorization domains | Kept. Support access is a platform-domain operation, gated (always refused until Prompt 07) and audited in both logs (§8.4, §16.2, §18.1) |
| No binary files in MySQL | Not affected |
| Subscription vs school finance separation | Not affected. `plan_ref` is only a reference (§9.3 Table 17) |
| Deactivation never deletes data | Kept. Status changes never touch the school database (§9.10.1) |

## Findings

### A-1 — Non-blocking (confirmation): D-11 and §9.1–§9.9 are implemented as specified
- **Two database categories only (§9.2 Table 14, §9.2.1):** central plus one per school. No shard key, shard ranges or shard registry (§9, §9.1, §9.8).
- **Registry (§9.3 Table 17):** has a stable tenant identifier independent of host, connection/assignment information with no credentials in code, status, timestamps, and a subscription plan reference. Payment status (the second half of "subscription information") arrives with Prompt 26, and the remaining §9.10.7 Table 23 lifecycle fields arrive with Prompt 13 (OFF-01 is phased 05/13). This is acceptable.
- **Resolver per request (§9.1 flow, §9.3, §9.4, §18.1):** `TenantDatabaseResolver` re-reads the registry on every resolution and fails closed (404 for an unknown school, 403 for a refused status). The `tenant` connection has no host or credentials when no school is resolved, and a `beforeExecuting` guard rechecks the context on every statement.
- **Tenant-aware queues (§9.4, §23):** `TenantAware` carries only `tenantId` and re-resolves on handle. A job without context fails (AC4 and the queue isolation tests).
- **Provisioning is a registry/configuration operation, not a code change (§9.3, §9.4):** `TenantProvisioner` is idempotent and resumable.
- **Host move is a registry change (§9.7, §9.10.9, §23, TEN-10):** `RegistryAndResolverTest` "TEN-10" changes `tenant_databases.host` and the resolver connects to the new host.
- **Credentials (§9.3, §18.1, §8.4.1):** encrypted, never serialized, logged or audited (TEN-02 test).
- **Least privilege (IR-01):** separate runtime, provisioning and per-school MySQL accounts (AC3).

### A-2 — Non-blocking (confirmation): the status gate matches §9.10.1 Table 19 and §13.5
`ResolutionPurpose::Request/Job/Scheduler` allow Active and Cancellation Requested. This is correct: access is suspended only when Cancelled takes effect, and the registry then flips to Suspended (Table 19, rows 2–3).

Suspended is refused except for `SubscriptionOnly` (§13.5: "a school whose subscription is overdue can always view and pay its outstanding charges") and `Support`.

Archived, Pending Deletion and Deleted are refused for normal access (Table 19, "normal application access remains suspended"). Provisioning and Migration may open any school except a Deleted one, which is consistent with "the school's dedicated database is untouched" (§9.10.1). The request isolation tests prove all of this.

### A-3 — Non-blocking (condition C-1): `TenantStatus::allowedNext()` pre-empts a Prompt 13 decision on Pending Deletion
The transitions Active→{Cancellation Requested, Suspended}, Cancellation Requested→{Active, Suspended}, Suspended→{Active, Archived} and Archived→{Active, Pending Deletion} are consistent with §9.10.1, §9.10.3 and §13.5. `PendingDeletion => [Deleted]` is the problem.

The document lists "Pending Deletion" as a registry status (§9.10.7 Table 23, §9.10.9) but never maps it to a Table 19 stage. Two readings are possible:
- **Pending Deletion = the Final Deletion Warning stage (days 106–120).** Then D-23 (§9.10.6 Table 22) requires reactivation to be allowed "until the scheduled deletion timestamp, with platform approval and settlement of the cause of cancellation". That means Pending Deletion→Active must exist, behind an approval.
- **Pending Deletion = after the scheduled date, waiting for the §9.10.8 two-person approval.** Then the current table is right.

The code picks the second reading without saying so. There is no production caller yet (`ChangeTenantStatus` is used only by tests), so nothing is exposed today.

**Condition C-1:** ADR 0008 (and the `allowedNext()` docblock) must state that the transition table is a provisional IMPL-REC owned by Prompt 13. The Pending Deletion stage mapping must also be raised with AfroLandTech (Question 1 below). Prompt 13 must not build on the current table until that is answered.

### A-4 — Non-blocking: one "Suspended" status covers two different situations (existing Q-008)
Status gates and transitions treat non-payment suspension (§13.5) and Cancelled/Access Suspended (§9.10.1) the same way. This follows the document's single status value (§9.10.7), so it is not a deviation. Two consequences need follow-up:
- §13.5 says non-payment suspension "never blocks a legally required transfer or records release". Today a suspended sending school's users cannot log in to record consent, issue a code or release records.
- A non-payment-suspended school has no direct Suspended→Cancellation Requested path.

Both are already covered by open question Q-008 (needed by Prompt 13). Prompts 13, 26 and 28 must resolve them. No new question.

### A-5 — Non-blocking (confirmation plus one gap): the cross-tenant allow-list is exactly the four §9.2.1 services, and the per-service gates are defensible IMPL-REC
`CrossTenantService` has exactly Transfer Verification, Learner Identity, Reporting Aggregation and Subscription Sync, matching the §9.2.1 "Cross-school access rule". Each starts with an empty readable list (fail closed). Every call goes through `CrossTenantGateway`, one school at a time, audited in the platform log and the target school's log (§9.2.1 "audited", §10.9.5, §18.1). An unlisted name is refused and logged (SEC-04). AC5 locks both the list and the single caller.

Per-service status gates, labelled IMPL-REC in ADR 0008 row 8:
- **Transfer Verification in Suspended and Archived:** supported by D-27 (§9.10.6: unexpired codes stay verifiable during Grace and Retention) and §13.5 (non-payment never blocks a legally required transfer). Excluding Pending Deletion is harmless because codes expire after 30 days (§10.9.3).
- **Subscription Sync in Suspended:** required by §13.5 (a suspended school can always view and pay).
- **Learner Identity in Suspended:** a reasonable choice that stays within §9.2.1 and is not a product decision. Prompt 16 revisits it with Q-018.
- **Reporting Aggregation with normal access only:** a fail-closed default. The document does not say whether suspended or archived schools are counted in governance aggregates (§17.3, §13.5). This is a real gap (Question 2 below), needed by Prompt 34, not now.

None of these gates changes a confirmed decision.

### A-6 — Non-blocking (condition C-2): ForEachTenant and support access are correctly placed outside the four, but ForEachTenant needs a stated limit
Support access (§8.4, §8.4.1, §16.2 "sole exception … audited support access") and the scheduler loop are not normal-operation cross-tenant reads. Treating them, together with provisioning and migration, as named, audited platform-operation purposes in `ResolutionPurpose` follows the safe default (a) of Q-005 (Phase 0, needed by Prompt 05). ForEachTenant opens each school in its own context, refuses to run inside a school, and moves no data between schools.

The risk is that its closure can still write to the `central` connection. A future task could therefore copy school data into central records, which would bypass the Reporting Aggregation column allow-list (§9.2.1 "defined indicators only", §17.3).

**Condition C-2:** ADR 0008 row 11 must state that ForEachTenant work must not move school data into the central database or another school. Any school-to-central data flow must use one of the four services (or a Q-005 platform operation). Prompts 34/37 add an architecture or isolation test for this.

### A-7 — Non-blocking (condition C-3): the support-access limits are acceptable technical defaults, but they belong to Q-075
The 30-minute default and 120-minute maximum are config values labelled "technical defaults, not product values" (ADR 0008 row 14, `config/alt.php`). No price or legal value is invented, so this is acceptable. However, support-access duration, read/write scope and sensitive-module reach are an open AfroLandTech question (Q-075, Phase 0, needed by Prompt 07). Its safe default is: time-limited, reason required, **read-only**, never welfare/clinic/HR disciplinary, visible to the school.

The current implementation opens the school with the school's own MySQL user (full privileges on its schema), so "read-only" is not enforced yet. Nothing is exposed, because `platform.support-access` is undefined and every request is refused.

**Condition C-3:** ADR 0008 row 14 must cite Q-075 and state that 30/120 is replaced by AfroLandTech's answer. Prompt 07/12 must enforce read-only and the sensitive-module exclusions (or the answered Q-075 terms) before the ability is defined.

### A-8 — Non-blocking: 7-day failed-job retention is an acceptable technical default; check the failed-job content
`queue:prune-failed --hours=168` is an operational default with no product or legal meaning, and it is acceptable as IMPL-REC. `failed_jobs` lives in the central database. Payloads carry only `tenant_id` and record IDs (tested). However, the stored `exception` text can include SQL bindings from a `QueryException`, which may be school data. This conflicts in spirit with §9.2 ("the central platform database never holds academic, financial, or communication records belonging to a specific school"), although only transiently.

**Recommendation for the security-engineer, Prompt 38/39:** redact exception messages before storing failed jobs, or confirm that they contain no school values.

### A-9 — Non-blocking (confirmation): Decision D5-1 is consistent with governance
The Prompt 00 AC5 assertion (that `alt_central` and `alt_tenant_demo1`–`3` exist) is unchanged. Only the account that can see the school schemas changed, because IR-01 and Prompt 05 AC3 now forbid `alt_app` from seeing them. The change is recorded as an AfroLandTech answer in `docs/decisions/2026-11-27-prompt-05-decisions.md`. This satisfies `.claude/rules/00-governance.md` rule 6 and `.claude/rules/50-testing.md`: the test is not weakened, and the change is backed by a recorded decision. AfroLandTech still has to confirm the record when approving the PR, as the record itself says.

N5-2 (the Prompt 03 smoke test now asserts the reverse grant) is a non-acceptance test that was correctly inverted to match IR-01.

### A-10 — Non-blocking (condition C-4): a docblock cites a test file that does not exist
The `TenantDatabaseResolver::runForCrossTenantService()` docblock says the single-caller rule is "enforced by tests/Arch/CrossTenantGatewayTest.php". That file does not exist. The rule is enforced by `tests/Acceptance/Prompt05/Ac5CrossTenantAllowListTest.php`. **C-4:** correct the reference, or move the check into `tests/Arch/`.

### A-11 — Non-blocking (note): §18.1 versus §9.2.1 wording
§18.1 and §10.9.5 call the Transfer Verification Service "the only cross-tenant read path in normal operation", while §9.2.1 (Version 1.3) allows four. The implementation follows §9.2.1, which is the later and more specific rule, and the conflict is already recorded as Q-005. No new question.

### A-12 — Non-blocking (process): approving the ADR does not complete the prompt
AC6 fails until `docs/reviews/prompt-05-security-review.md` exists with "Open blocking findings: 0". `docs/evidence/PROMPT_05/` holds only the manual demo4 verification, and test and CI evidence is still to be stored. Under governance rule 6, Prompt 05 stays "In progress" until AC1–AC6 pass and evidence is stored. This review covers architecture compliance only.

### A-13 — Non-blocking (note): `tenants.key` is a third identifier
The permanent technical `key` (used for database names and storage paths) sits beside the internal `tenant_id` and the public school code (§8.5). It is an acceptable IMPL-REC for operator readability. It must never replace the school code as a user-visible or public identifier, and must not appear in public URLs (§8.5, §18.5 "no internal identifiers … in responses").

## Conditions (for ADR 0008 and follow-ups; none blocks acceptance)

| ID | Condition | Owner / when |
|---|---|---|
| C-1 | Mark `TenantStatus::allowedNext()` as a provisional IMPL-REC owned by Prompt 13. Do not build on Pending Deletion→Deleted-only until Question 1 is answered | Prompt 05 (ADR text), Prompt 13 |
| C-2 | ADR row 11: ForEachTenant never moves school data to central or to another school. Add an architecture/isolation test | Prompt 05 (ADR text), Prompts 34/37 (test) |
| C-3 | ADR row 14: cite Q-075. Enforce read-only and sensitive-module exclusions before `platform.support-access` is defined | Prompt 05 (ADR text), Prompts 07/12 |
| C-4 | Fix the nonexistent test reference in the resolver docblock | Prompt 05 |

## Questions for AfroLandTech

1. **Which stage of the §9.10.1 lifecycle is the "Pending Deletion" registry status (§9.10.7)?** If it is the Final Deletion Warning stage (days 106–120), D-23 requires reactivation from it (with platform approval and settlement). If it is the post-schedule wait for two-person approval (§9.10.8), no reactivation applies. Needed by Prompt 13.
2. **Are schools in Suspended status (non-payment or cancelled) and Archived status included in governance reporting aggregation and snapshots (§17.3, §8.6.3)?** The document is silent. Currently the Reporting Aggregation service is fail-closed to Active and Cancellation Requested schools only. Needed by Prompt 34.
