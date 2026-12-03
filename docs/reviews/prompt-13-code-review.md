# Prompt 13 — Independent code review (code-reviewer)

- **Scope:** uncommitted working tree on `prompt/13-tenant-lifecycle` against `HEAD` (155b23c, the Prompt 12 merge). The local `main` ref is stale (5c72433), so `git diff main` also shows Prompt 12; this review used `git diff HEAD` plus the untracked Prompt 13 paths. Out of scope: `.claude/skills/run-demo/`, `DemoAccountsCommand` with its test, and the matching `IdentityServiceProvider` change.
- **Requirements:** OFF-01 to OFF-08, EXP-01 (Prompt 13 part), TEN-06.
- **Architecture:** §9.10.1–§9.10.9, §13.5, §15.6, §19.1, §33.2, §33.6. Decisions D-20 to D-27, D-45 to D-47, D-60, D5-2, D13-1 to D13-4. ADR 0018.
- **Reviewer:** code-reviewer agent. Read-only; no code was changed.
- **Tests:** none were run by the reviewer. The full suite was already running in another session. The judgements below come from reading the code and the tests.

## Verdict: REQUEST CHANGES

There is 1 blocking finding (C13-1). A deletion that fails part-way leaves Category 1 data purged with no `deletion_audit` record. It is then marked `failed` with a message that says nothing was deleted, and the only way forward takes a new "pre-deletion" backup of a database that is already purged.

The rest of the work is careful:

- The D-20 timeline is frozen on the tenant row and 120 is asserted, never 134.
- D-22 runs inside the cancellation transaction, and a rollback test proves it.
- The two-person deletion is checked when each decision is made and checked again at execution.
- Downloads use an atomic conditional `UPDATE` claim, a token stored only as a hash, a per-user binding, a checksum re-check and a 404 for every refusal.
- Raw export is honestly disabled.
- The acceptance tests assert real outcomes: row counts, per-table checksums of other schools, a locked MySQL account and immutable audit tables.

## §33.2 foundation check

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational data in the central DB | PASS. Lifecycle, approvals, the export history and download records are central registry and platform data (§9.10.7, §19.1). The structured export ZIP lives in the school's own storage. |
| Codes/IDs permanent strings | PASS. ULIDs and the school code are used; nothing is renumbered. |
| Issued documents immutable; audit append-only | PASS. `deletion_approvals` and `deletion_audit` have triggers, and the tests try UPDATE and DELETE. |
| Authorization server-side (role + permission + scope + feature) | PASS. `LifecycleAuthority` is called inside every service method. Livewire screens re-authorize, and lookups are bound to the school code (`job()`, `decideReactivation`). |
| Four domains | PASS. The routes are in `tests/Authorization/matrix.php`. |
| Billing vs school finance | N/A. |
| No binaries in MySQL | PASS. Bundles and ZIPs are on disk or in FileStore. |
| Deactivation never deletes | PASS. D-22 suspends publications and keeps their payloads. |
| No invented values / EV gates | PASS. The holiday list is empty (Q-128), EV-01/EV-24 keep Category 2 and academic records, EV-16 disables raw export, and the notifier is `pending_engine`. See C13-9 for the UI wording. |

## Findings

### C13-1 — BLOCKING — A deletion that fails part-way purges data without a deletion audit, and cannot be resumed honestly

- **Where:** `app/Modules/TenantLifecycle/Deletion/ExecuteTenantDeletion.php:285-299` (the try/catch and the verification check) and `:424-432` (`fail()`).
- **Scenario:**
  1. `purgeDatabase()` deletes every Category 1 table. Then `purgeFiles()` throws (disk error, permissions), or the post-deletion verification fails. Either way `fail()` sets the request to `failed`, with the message "Deletion stopped … Nothing is reported as deleted; run it again".
  2. The rows are already gone, and no `deletion_audit` row records them. `failed` is not in `DeletionRequest::OPEN`, so the scheduler never dispatches the request again.
  3. The only way forward is `raiseAgain` → `submit`. That queues a NEW pre-deletion backup, of the already-purged database. It also overwrites `tenants.pre_deletion_export_id` with it, so the registry now points at an empty backup.
  4. The second run's audit entries show `rows_before = 0` for every table.
- **Why it matters:**
  - §9.10.7 requires a "Deletion audit log: immutable record of what was deleted, when, under what approval".
  - §9.10.5 and §9.10.7 require a "School database backup reference": a pointer to the pre-deletion backup.
  - Governance rule 4 forbids messages that misstate what happened.
- **Fix:**
  - Write a `deletion_audit` row per object as soon as that object is purged, outside the final transaction. Alternatively, write the purge results to the request before the next step.
  - Leave a request whose purge has started in `executing`, not `failed`, so it resumes with the same approvals and the same backup. Purging is idempotent, so a resume is safe.
  - Keep `failed` only for the checks that run before any purge: approvals, backup, and an unclassified table.
  - Never let a later request replace `tenants.pre_deletion_export_id` once a purge has started.
  - Add a test where `purgeFiles` throws after the database purge.

