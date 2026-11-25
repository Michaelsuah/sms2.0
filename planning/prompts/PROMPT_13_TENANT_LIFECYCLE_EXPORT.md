# PROMPT 13 — Tenant lifecycle, offboarding, retention, deletion approval and tenant database export

## 1. Purpose
Implement the governed tenant lifecycle with the confirmed timings (D-20: 30 + 90 days, warning at day 106, deletion no earlier than day 120). This includes the cancelled-school public behaviour (D-22), two-person deletion (D-21), data classification, export offers, pre-deletion backup, and the centralized tenant database export with two-person approval (D-45–D-47).

## 2. Architecture sections to review
§9.10 and §9.10.1–§9.10.9 (all), §19.1, §15.6 (cancelled schools), §13.5 (suspension for non-payment uses the same registry statuses), §18.1, §18.5 (maker-checker), §22 (timings platform-only), §26.0 records for D-20, D-21–D-27, D-45–D-47, §33.6 (offboarding schedule test).

## 3. Implementation objectives
- Deletion is never immediate or silent.
- Timings are configuration (platform default, per-tenant only by written agreement approved by a Super Admin).
- Category 2 data is never deleted until legal review sets its periods (EV-01).
- Every manual export needs two people, the school is notified within one business day, and every export is single-tenant, encrypted and checksummed.

## 4. Detailed tasks
1. **Lifecycle state machine.** States: Active → Cancellation Requested → Cancelled/Suspended → (Grace) → Archived (Retention) → Pending Deletion → Deleted. Withdrawal is allowed before Cancelled. Every transition is audited and stored in `tenant_status_history`.
2. **Registry fields (§9.10.7).** Cancellation date and reason, grace days, retention days (per-tenant values only with an agreement reference and Super Admin approval, D-25), scheduled deletion date (computed), archive status, export records, backup reference, warning log, approvals, deletion audit and verification.
3. **Scheduler.**
   - Compute deletion = cancelled_at + grace + retention (default 120 days).
   - Send the final warning at deletion − 14 days (day 106); the warning never moves the date.
   - Stage notifications go to school administrators and the Principal (D-24), with a ready-made parent notice template the school can use.
   - Never auto-delete. On the scheduled date, raise a deletion approval request.
4. **Cancelled-school public behaviour (D-22).** In the same transaction as the move to Cancelled:
   - unpublish the school website and microsite (show a neutral holding/status page)
   - set the directory listing to Inactive ("not currently active on the AfroLandTech platform")

   Implement this through the publication store and a website status flag; Prompt 33 renders it. Reactivation restores the approved profile and website.
5. **Reactivation (D-23).** Allowed through grace and retention. After the warning starts, it is allowed until the scheduled timestamp with platform approval and a recorded settlement of the cancellation cause. Reactivation clears the deletion date.
6. **Suspension effects.** Logins are suspended, but these still work:
   - viewing and paying subscription charges (Prompt 26)
   - public document verification (Prompt 27)
   - verification of unexpired transfer codes; no new codes are issued (D-27, Prompt 28)
7. **Data classification (§9.10.4).** A classification registry maps each tenant table or file class to Category 1, 2 or 3. Module prompts must register their tables (add an arch test that fails if a tenant table is unclassified). Category 2 rows are retained in a restricted, tenant-scoped archive and never deleted while EV-01 is open.
8. **Exports (§9.10.5).**
   - Structured self-service export: CSV/XLSX per module plus issued document PDFs. It is offered at Cancellation Requested, during Grace, and at the Final Warning, and every export event is logged.
   - The pre-deletion backup uses the tenant export pipeline.
9. **Tenant Database Export (§19.1).**
   - Triggers: manual, scheduled or pre-deletion, all through one pipeline. It is a queued, tenant-scoped job that never locks out the school or touches other tenants.
   - Output is encrypted at rest and checksummed, with an option to include file storage.
   - Downloads are single-use, short-lived links for authorized platform users only.
   - Manual exports need a requester and a different approver (D-45).
   - Notify the school administrator and Principal within one business day with the reason category, unless the export is flagged legal hold or investigation (D-46).
   - Raw database exports to schools: **disabled**. Only structured exports are allowed until the contract terms are recorded (D-47, EV-16).
   - Export history keeps every field in §19.1. Expired files are deleted and the deletion is logged.
