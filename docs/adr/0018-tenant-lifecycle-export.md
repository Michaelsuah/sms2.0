# ADR 0018 — Tenant lifecycle, offboarding, retention, authorized deletion and tenant database export

- Status: Proposed (Prompt 13).
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document does not fix is marked **[IMPL-REC]**.
- **Date:** 2 December 2026 (Prompt 13). Session decisions D13-1–D13-4: `docs/decisions/2026-12-02-prompt-13-decisions.md`.
- Requirements: OFF-01 to OFF-08, EXP-01 (Prompt 13 part), TEN-06 (exports and deletion). Sections §9.10.1–§9.10.9, §13.5, §15.6, §19.1, §26.2; decisions D-20 to D-27, D-45 to D-47, D-60.

## 1. Context

§9.10 defines the lifecycle of a school on the platform (Table 19), the D-20 timings (30-day grace, 90-day retention, final warning in days 106–120, deletion on day 120), the D-22 public behaviour, D-23 reactivation, the §9.10.4 data classification and the §9.10.8 two-person deletion. §19.1 defines the tenant database export pipeline with D-45 (two people for manual exports), D-46 (notify the school within one business day unless suppressed) and D-47 (no raw export to schools until EV-16). Prompt 05 built the six statuses and the resolver status gate; Prompt 11 built the export pipeline core and the backup agent. Prompt 13 adds the timed lifecycle and the remaining controls.

## 2. Modules and data placement (central unless stated)

| Where | What |
|---|---|
| `app/Modules/TenantLifecycle` | Lifecycle actions, scheduler, notices, public presence (D-22), capabilities, classification registry, deletion workflow and execution, platform and school screens |
| `app/Modules/TenantExport` | Manual exports (D-45/D-46), encrypted single-use downloads (D13-1), raw export release (disabled, D-47), structured self-service export (§9.10.5) |
| `tenants` (new columns) | Cancellation request (when, by, category, reason, effective date), `cancelled_at`, frozen `grace_days` / `retention_days` / `final_warning_days`, computed `grace_ends_at` / `final_warning_at` / `scheduled_deletion_at`, `final_warning_sent_at`, `archive_status`, `website_status`, `directory_status`, `pre_deletion_export_id`, `deletion_completed_at` (§9.10.7) |
| `retention_agreements` | D-25 per-school periods: signed reference, requested by a `tenant.lifecycle` holder, approved by a different Platform Super Administrator |
| `tenant_lifecycle_notices` | D-24 stage notices with the export offer flag, the D-46 due time and suppression |
| `reactivation_requests` | D-23 late reactivation (D13-2) |
| `data_classifications` | Synced copy of `config/data_classification.php` (§9.10.4) |
| `deletion_requests`, `deletion_approvals` (append-only), `deletion_audit` (append-only) | §9.10.8 / §9.10.9 |
| `tenant_export_downloads` | D13-1 staged encrypted bundles and single-use links |
| `structured_exports` | §9.10.7 export event log of the structured export; the ZIP is in the school's own storage |
| `export_jobs` (new columns) | `reason_category`, `notice_suppressed`, `approval_request_id`, `approved_at` |
| Publication store | New status `suspended`: withdrawn from public view, payload kept for restore |

## 3. Lifecycle (§9.10.1, D-20)

- Active → Cancellation Requested (normal access; withdrawable) → **Cancelled**: status Suspended with `cancelled_at`. Grace ends: Archived. Final warning on day 106. Day 120: Pending Deletion and a deletion **request**. Deleted only after the two-person approval. A school suspended for non-payment (§13.5) can also be cancelled; it stays Suspended.
- **Timings are configuration** (`alt.lifecycle.*`): 30 + 90, warning 14 days before deletion. The total is 120, never 134 (a test asserts both). An approved D-25 agreement replaces them for one school.
- **[IMPL-REC] Frozen at cancellation.** The periods and the three dates are written onto the tenant row when Cancelled takes effect. Later configuration changes never move a running timeline; the warning never moves the date.
- **[IMPL-REC] Hourly scheduler** `lifecycle:tick`: due cancellations, grace end, final warning, deletion request, expiry of late reactivation requests, re-dispatch of approved deletions. One school per transaction with a row lock and a re-check of the condition, so a failure in one school never stops the others and a tick can run twice safely.
- **Who may cancel (D13-3).** Platform: `tenant.lifecycle` (request, withdraw, confirm, set a date). School: the new individually granted, MFA permission `subscription.request_cancellation` (catalog v4), for its own school, request or withdraw only; AfroLandTech sets the effective date.
- **Reactivation (D-23).** Direct (by `tenant.lifecycle`) for non-payment suspension and during grace and retention before the warning. After the warning starts (D13-2): requested with a settlement reference, approved by a different Platform Super Administrator before the scheduled timestamp; the request expires at that timestamp. Reactivation clears the whole timeline and restores the public pages.