### C13-2 — SHOULD-FIX — Nothing stops two executions of the same deletion from running at once

- **Where:**
  - `ExecuteTenantDeletion.php:257-283`: the row lock is released before the work starts, and `approved`/`executing` are both accepted without a compare-and-set.
  - `LifecycleScheduler.php:84-87`: every `executing` request is dispatched again every hour.
  - `ExecuteTenantDeletionJob.php:459-461`: `timeout = 3600` on the default queue, while `config/queue.php` sets redis `retry_after = 90`.
- **Scenario:** A deletion that runs longer than an hour, or a second queue worker (production systemd units), runs the purge twice in parallel. The second run records `rows_before = 0` and then fails on the `Deleted → Deleted` transition. `retry_after = 90` is lower than the job timeout, so Laravel re-reserves the job while it is still running, which fills `failed_jobs`. A 1-hour job on the `default` queue also blocks every other job behind a single worker.
- **Fix:**
  - Claim the request atomically, for example with `UPDATE … SET status='executing', started_at=… WHERE id=? AND status='approved'`, plus a heartbeat or `Cache::lock("tenant-deletion:{id}")` held for the whole run.
  - Re-dispatch `executing` only when it is stale.
  - Give the job its own queue with `retry_after` higher than its timeout. Prompt 12 C12-1 has the same pattern.

### C13-3 — SHOULD-FIX — Pending Deletion can be raised without the final warning ever having been sent

- **Where:** `LifecycleScheduler.php:73-79`. The Pending Deletion step does not check `final_warning_sent_at`.
- **Scenario:** The warning step for one school throws (it is caught by `safely`), or the scheduler is down past both day 106 and day 120. The school reaches Pending Deletion and a deletion request with no final warning, or with the warning issued in the same tick.
- **Why it matters:** §9.10.1 says the final warning prompts "a final data-export opportunity". §9.10.6 row 1 says Category 1 deletion follows §9.10.2 "after the school has been offered exports". D-20 still holds as long as the date does not move.
- **Fix:**
  - Require `final_warning_sent_at IS NOT NULL` for the Pending Deletion step. Raising the request later in a degenerate case does not move the scheduled date.
  - Alternatively, refuse `submit` until the warning was sent.
  - Add a test that skips the day-106 tick.

### C13-4 — SHOULD-FIX — Publishing for a cancelled school bypasses D-22, and restoring then yields two live versions

- **Where:**
  - `app/Support/Publication/Publisher.php` `publish()` and `withdrawCurrent()`, which only look at `Published` rows.
  - `switchSubject()` (restore).
- **Scenario:**
  1. While the school is cancelled, any caller of `publish('school_website', school/<code>, …)` creates a new `Published` row. The cancelled school's content is public again.
  2. On reactivation, `restoreSubject` turns the old `Suspended` row back into `Published` too, so the same type has two current publications.
- **Why it matters:** Prompt 33 will be the caller. D-22 / §15.6 say "must not continue to display normal school content".
- **Fix:**
  - In `publish()`, when the subject has `Suspended` rows, either refuse or store the new version as `Suspended` and retire the older suspended one.
  - In `restoreSubject`, restore only the newest row per type.
  - Add a test.

### C13-5 — SHOULD-FIX — A structured export that stops in `running` blocks the school's exports for ever

- **Where:**
  - `app/Modules/TenantExport/Structured/StructuredExports.php:58` (refuses while any `queued`/`running` row exists) and `:79-82`.
  - `StructuredExportJob.php`: no `failed()` handler.
- **Scenario:** The worker is killed or times out during `generate()`. The row stays `running`, every new request says "already being prepared", and `exports:expire` never touches it. This blocks the §9.10.5 export offer during grace and at the final warning: the school's last chance to take its data.
- **Fix:**
  - Add `failed(Throwable)` to mark the row `failed`.
  - Treat `queued`/`running` rows older than the job timeout plus a margin as stale, both in `request()` and in `exports:expire`.
  - Add a test.

### C13-6 — SHOULD-FIX — The pre-deletion backup is taken at submission, not "immediately before Permanent Deletion executes"

- **Where:** `DeletionWorkflow::submit` (l. 95-100) and `ExecuteTenantDeletion` (l. 275-281). The execution checks only `succeeded`; it never checks the backup's age.
- **Why it matters:** §9.10.5 says "takes a backup … immediately before Permanent Deletion executes". Approvals can take days or weeks. The school is archived, so data changes are unlikely. But `ResolutionPurpose::Migration` and `Provisioning` still allow schema changes until Deleted, and ADR 0018 does not record this deviation as [IMPL-REC].
- **Fix (choose one):**
  - Queue the backup when the second approval completes.
  - Have the execution refuse a backup older than N hours, or older than the last tenant migration, and request a fresh one.
  - Record the choice as [IMPL-REC] in ADR 0018 §8.

### C13-7 — SHOULD-FIX — UI and notice wording says the school "is notified" while external delivery is `pending_engine`

