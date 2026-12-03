# Prompt 13 — Tenant lifecycle, offboarding, retention, deletion approval and tenant DB export — Final Report

Status: Passed with recorded deferrals (updated 3 December 2026 with the AfroLandTech answers)
Branch/PR/commit: `prompt/13-tenant-lifecycle`; commits 11a2d62 (code, including the review fixes), 81edfab (tests), 2746cbe (docs), 002caa7 (evidence); answers phase ff418c4 (code), eec0703 (tests), 05d27e2 (docs); PR #15 (https://github.com/Michaelsuah/sms2.0/pull/15)

Current state found at start: Prompts 05–12 passed. Prompt 05 had the six tenant statuses and the resolver status gate. Prompt 11 had the export pipeline core (manual exports refused until Prompt 13), the backup agent and `export_jobs`. Prompt 12 had the console school page, onboarding and the D-60 approval framework. These were reused, not rewritten. Missing: the timed lifecycle, D-22 deactivation, reactivation rules, data classification, two-person deletion, manual export approval and notice, downloads, the structured school export and the offboarding screens. Details: `CURRENT_STATE.md`.

Requirements addressed:
- OFF-01 Done; OFF-02 Done (a warning period set per agreement is P13-F7); OFF-03 Done (direct and late reactivation, and since the Q-131 answer the school's in-app reactivation request); OFF-04 Done (with per-table `retention_verified`, Q-134); OFF-06 Done (with the EV-01 evidence package).
- OFF-05 Partial: the structured CSV export is done. Issued documents (PDF) are P13-F3 (Prompt 27).
- OFF-07 Partial: D-22 data changes are done. Rendering the holding page and the directory label is P13-F2 (Prompt 33).
- OFF-08 Partial: notices are recorded in-app. External delivery is P13-F1 (Prompt 18). The capability consumers are P13-F5 (Prompts 26, 27 and 28).
- EXP-01 Partial: the Prompt 13 part is done. Raw export to schools is Gated-EV (EV-16, D-47).
- TEN-06 extended to exports and deletion.
- Follow-ups closed: P07-F3, P08-F4 and the D-60 wiring rows for manual tenant export (register).

What was built:
- **`app/Modules/TenantLifecycle`**
  - `TenantLifecycle`: request, withdraw, confirm and reactivate (direct and late), D13-2/D13-3.
  - `LifecycleScheduler` and `lifecycle:tick`: hourly, one school per transaction; `--as-of` for local time travel only.
  - `LifecycleTimings`: D-20 dates frozen at cancellation.
  - `RetentionAgreements` (D-25).
  - `PublicPresence` (D-22).
  - `LifecycleNotices` + `BusinessDays` + `LifecycleNotifier`: D-24/D-46, log-only until Prompt 18.
  - `LifecycleCapabilities`.
  - `DataClassifications` + `lifecycle:sync-classifications`.
  - `DeletionWorkflow`: raise, submit, decide, refreshBackup.
  - `ExecuteTenantDeletion` + job + `lifecycle:execute-deletion`: lock per request, inventory before the purge, resume after interruption, verification, account lock, immutable audit.
  - `DeletionEvidence` (EV-01): precheck before anything is removed; permanent append-only central evidence package with a table-level manifest and SHA-256.
  - School reactivation request (Q-131): asked by the school, completed by AfroLandTech's reactivation or declined, expired at Pending Deletion.
  - Platform screens (lifecycle, deletion requests) and the school screen "Your school on AfroLandTech".
- **`app/Modules/TenantExport`**
  - `ManualExports`: D-45 through D-60 `ManualTenantExport`, D-46 notice, optional shorter expiry.
  - `ExportDownloads`: D13-1, approved manual exports by their requester only, 15-minute single-use link with atomic claim, checksum re-check.
  - `RawExportRelease`: disabled, D-47.
  - `StructuredExports` + job: ZIP of CSV files with a manifest, through `ReportOutput::archive`.
  - `exports:expire`.
  - Platform exports screen and the download controller.
- **Shared changes**
  - Tenancy: resolver purposes `Offboarding` and `Deletion`; `TenantProvisioner::lockAccount`.
  - Identity: staff-only sign-in to an Archived school.
  - Publication status `suspended`, with publishing while suspended kept suspended.
  - `ReportFormat::Csv` + `CsvWriter` (formula neutralisation); `ReportOutput::archive`.
  - Permission catalog v4 (`subscription.request_cancellation`); feature `platform.tenant_export` moved to pilot.
- **Backup agent:** `infra/backup/lib/downloads.sh` (`downloads`, `stage-one`, `expire-exports`): RSA-OAEP-SHA256 (≥ 3072 bits) envelope and AES-256-CBC/PBKDF2 payload, refusal of anything but approved manual exports; compose mounts; KVM 4 staging directory and key path.
- **Docs:**
  - ADR 0018.
  - `docs/modules/tenant-lifecycle.md`.
  - `docs/runbooks/offboard-a-school.md`.
  - Decisions file (D13-1–D13-4, N13-1–N13-10, P13-F1–P13-F13).
  - Q-128–Q-134.
  - CHANGELOG, traceability and the risk register.

Database changes:
- **Central:** migration `2026_12_04_000001_create_tenant_lifecycle_tables`.
  - Lifecycle fields on `tenants` (§9.10.7).
  - New tables: `retention_agreements`, `tenant_lifecycle_notices`, `reactivation_requests`, `data_classifications`, `deletion_requests` (with `purge_started_at`, `inventory`, `account_locked_at`), `tenant_export_downloads`, `structured_exports`.
  - Append-only (triggers): `deletion_approvals`, `deletion_audit`.
  - New columns on `export_jobs`: `reason_category`, `notice_suppressed`, `approval_request_id`, `approved_at`.
- **Central:** migration `2026_12_04_000002_add_deletion_evidence_and_school_reactivation` (after the AfroLandTech answers): `data_classifications.retention_verified`; `deletion_evidence_packages` (append-only triggers); `school_reactivation_requests`.
- **Tenant:** none; existing tables are classified in `config/data_classification.php`.

Tests:
- **Commands:** `make test-fast`, `make e2e`, `make backup-test`, `make scan`. Outputs are in `test-output/` (refreshed after the answers phase; "with uncommitted changes" in the manifest refers only to the unrelated demo-accounts files and the register).
- **Pest (all groups except isolation):** 1,197 passed, 16,247 assertions, 0 failed. Coverage gate passed: app/Modules 86.8%, app/Support 90.6%.
- **New in Prompt 13:**
  - Acceptance: 29 (`tests/Acceptance/Prompt13`).
  - Review regression tests: 17 (`tests/Feature/TenantLifecycle/ReviewFindingsTest.php`).
  - Screens: 12; capabilities: 1 test over a dataset of statuses.
  - Data classification arch test: 5 (adds: every Category 1 entry states `retention_verified`).
  - AfroLandTech answers: 6 (`tests/Feature/TenantLifecycle/AfroLandTechAnswersTest.php`: evidence package contents and append-only; missing evidence fails with nothing removed; a package that cannot be stored interrupts and the resumed run records the failure; school reactivation flow; expiry at Pending Deletion; isolation).
  - Permission matrix extended for every new route.
- **Isolation:** 112 passed, 355 assertions, including AC5 (3) and `tests/Isolation/LifecycleExportIsolationTest.php` (4).
- **Playwright:** 59 passed (desktop and throttled mobile), including `tests/e2e/lifecycle.spec.ts` with the axe gate (4 runs).
- **Backup suite:** 86 passed, 0 failed. Section 2b covers:
  - the bundle encrypted to the public key and opened with the test private key, holding one school only with verified checksums;
  - fail-closed behaviour without the key;
  - refusal of a pre-deletion download;
  - manual export expiry.
- **Pint, PHPStan, hook tests and Gitleaks:** pass.
- **`make scan`:** no leaks; Trivy found 0 vulnerabilities (filesystem, app image, backup image); composer audit and npm audit report no advisories.
- **Timeline test output:** `TIMELINE_TEST_OUTPUT.txt` (AC1 and AC2 with testdox: 120 days and never 134, frozen time on days 29/30, 105/106 and 119/120, offline and Inactive at Cancelled).

Acceptance criteria:
- AC1 PASS — `ACCEPTANCE_CHECKLIST.md`, `tests/Acceptance/Prompt13/Ac1LifecycleTimelineTest.php`, `TIMELINE_TEST_OUTPUT.txt`
- AC2 PASS — `Ac2PublicDeactivationTest.php`, `ReviewFindingsTest` (C13-4)
- AC3 PASS — `Ac3AuthorizedDeletionTest.php` (updated for Q-134), `AfroLandTechAnswersTest.php`, `tests/Arch/DataClassificationTest.php`, `ReviewFindingsTest` (C13-1, C13-2, C13-6, A-5, A-10)
- AC4 PASS — `Ac4ExportPipelineTest.php`, `tests/backup/run.sh` 2b, `ReviewFindingsTest` (S13-1, S13-5, S13-14, A-4)
- AC5 PASS — `Ac5ExportDeletionIsolationTest.php` (updated for Q-134), `tests/Isolation/LifecycleExportIsolationTest.php`

Reviews (the independent agents and their reports in `docs/reviews/`):
- **Code review:** request changes.
  - Blocking: C13-1, a partial failure purged data without an audit.
  - Should-fix: six; nits: five.
- **Security review:** changes required.
  - High: S13-1, any export holder could download any export.
  - Medium: S13-2.
  - Six low, three nits, three info.
- **Architecture review:** pass with conditions.
  - Medium: A-1 to A-5; five low; two info.
  - Conditions: G-1 and C-1 to C-4.
- Every blocking, high, medium and should-fix finding is fixed and tested, or recorded as a follow-up with its owning prompt. Questions needing AfroLandTech are Q-130–Q-134, each with its safe default applied. Resolution: `REVIEW_RESOLUTION.md`.
- The fixes came after the reviews. A re-review of commit 11a2d62 is recommended before merge.

External gates honoured:
- **EV-01 / EV-24:** Category 2, academic records and Category 1 data whose retention is not verified (Q-134) are never deleted. Every deletion leaves a permanent central evidence package. The gate fails closed everywhere except local and testing. The deletion screen shows the block.
- **EV-16 / D-47:** raw export to schools is disabled and an attempt is audited.
- Nothing was invented:
  - The public holiday list is empty (Q-128).
  - No retention period, price or legal answer was introduced.
  - External notice delivery waits for Prompt 18 and the screens say so.
- No production action was taken. The export private key is never on a server, and none was created except a throwaway test key that cleanup removes.

ADRs written: ADR 0018 (tenant lifecycle, offboarding, retention, authorized deletion and tenant database export).

Deviations / open issues / questions for AfroLandTech:
- **Decisions:** D13-1–D13-4 were answered in the session.
- **Questions:** Q-128–Q-134 were **answered by AfroLandTech on 3 December 2026** (`docs/decisions/2026-12-03-prompt-13-answers.md`). Q-128–Q-130, Q-132 and Q-133 confirmed the applied defaults. Q-131 added the school reactivation request. Q-134 and the EV-01 evidence requirement added the per-table verified flag and the evidence package. Clarifications chosen in the session: keep D13-4, a verified flag per table, and build the reactivation request now.
- **EV-01 legal retention periods** remain open: until then only the eight technical tables marked verified are purged.
- **Existing tests changed, none weakened:**
  - Prompt 13 AC3 and AC5 follow the Q-134 answer: unverified `users`, `file_objects` and school files are now kept, not purged; a verified table is still purged; every other assertion is unchanged.
  - Prompt 08 AC1 lists `platform.tenant_export` as released (D9-1).
  - The route protection test accepts `tenant:offboarding` for the staff guard.
  - The permission matrix and the central-table allow-list cover the new routes and tables.
  - The backup suite now downloads an approved manual export instead of a pre-deletion backup (S13-1).
- **Deferrals:**
  - P13-F13: the §13 manual walk-through by a person (`MANUAL_CHECK.md`; `lifecycle:tick --as-of` gives the time travel).
  - P13-F1 notifier (Prompt 18); P13-F2 holding page and directory label (33); P13-F3 documents in the export (27).
  - P13-F4 raw export release (after EV-16); P13-F5 capability consumers (26, 27, 28); P13-F6 streaming (34).
  - P13-F7 warning period per agreement (26); P13-F9 subscription capability alignment (26).
  - P13-F10 `OPTIMIZE` after the purge, and binary logs as Category 3 (39).
  - P13-F11 bundle signature and tmpfs staging (43).
  - P13-F12 Category 3 retention clock (after EV-01).
- **Kept out of this branch:** unrelated local changes (the demo-accounts command and the run-demo skill, and a whitespace edit in the Prompt 12 prompt file) are not part of these commits.

Next prompt readiness: yes. Prompt 14 does not depend on anything open here. Prompts 26, 27, 28 and 33 have their hooks (`LifecycleCapabilities`, `PublicPresence::state()`, data classification for new tables).