- **[IMPL-REC]** A D-25 agreement must be approved by a Platform Super Administrator who is not its requester (the D-60 maker-checker rule applied to a contractual change). Agreements set grace and retention; the final warning period per agreement (§9.10.2) is follow-up P13-F7. A school's reactivation request is made to AfroLandTech and recorded by a platform user (in-app request: P13-F8).
- **[IMPL-REC]** A school may withdraw only a cancellation it requested itself and may give only the categories "the school asked to leave", "the school closed or merged" and "other" (Q-131).

## 4. Public deactivation (D-22)

`PublicPresence::deactivate` runs **inside the cancellation transaction**: `website_status = holding`, `directory_status = inactive` with the label "Not currently active on the AfroLandTech platform", and every current publication of subject `school/<code>` moves to `suspended`. Any failure rolls all of it back (test AC2). Restore puts the same approved payloads back. While a subject is suspended, a newly approved version is stored as suspended too and replaces the suspended one of its type, so nothing becomes public early and restore brings back exactly one version per type. Prompt 33 renders the holding page and the label from `PublicPresence::state()`, which answers unknown codes the same way (no enumeration).

## 5. Restricted access while offboarding

- New resolver purposes **[IMPL-REC]**: `Offboarding` (Active, Cancellation Requested, Suspended, Archived) and `Deletion` (Pending Deletion only). `SubscriptionOnly` is unchanged.
- **[IMPL-REC, Q-133]** Staff sign-in, staff identity pages and `school/offboarding` use `tenant:offboarding`; students and parents keep the subscription-only gate, so they never sign in to an Archived school (Table 19 "login access suspended"); staff of a cancelled school reach only the restricted offboarding page; every other school route keeps the normal gate, so a cancelled or archived school reaches only its notices, its structured export, the parent notice template and its sessions (tested).
- `LifecycleCapabilities` states what stays available (§9.10.6, D-26, D-27) for Prompts 26 (subscription), 27 (document verification, "issuer no longer active") and 28 (verify unexpired transfer codes, issue none).

## 6. Notices (D-24, D-46)

`LifecycleNotices::record` writes the notice in the same transaction as the event, with the audience (School Administrator, Principal), the export offer at Cancellation Requested, Cancelled and Final Warning (§9.10.5), and `due_by` = the same time on the next business day (`BusinessDays`; weekends and `alt.lifecycle.public_holidays`, Q-128). It is handed to `LifecycleNotifier` after commit. **Until the Notification Engine (Prompt 18) rebinds the notifier, external delivery is `pending_engine` (P13-F1): the notice is shown in-app on the school's page only.** Notices for a legal hold or security investigation are `suppressed`, never handed on and never shown to the school.

## 7. Data classification (§9.10.4)

`config/data_classification.php` classifies every tenant table (`table:<name>`), school file storage (`files:school`) and backups (`backups:school`, Category 3). `tests/Arch/DataClassificationTest.php` scans every tenant migration and fails for an unclassified table (with a negative control) or a stale entry. Category 2 now: `migrations`, `audit_events`, `approval_requests`, `approval_decisions`, `document_number_patterns`, `student_id_sequences`. Later prompts classify their own tables when they add them. Entries may flag `academic_record`; while EV-01 or EV-24 is open, deletion of academic records is blocked in every environment except the explicitly non-production `local` and `testing` (fails closed) and the deletion screen says so. **[IMPL-REC]** Each file class names its folder (`path`) below the school's storage root; the deletion refuses to purge a folder that contains a retained class.

## 8. Permanent deletion (§9.10.8, D-21, D13-4)

1. The scheduler raises the request (never deletes), and only once the final warning was sent.
2. A `tenant.lifecycle` holder submits it with a reason; this queues the **pre-deletion backup with files** through the one export pipeline and stores the classification summary. That person is the requester.
3. Two different people who are not the requester decide: one in the capacity of Platform Super Administrator, one as holder of `tenant.approve_deletion`. **[IMPL-REC]** D-21 needs two capacities, which the single-permission D-60 framework cannot express, so decisions are kept in the append-only `deletion_approvals` table with the framework's rules (no self-approval, refused outside any transaction so the audit entry and security alert persist; one decision per person; rights checked at decision time). One rejection rejects; a new request can be raised.
   **[IMPL-REC] The submit step (Q-130).** §9.10.8 names two approvers; the implementation adds a human submit step, so three people are involved. This is stricter than D-21. The requester's review and the classification snapshot are recorded on the request.