10. **Permanent deletion (§9.10.8).**
    - Needs two different approvers: a Platform Super Administrator plus a holder of `tenant.approve_deletion`. The requester can't approve.
    - The approval screen shows the lifecycle history, exports, backup reference and classification summary.
    - Execution: verify the pre-deletion backup exists, delete Category 1 data (drop or purge per classification), keep Category 2 in the archive, run post-deletion verification, and write an immutable deletion audit entry.
    - The production deletion of academic records stays blocked while EV-01 is open. Show this clearly.
11. **Platform UI** for the lifecycle, exports and deletion approvals. **School UI** shows the lifecycle banner, the export download and the notices.

## 5. Required Claude Code agents
multi-tenancy-specialist (lead), infrastructure-dr-engineer (export/backup), security-engineer (mandatory), laravel-backend-engineer, code-reviewer, chief-architect.

## 6. Required skills
tenancy-isolation, backup-disaster-recovery, laravel-security, data-privacy, pest-testing.

## 7. Required external tools
Scheduler, queues, encryption tooling from Prompt 11, Pest with time travel.

## 8. Expected files and deliverables
`app/Modules/TenantLifecycle/**`, `app/Modules/TenantExport/**`, the classification registry, a parent notice template, UIs, `docs/modules/tenant-lifecycle.md`, and an "Offboard a school" runbook.

## 9. Database changes
Central: lifecycle fields on `tenants`; `tenant_status_history`, `tenant_lifecycle_notices`, `tenant_export_jobs` (extends `export_jobs`), `tenant_export_downloads`, `deletion_requests`, `deletion_approvals`, `deletion_audit` (append-only), `data_classifications`, `retention_agreements`. Tenant: none, beyond the classification of existing tables.

## 10. Security requirements
- Maker-checker on deletion and manual export (D-21, D-45).
- Single-use download links.
- Encrypted exports.
- Every lifecycle action audited.
- No automatic deletion.
- Category 2 protected.

## 11. Tenant isolation requirements
- An export or deletion targets exactly one tenant DB (§9.10.9).
- Tests prove that other tenants' checksums are unchanged after export, archive and deletion of B.

## 12. Automated tests
- §33.6 offboarding test with frozen time: deletion date = Cancelled + 120 days; warning at day 106; the website goes offline and the directory shows Inactive immediately at Cancelled (D-20, D-22).
- No deletion without two distinct approvers; the requester-as-approver is rejected.
- Reactivation paths per D-23.
- Category 2 survives deletion.
- Unclassified table → arch test fails.
- Export: single tenant, encrypted, checksum verified, link single-use and expiring; school notified within one business day; investigation flag suppresses the notice.
- Raw export disabled.
- Isolation tests for export and deletion.

## 13. Manual verification
Walk demo3 through cancellation → reactivation, and demo4 through cancellation → (time travel) → deletion approval with two users in a disposable environment.

## 14. Acceptance criteria
- AC1: The lifecycle matches §9.10.1 with the D-20 timings as configuration. 134-day logic is absent (a test asserts 120).
- AC2: D-22 public deactivation happens in the same transaction; restore on reactivation.
- AC3: Two-person deletion with post-deletion verification and Category 2 retention.
- AC4: Tenant export pipeline with D-45/D-46 rules, encryption, checksums and history; raw export disabled (D-47).
- AC5: Isolation proven for export and deletion.

## 15. Dependencies on previous prompts
11, 12 Passed.

## 16. Conditions before proceeding
None. EV-01 and EV-16 remain open; the safe interim behaviours are implemented.

## 17. Documentation updates
Lifecycle doc, runbooks, the risk register EV status, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the timeline test output and the gate list.