- **Where:**
  - `LifecyclePage::requestCancellation` success text ("The school's administrators and Principal are notified and offered their data export").
  - `ExportsPage::approve` ("The school is notified unless …").
- **Why it matters:** Until Prompt 18 (P13-F1) the notice is in-app only, on the school's offboarding page. Staff will assume an SMS or email went out. D-46 "within one business day" is not met for a school that does not sign in. This is the same class of finding as C12-7 (governance rule 4).
- **Fix:** Use wording such as "Recorded as an in-app notice for the school; external delivery arrives with Prompt 18. Contact the school yourself if it is urgent." Show the `due_by` and `external_delivery` state on the platform notice log.

### C13-8 — NIT — The self-approval check reads the caller's model, not the locked row

- **Where:** `DeletionWorkflow::decide` l. 120 (also `decideLateReactivation` l. 264 and `RetentionAgreements::decide` l. 366).
- **Scenario:** A model loaded while the request was still `raised` has `requested_by = null`, so the check is skipped. The transaction then accepts the request because it is `awaiting_approval`.
- **Mitigations:** Livewire re-fetches the model on each request. `validApprovals()` refuses at execution when the requester is among the approvers.
- **Fix:** Repeat `hash_equals($locked->requested_by, $by->id)` inside the transaction, refusing there. The refusal audit outside the transaction can stay.

### C13-9 — NIT — The download token travels in the URL path

- **Where:** `routes/lifecycle.php` (`/exports/download/{download}/{token}`).
- **Why it matters:** The token ends up in reverse-proxy access logs and in browser history. The risk is low: the token is single-use, valid for 15 minutes, bound to the user, and needs MFA and `tenant.export`.
- **Fix:** Exclude the path from nginx access logs (Prompt 39), or exchange the token with a POST.

### C13-10 — NIT — Pre-deletion (Category 3) backups never age out

- **Where:** `infra/backup/lib/dump.sh` `forget_by_policy` and `downloads.sh:131-133`. Neither applies a policy to pre-deletion exports.
- **Why it matters:** §9.10.4 Category 3 says these backups "age out naturally under AfroLandTech's backup-retention policy". Keeping them for ever is safe, but it is not the documented behaviour.
- **Fix:** Record a follow-up and an open question for the retention period. Do not invent one.

### C13-11 — NIT — `lockAccount` runs before the final central transaction

- **Where:** `ExecuteTenantDeletion.php:301-303`.
- **Scenario:** If the final transaction fails, the school's MySQL account is locked while the school is still Pending Deletion. A resume, once C13-1 and C13-2 are fixed, completes it, so the only harm is ordering.
- **Fix:** Note this in the runbook. The final order can stay as it is.

### C13-12 — NIT — Smaller items

- **(a) Archive status:** At Archived, only `tenants.archive_status` changes. `tenant_databases.status` stays Ready until deletion. §9.10.1 says "database is moved to an archive status". The registry field arguably satisfies §9.10.7; mention this in ADR 0018.
- **(b) Effective date:** `LifecyclePage::requestCancellation` refuses an effective date of today, because `startOfDay` is in the past. Allow today, or explain the rule in the form.
- **(c) Download size:** `StructuredExports::download` reads the whole ZIP into memory. Stream it instead (with P13-F6).
- **(d) Expired manual exports:** `expire_manual_exports` uses `restic forget` without `prune`. The bytes stay until the weekly prune. §19.1 says "expired files are deleted". Note the up-to-7-day lag in the runbook.

## Tests (focus: do they assert the requirement?)

- **AC1** freezes time and asserts: 120 (and not 134), day 29/30 Archived, day 105 h23 with no warning, the warning on day 106 with an unchanged date, idempotent ticks, and day 119/120 Pending Deletion with only a request. It also covers the frozen timeline after a configuration change, D-25 with a different Super Administrator, both D-23 paths including expiry at the timestamp, and D13-3 for both school and foreign users. These are strong tests.
- **AC2** proves atomicity by making the last write (the notice) fail and asserting that status, dates, website, directory, publications and the audit trail are all rolled back. It also checks that the restore brings back the same publication ids and payloads.
- **AC3** covers: the requester refused (audited), neither capacity refused, one person once only, a second Super Administrator refused for the approver place, rejection, append-only approvals, waiting for the backup, a failed backup stopping the deletion, an unclassified table refused, Category 1 purged and Category 2 kept, the resolver refusing every purpose, the MySQL account locked, and immutable `deletion_audit`.
- **Missing:** partial failure (C13-1), concurrency (C13-2), a skipped warning (C13-3), publishing while suspended (C13-4), and a stale structured export (C13-5).
- **AC4/AC5/Isolation** compare per-table checksums and files of schools A and C before and after B is exported and deleted. They also test HTTP 404 for another school's structured export and per-user download links.
- No test is skipped or weakened. I found no TODO, FIXME or NotImplemented in the delivered paths. The placeholders (`pending_engine`, documents in the export, raw release) are labelled with their owning prompt or EV item.
