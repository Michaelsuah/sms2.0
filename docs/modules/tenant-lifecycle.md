# Module: Tenant lifecycle and tenant export

Prompt 13. `app/Modules/TenantLifecycle`, `app/Modules/TenantExport`, `infra/backup/lib/downloads.sh`. Design: ADR 0018. Decisions: `docs/decisions/2026-12-02-prompt-13-decisions.md`. Runbook: `docs/runbooks/offboard-a-school.md`. Requirements: OFF-01 to OFF-08, EXP-01.

## Lifecycle at a glance

| Day | Status | What happens |
|---|---|---|
| — | Active → Cancellation Requested | Normal access; export offered; withdrawable |
| 0 | Suspended (Cancelled) | Access suspended; website holding page; directory Inactive (same transaction); dates frozen; export offered |
| 30 | Archived | Grace over; retention period; restricted offboarding page still opens |
| 106 | Archived | Final warning (export offered again); late reactivation needs a second Super Administrator |
| 120 | Pending Deletion | Deletion request raised; nothing deleted |
| after approvals | Deleted | Verified Category 1 purged, unverified Category 1 and Category 2 kept (restricted archive), account locked, evidence package stored centrally |

Timings: `config/alt.php` → `lifecycle` (`grace_days` 30, `retention_days` 90, `final_warning_days` 14). Per school only by an approved agreement (D-25).

## Main classes

| Class | Role |
|---|---|
| `Actions/TenantLifecycle` | Request/withdraw/confirm cancellation, non-payment suspension, reactivation, late reactivation |
| `Actions/LifecycleScheduler` (`lifecycle:tick`) | Applies due stages, one school per transaction |
| `Actions/RetentionAgreements` | D-25 agreements |
| `Public/PublicPresence` | D-22 deactivate/restore through the publication store; `state()` for Prompt 33 |
| `Public/LifecycleCapabilities` | What works while suspended (Prompts 26/27/28) |
| `Notifications/LifecycleNotices` | D-24/D-46 notices; `LifecycleNotifier` (log until Prompt 18) |
| `Classification/DataClassifications` | §9.10.4 registry from `config/data_classification.php` |
| `Deletion/DeletionWorkflow`, `Deletion/ExecuteTenantDeletion` | §9.10.8 approvals and execution |
| `Deletion/DeletionEvidence` | EV-01 evidence precheck and the append-only evidence package |
| `TenantExport/ManualExports`, `ExportDownloads`, `RawExportRelease` | §19.1 manual exports, D13-1 downloads, D-47 |
| `TenantExport/Structured/StructuredExports` | §9.10.5 school export through `ReportOutput::archive` |

## Adding a tenant table (every later prompt)

Add it to `config/data_classification.php` with its category (1 delete, 2 keep) and module; a Category 1 entry also states `retention_verified` (use `false` unless AfroLandTech's legal answer covers it: unverified data is never deleted, Q-134); set `academic_record => true` for academic records. `tests/Arch/DataClassificationTest.php` fails until you do, and the deletion job refuses a school database holding an unclassified table. If the table holds data a school should receive in its export, add a dataset with explicit columns to `StructuredDatasets`.

## Routes

Platform: `platform.console.school.lifecycle`, `platform.console.school.exports`, `platform.console.deletions`, `platform.console.deletion`, `platform.exports.download`. School (`tenant:offboarding`): `school.offboarding`, `school.offboarding.export`. All in `routes/lifecycle.php` and `tests/Authorization/matrix.php`.

## Local time travel

`php artisan lifecycle:tick --as-of="2027-05-04 10:00"` runs the timers as if it were that UTC time. Refused outside `local` and `testing`. Used by the §13 manual walk-through (docs/evidence/PROMPT_13/MANUAL_CHECK.md).

## Tests

- Review regression tests: `tests/Feature/TenantLifecycle/ReviewFindingsTest.php` (docs/evidence/PROMPT_13/REVIEW_RESOLUTION.md).

`tests/Acceptance/Prompt13/` (AC1–AC5), `tests/Feature/TenantLifecycle/`, `tests/Isolation/LifecycleExportIsolationTest.php`, `tests/Arch/DataClassificationTest.php`, `tests/backup/run.sh` section 2b (agent staging, decryption, fail-closed key check, manual expiry).