4. Execution on the queue or CLI only (`ExecuteTenantDeletion`, D5-2), one run per request at a time (cache lock longer than the job timeout): re-checks the approvals and Pending Deletion; waits while the backup runs; stops if it failed; **[IMPL-REC]** takes the pre-deletion backup again when it is older than `alt.lifecycle.pre_deletion_backup_max_age_hours` (24 h), so the backup is taken "immediately before Permanent Deletion executes" (§9.10.5) even when the approvals took days; opens **only that school** with purpose `Deletion`; refuses if the database holds a table the registry does not know, or a retained file class lies inside a purged folder; **stores the inventory (rows and files per object) before the first row is removed** (`purge_started_at`); purges Category 1 rows (schema kept) and each Category 1 file class's folder; verifies every purged table is empty and retained ones unchanged; stores that verification and locks the school's MySQL account (`TenantProvisioner::lockAccount`, the only class allowed to use the provisioning connection; `account_locked_at`); then in one transaction writes the immutable `deletion_audit` (counts from the inventory), sets the database Archived and the school Deleted (`archive_status = retained_archive`). A refusal before the purge fails the request; after the purge started the request stays `executing` with the error and the hourly scheduler resumes it (a run after the account lock only completes the record). The backup reference never changes once the purge started.
5. **D13-4:** the school database stays as the restricted archive with Category 2 (and academic records while EV-01 is open). The resolver refuses every purpose for a Deleted school; only the provisioning account (operators, audited runbook) can read it.

## 9. Tenant database export (§19.1, D-45–D-47, D13-1)

- **Manual exports** (`ManualExports`): `tenant.export` holder, reason category from `alt.tenant_export.reason_categories` **[IMPL-REC: the list of categories]**, a reason of at least ten characters, and an optional shorter expiry. §19.1: without one the export follows the backup retention policy (ADR 0014 B11: manual exports are never pruned automatically; an operator removes them); **[IMPL-REC]** a set expiry is 1–14 days. The job is `pending_approval` and a D-60 approval request (`ManualTenantExport`) is opened; a `tenant.export_approve` holder who is not the requester approves; only then is the job `queued` for the agent, which still refuses a manual job without a distinct approver (Prompt 11 defence in depth).
- **D-46 notice** on approval, due next business day, suppressed for `legal_hold` and `security_investigation`.
- **Downloads (D13-1):** **[IMPL-REC, Q-132]** only an approved manual export can be downloaded, only by the person who requested it (the approver is someone else, D-45, and the school had its D-46 notice), never for a Deleted school; scheduled and pre-deletion backups are never downloadable. Checked at request, link issue and claim, and again by the agent. The requester asks; the backup agent (`alt-backup downloads`) reads the artefacts back from the encrypted repository, checks the dump against its recorded SHA-256, builds `payload.tar` (dump, optional `files.tar`, manifest) and encrypts it to **AfroLandTech's export public key** (AES-256-CBC with PBKDF2-SHA256 from a random passphrase; the passphrase and the payload hash are wrapped with RSA-OAEP-SHA256, key ≥ 3072 bits). The bundle goes to `storage/app/platform-exports/<id>.tar` with its SHA-256 and the key fingerprint. The private key never touches a server. The requester gets a 15-minute link (only the token hash is stored); the link is claimed atomically before a byte is sent, the checksum is re-checked, the staged copy is deleted after sending; refusals are 404. `exports:expire` deletes copies not fetched in time.
- **Expiry:** `alt-backup expire-exports` removes manual exports past `expires_at` from the repository and records the expiry.
- **Raw export to schools: disabled** (`RawExportRelease::enabled()` is false; an attempt is refused and audited) until EV-16.
- **Structured self-service export** (§9.10.5): `export.data` holder in the school; a queued job (purpose Offboarding) builds one ZIP of CSV files (one per dataset, explicit column lists) with `manifest.json` (row counts, SHA-256 per file) through `ReportOutput::archive` (the single export service, ADR 0007, with a new `CsvWriter` that neutralises spreadsheet formulas). Stored in the school's own storage, available 7 days **[IMPL-REC]**, every request, generation and download logged. Generated documents join when Prompt 27 stores them (P13-F3).

## 10. Consequences

- Lifecycle dates are reproducible from the tenant row and the history alone.
- No automatic deletion path exists; deletion needs three people, a successful backup and a classified schema.
- Without the export public key, downloads fail closed; backups and exports still run.
- Follow-ups P13-F7 to P13-F12 come from the independent reviews (docs/evidence/PROMPT_13/REVIEW_RESOLUTION.md).
- Follow-ups: P13-F1 notifier → Prompt 18; P13-F2 holding page and directory label rendering → Prompt 33; P13-F3 documents in the structured export → Prompt 27; P13-F4 raw export release workflow after EV-16; P13-F5 capabilities consumers → Prompts 26/27/28; P13-F6 streamed CSV generation for very large datasets (currently in memory per dataset).
