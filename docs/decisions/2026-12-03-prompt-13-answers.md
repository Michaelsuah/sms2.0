# Prompt 13 — AfroLandTech answers to Q-128 to Q-134 and the EV-01 evidence requirement

Date: 3 December 2026. Source: AfroLandTech, in the Prompt 13 session. Recorded for the programme. The architecture document is unchanged.

These answers confirm or refine the safe defaults applied in Prompt 13. Where they asked for new behaviour, the change is listed with the file and the test that prove it.

## Answers

| # | Answer (AfroLandTech) | Effect on the implementation |
|---|---|---|
| Q-128 | Only weekends are non-business days. Grace and retention periods are calendar days. | No change. `BusinessDays` already counts weekends only; `alt.lifecycle.public_holidays` stays empty. Grace (30) and retention (90) were already calendar days, frozen at cancellation. |
| Q-129 | One person may hold both `tenant.lifecycle` and `tenant.approve_deletion`, but may never act in both roles on the same deletion request. | No change. Already enforced per request: the requester can never approve, and one person records at most one decision per request (`DeletionWorkflow::decide`, AC3). |
| Q-130 | Keep the three-person deletion: requester, first approver and second approver, all different people. | No change. The submit step remains (ADR 0018 §8). The IMPL-REC label now records AfroLandTech's confirmation. |
| Q-131 | A school cannot withdraw a cancellation AfroLandTech started; only AfroLandTech reverses it. The school may submit a reactivation request. An authorized school administrator may withdraw a cancellation the school itself requested. | Withdrawal rule unchanged (S13-2). **New:** in-app school reactivation request (closes P13-F8; OFF-03 Done), see below. |
| Q-132 | Only approved manual exports can be downloaded. Nightly and pre-deletion backups are never downloadable through ordinary interfaces. The exceptional raw database export process under §19.1 is preserved. | No change. `ExportDownloads::requireDownloadable` and the backup agent's staging query already apply it. The raw export to schools stays disabled until EV-16 (D-47); the exceptional manual export by authorized platform users (D-45, D-46) is the preserved §19.1 process. |
| Q-133 | After cancellation, only authorized school staff may sign in, with restricted access. Students and parents cannot. Normal school operations are disabled. All access ends after permanent deletion. | No change. Staff use the Offboarding resolver purpose (restricted page); students and parents use subscription-only; every purpose is refused for a Deleted school (A-3 test, AC3). |
| Q-134 | Three categories. **Category 1:** operational data with no legal or contractual retention obligation, deleted. **Category 2:** records under legal or contractual retention, AfroLandTech financial and subscription records, and deletion approval and audit evidence, retained with restricted access, stored centrally. **Category 3:** encrypted backups under the backup retention policy, never downloadable. A table-level deletion and retention manifest is required. Records whose legal retention is unverified are not permanently deleted. | **New:** per-table `retention_verified` flag; unverified Category 1 is kept (`retained_unverified`). Table-level manifest in the evidence package. See below. |
| EV-01 (evidence) | A permanent, immutable deletion evidence package, stored centrally, that survives deletion of the tenant database. It contains the cancellation history, approvals, backup reference, data classification, deletion manifest, deleted and retained records, execution timestamp, file and database verification, failures and the final audit reference. Permanent deletion fails safely if required evidence or approvals are missing. | **New:** `deletion_evidence_packages` (append-only), `DeletionEvidence` precheck and record. See below. |

## Clarifications chosen in the session (all "Recommended")

1. **Where the school's Category 2 tables live: keep D13-4.** The school's own Category 2 tables (its audit log, approvals, numbering, and academic records while EV-01 is open) stay in its locked database, the restricted archive. Central Category 2 is AfroLandTech's subscription and financial records (already central) and the new evidence package. Moving tenant Category 2 rows into the central database is not done: it would put school data in the central database (§9.2.1).
2. **Unverified retention: a verified flag per table.** Every Category 1 entry in `config/data_classification.php` states `retention_verified`. Only verified tables and file classes are purged. Verified now (technical data with no record value): `idempotency_keys`, `recovery_codes`, `user_sessions`, `password_resets`, `mfa_factors`, `account_activations`, `permissions`, `setup_checklist_items`. Kept until EV-01 confirms them: `users`, `roles`, `user_roles`, `role_permissions`, `assignments`, `assistant_sponsor_grants`, `login_events`, `file_objects`, `school_settings` and the school's files (`files:school`). Setting a flag to `true` is a reviewed configuration change once AfroLandTech's legal answer covers that table.
3. **School reactivation request: built now.** OFF-03 becomes Done.

## What changed

- **Migration** `database/migrations/central/2026_12_04_000002_add_deletion_evidence_and_school_reactivation.php`:
  - `data_classifications.retention_verified`;
  - `deletion_evidence_packages`: one per request; canonical JSON text exactly as hashed, with its SHA-256; append-only triggers;
  - `school_reactivation_requests`.
- **Classification** (`DataClassifications`): `treatment()` returns `retained_unverified` for an unverified Category 1 object; the summary lists purged and unverified objects; `sync()` stores the flag. Arch test: every Category 1 entry must state the flag.
- **Evidence** (`Deletion/DeletionEvidence`):
  - `precheck()` runs before anything is removed. It requires the cancellation and scheduled deletion dates, the lifecycle history, the requester and reason, the classification snapshot, both approvals, and a successful pre-deletion backup with checksum, run and storage reference. If anything is missing, the request fails and nothing is removed.
  - `record()` runs inside the transaction that marks the school Deleted. It builds the document, refuses an incomplete one (the school is then not marked Deleted and the request is resumed later), and stores it with its SHA-256. The package references the final `tenant.deleted` audit event.
  - The deletion request page shows the package (recorded time, format, hash).
- **School reactivation** (`TenantLifecycle::requestReactivationBySchool`, `declineSchoolReactivation`):
  - Who: a school user who may request cancellation (`subscription.request_cancellation`).
  - When: the school is Suspended or Archived, before its scheduled deletion, one pending request at a time.
  - AfroLandTech then reactivates (direct or late, D-23 and D13-2 unchanged), which completes the request, or declines it with a reason.
  - The scheduler expires pending requests once the school reaches Pending Deletion.
  - Screens: the school's offboarding page and the platform lifecycle page.

## Acceptance tests changed (following Q-134, none weakened)

- **AC3** (`tests/Acceptance/Prompt13/Ac3AuthorizedDeletionTest.php`): `users`, `file_objects` and the school's files are now **kept** as `retained_unverified`; a verified table (`permissions`) is still purged and verified empty. The test also checks the evidence package and its hash. Every original assertion on approvals, backup, audit, account lock and Category 2 is unchanged.
- **AC5** (`Ac5ExportDeletionIsolationTest.php`): school B's file snapshot is taken just before its deletion (after its own export). The test asserts that B's files are unchanged, which Q-134 requires while `files:school` is unverified, and that schools A and C are untouched.
- **`ReviewFindingsTest`**, tests C13-1 and A-5: these tests are about purging, so they mark the tables they purge as verified in their own configuration.

## Still open

- **EV-01 (legal retention periods):** still open. Until it is answered, academic records, Category 2 and unverified Category 1 are never deleted.
- **P13-F12 (retention clock for Category 3 backups):** still waits for EV-01.
