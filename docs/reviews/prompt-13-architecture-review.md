# Prompt 13 — architecture review (tenant lifecycle, offboarding, retention, deletion approval, tenant database export)

- Reviewer: chief-architect agent (independent of the implementing agent).
- Date: 2 December 2026.
- Scope: the uncommitted tree on `prompt/13-tenant-lifecycle` compared with `main`:
  - ADR 0018 and `docs/decisions/2026-12-02-prompt-13-decisions.md` (D13-1 to D13-4, N13-1 to N13-9, Q-128, Q-129)
  - `app/Modules/TenantLifecycle/**` and `app/Modules/TenantExport/**`
  - the central migration `2026_12_04_000001_create_tenant_lifecycle_tables.php`
  - the Tenancy changes: `ResolutionPurpose`, `ResolveTenant`, `Tenant`, `TenantProvisioner::lockAccount`, `ChangeTenantStatus::restate`
  - the publication store (`PublicationStatus::Suspended`, `Publisher::suspendSubject`/`restoreSubject`)
  - `PermissionCatalog` v4, `FeatureCatalog`, `config/data_classification.php` and `config/alt.php` (`lifecycle`, `tenant_export`)
  - `routes/lifecycle.php` and `routes/identity.php`
  - the risk register EV-01, EV-16 and EV-24 rows
  - `docs/traceability/TRACEABILITY_MATRIX.md` rows OFF-01 to OFF-08, EXP-01 and TEN-06
  - the Prompt 13 acceptance tests, read but not run
- Method: read-only. No containers, `make` targets or tests were run.
  - § wording was taken from a plain-text extract of the v1.4 .docx: §9.10–§9.10.9, §13.5, §15.6, §19.1, and the §26.0 records for D-20, D-22 and D-45 to D-47. The .docx was not modified.
  - The digest `planning/architecture-review/ARCHITECTURE_REFERENCE.md` was also used.
- Requirements: OFF-01, OFF-02, OFF-03, OFF-04, OFF-05, OFF-06, OFF-07, OFF-08, EXP-01 (Prompt 13 part) and TEN-06 (exports and deletion).

## Verdict

| Item | Verdict |
|---|---|
| Prompt 13 architecture compliance (decisions, data placement, foundations, EV gates) | **PASS with conditions** (A-1 to A-4 must be resolved before Prompt 13 is marked Passed; A-5 before Prompt 27; the rest are tracked) |
| ADR 0018 | **Accepted as an implementation recommendation**, subject to the labelling corrections in A-2, A-3, A-4 and A-7 |
| Prompt 13 completion | **Not yet.** Evidence is missing (G-1). The register status "In progress" is correct |

## 1. Confirmed decisions applied as written (§32, governance rule 2)

PASS. No confirmed decision is changed or reinterpreted.

- **D-20 (§9.10.2).**
  - `LifecycleTimings` computes scheduled deletion as Cancelled + grace + retention, and the final warning as scheduled deletion minus 14 days, inside retention. The warning never moves the date (`LifecycleScheduler` only sets `final_warning_sent_at`).
  - The values are configuration in `alt.lifecycle`: 30, 90 and 14.
  - Two tests assert 120 days and not 134: `Ac1LifecycleTimelineTest` lines 37 and 67–68, and the frozen-time walk at days 105, 106, 119 and 120.
  - A constructor guard forbids a warning period longer than retention.
- **D-21 (§9.10.8).**
  - Execution needs two approvals with two distinct capacities: Super Administrator plus `tenant.approve_deletion`.
  - Two different people must approve, neither of them the requester, and any rejection blocks.
  - Execution re-checks all of this (`ExecuteTenantDeletion::validApprovals`).
  - The scheduler only raises a request. There is no automatic deletion path.
- **D-22 (§15.6, §9.10.6).**
  - `PublicPresence::deactivate` runs inside the `cancelNow` transaction. Rollback is tested (`Ac2PublicDeactivationTest`).
  - The label text matches §9.10.6.
  - The approved payloads are kept in the publication store as `suspended` and restored unchanged on reactivation.
- **D-23 (§9.10.3, §9.10.6).**
  - Before the warning, reactivation is direct.
  - After the warning, it needs a settlement reference and approval, and only until the scheduled timestamp (`requireLateWindow`, request expiry in the scheduler).
  - Reactivation clears the dates.
  - D13-2, a different Super Administrator, was answered by AfroLandTech and adds to "platform approval" without contradicting it.
- **D-24.** Notices go to the School Administrator and Principal, and a parent notice template is provided. External delivery is honestly deferred (P13-F1, OFF-08 Partial).
- **D-25.** Per-school periods require an approved written agreement with a Super Administrator approver, and are frozen at cancellation.
- **D-26, D-27.** `LifecycleCapabilities` exposes them. The consumers are Prompts 27 and 28, and OFF-08 is Partial. See A-6.
- **D-45.** Manual exports go through `ApprovalService` (`ManualTenantExport`), and the self-decision refusal is audited outside the transaction. The agent still refuses a manual job that has no distinct approver. Pre-deletion exports run automatically under policy.
- **D-46.** The notice carries the reason category and `due_by` = the next business day. It is suppressed for `legal_hold` and `security_investigation`, and suppressed notices are never shown to the school. Delivery is in-app only until Prompt 18, and EXP-01 is honestly Partial.
- **D-47.** `RawExportRelease::enabled()` returns false, and every attempt is refused and audited. No release workflow is pretended (P13-F4).
- **D-60.** Deletion approvals sit outside the D-60 table because D-21 needs two capacities. The same rules apply: no self-approval, audited refusals, and one decision per person. This is correctly an IMPL-REC (N13-4) and is recorded in the register's D-60 wiring table.
- **§13.5.** A non-payment suspension uses the same statuses without starting the clock (`suspension_cause`), and a non-payment-suspended school can still be cancelled. This is consistent with §13.5 "held in the central tenant registry alongside the offboarding statuses".

## 2. Data placement (§9.2.1, §9.10.7, §19.1)

PASS.

- Every new table is central, which matches §9.10.7 ("the central platform database's tenant registry must be able to hold …") and §19.1 ("export history … kept in the central platform database"):
  - the `tenants` columns
  - `retention_agreements`
  - `tenant_lifecycle_notices`
  - `reactivation_requests`
  - `data_classifications`
  - `deletion_requests`, `deletion_approvals` and `deletion_audit`
  - `tenant_export_downloads` and `structured_exports`
  - the `export_jobs` columns
- These tables hold dates, statuses, references, counts, checksums and platform-staff identities. No school operational data is stored centrally.
  - `structured_exports.requested_by` is a school user id reference, which §9.10.7 "Data export record(s): who, when" requires.
  - The ZIP itself stays in the school's own file storage.
- No migration was added under `database/migrations/tenant`. The §33.2 database-per-school foundation is intact.
- `deletion_audit` and `deletion_approvals` are append-only through triggers (§9.10.7 "immutable"; §33.2 append-only audit).
- No binary data is stored in MySQL:
  - bundles go to `storage/app/platform-exports/`
  - exports go to the restic repository
  - ZIPs go to school storage
- D13-4 (the school database kept as the restricted Category 2 archive, its account locked, the resolver refusing every purpose for a Deleted school) satisfies §9.10.4 "restricted, tenant-scoped archive … inaccessible to the school post-offboarding". It matches the §9.10.9 isolation model.

## 3. Subscription billing and school finance (§13, D-09, D-71)

PASS.

- Nothing writes to the school's finance data, and the central subscription ledger is untouched.
- `suspension_cause = non_payment` and the `non_payment` cancellation category are tenant-registry state, which §13.5 places in the central registry.
- `subscription.request_cancellation` is a school permission tied to the `platform.tenancy` feature. Despite its `subscription.` prefix it moves no money and touches no ledger.
- The D-71 line is not involved.
- Note for Prompt 26: see A-11.

## 4. Nothing invented; EV gates (§26.2, §33.4)

PASS.

- **EV-01 and EV-24.** `retentionGateOpen()` reads `alt.lifecycle.deletion_gates`.
  - Category 2 is never purged: its treatment is always `retained`.
  - Academic-record entries become `retained_gate` in production while either gate is open.
  - The deletion screen shows the banner (`data-ev01-banner`).
  - The risk register rows say "still open".
  - This matches §9.10.6 row 1 ("Category 2 is never deleted … blocks production deletion of academic records only"). See A-12 on fail-closed behaviour.
- **EV-16.** Raw export is disabled, so schools get the structured export only.
- **Holidays.** `alt.lifecycle.public_holidays` is empty (Q-128). No Liberian holiday is invented, and the safe default is weekends only.
- **Not invented:** no prices, legal periods, statutory rates or capacity figures.
  - The 7-day, 14-day and 15-minute values are implementation values, not product claims. See A-7 on labelling.
  - The reason and cancellation categories are reporting categories, not legal answers.
- **EV-19 and EV-23.** These are untouched and correctly remain open. The parent template is provided, and the school decides whether to use it.

## 5. Foundations checklist (§33.2)

Every item holds:
- **database-per-school:** one school per export and per deletion; the resolver purpose `Deletion` applies only while Pending Deletion
- **Learner IDs only central:** untouched
- **permanent codes:** `student_id_sequences` and `document_number_patterns` are Category 2, so numbers are never reused
- **append-only:** status history, `deletion_audit` and `deletion_approvals` (see A-1 on audit completeness)
- **three grade sheets:** untouched
- **server-side authorization:** `LifecycleAuthority` checks domain, permission, account state and feature state inside each action
- **four domains:** platform and school routes are separated, and school cancellation is checked against the user's own membership
- **D-71:** untouched
- **no live media:** untouched
- **no binaries in MySQL:** see §2
- **snapshots for governance:** untouched
- **deactivation never deletes:** cancellation and suspension never touch the school database, and deletion is a separate governed step

## 6. Findings

| ID | Severity | § / decision | Finding | Recommendation (smallest compliant fix) | Blocks |
|---|---|---|---|---|---|
| A-1 | Medium | §9.10.7 "Deletion audit log: immutable record of what was deleted"; §9.10.8 | In `ExecuteTenantDeletion`, the Category 1 purge and file deletion run **before** any durable record of what was removed. `lockAccount()` and the central audit transaction come afterwards. If either throws (for example the provisioning connection fails), the request stays `executing` while the data is already gone. `LifecycleScheduler` then re-dispatches it, the re-run purges 0 rows, and `deletion_audit` records `rows_before = 0`. The record of what was actually deleted is lost | Before the first destructive statement, write the per-object pre-purge counts durably (for example into `deletion_requests.verification`, with status `executing`). A re-run must reuse that snapshot and must not recount. Write `deletion_audit` before `lockAccount()`, and retry a failed lock on its own without hiding it. Add a test that forces `lockAccount` to fail and asserts that the audit keeps the original counts | Prompt 13 Passed |
| A-2 | Medium | §9.10.8 "The system raises a deletion-approval request that requires two different authorized … users"; §9.10.5 "backup … immediately before Permanent Deletion executes"; D-21 | ADR 0018 §8 adds a human **submit** step: a `tenant.lifecycle` holder becomes the requester and queues the pre-deletion backup. In practice deletion needs three people ("deletion needs three people", ADR §10). This is stricter than D-21, not a breach, but it is an unlabelled implementation choice with an operational effect on a confirmed decision. The backup is also taken at submit rather than immediately before execution, which could be days or weeks later. The data is effectively frozen because only the `Migration`/`Provisioning` purposes resolve a Pending Deletion school, but the ADR does not state this | Tag ADR 0018 §8 steps 2–3 **[IMPL-REC]**, with the rationale and the frozen-data argument. Add an open question (Q-130): (a) keep the human submitter (three people), or (b) the system-raised request goes straight to the two approvers. Mark (a) as Recommended. Also record that the backup-at-submit timing is equivalent because the data is frozen, or re-verify at execution that no tenant migration ran after the backup | Prompt 13 Passed (labelling and question only) |
| A-3 | Medium | §9.10.1 "Cancelled / Access Suspended: Login access suspended for the school's users"; Archive "normal application access remains suspended"; §9.10.5; §13.5 | `routes/identity.php` moves the identity pages of **every** guard (school, student, parent) from `tenant:subscription` to `tenant:offboarding`, so student and parent accounts of an **Archived** school can now sign in. This reconciles §9.10.1 with the §9.10.5 export offers, which is reasonable for staff, but the ADR does not tag it as an interpretation of the §9.10.1 text. Students and parents have no offboarding or subscription need that justifies sign-in during retention | Limit the Archived extension to the school (staff) guard, so student and parent guards keep the Prompt 05/06 behaviour. In ADR 0018 §5, tag the reconciliation of "login access suspended" with the export and subscription access as **[IMPL-REC]**, citing §9.10.1, §9.10.5 and §13.5. Add an isolation or authorization test showing that a parent or student of an Archived school cannot sign in | Prompt 13 Passed |
| A-4 | Medium | §19.1 Retention: "Manual export files follow the backup retention policy **unless a shorter expiry is set**"; D-36 | `ManualExports::request` makes an expiry of 1–14 days **mandatory**, so no manual export can follow the backup retention policy. A `legal_hold` or `security_investigation` export is therefore forced to expire within 14 days, which contradicts its purpose. `config/alt.php` cites "D-36" for the 14-day figure, but D-36 is RPO/RTO. The 14 days comes from ADR 0014 B11 (IMPL-REC), and B11 itself says manual exports are "never pruned automatically", which this change also contradicts | Make the expiry optional: none means "follow the backup retention policy", and 1–14 days remain the shorter choices. Correct the citation to ADR 0014 B11, tag it **[IMPL-REC]**, and update B11 or ADR 0018 §9 so the two ADRs agree | Prompt 13 Passed |
| A-5 | Medium (latent) | §9.10.4 Category 2 "retained … until the applicable legal/contractual retention period independently expires"; EV-01; D-26 | `ExecuteTenantDeletion::purgeFiles` runs `deleteDirectory(<tenant key>)` for every Category 1 `files:*` class, whatever the class's path. It is correct today because there is only `files:school`. As soon as Prompt 27 adds issued documents (academic records or Category 2) under the same tenant directory, purging a Category 1 class deletes them too | Give each file class an explicit path prefix in `config/data_classification.php` and purge only that prefix. Extend `DataClassificationTest` so file classes must have disjoint prefixes | Prompt 27 |
| A-6 | Low | §13.5 "A school whose subscription is overdue can always view and pay"; D-27 | `LifecycleCapabilities::mayUseSubscription` allows **Archived**, but `ResolutionPurpose::SubscriptionOnly` admits only Suspended. The docblock says the two match, and they do not | Align them before Prompt 26: add Archived to `SubscriptionOnly`, or remove it from the capability, and record the choice | Prompt 26 |
| A-7 | Low | Governance rule 2; §9.10.2 ("Final Deletion Warning … configurable by: Same", that is, per tenant by agreement); D-25 | Some IMPL-REC labels are missing in ADR 0018 and `config/alt.php`. (i) D-25 approval by a **different** Super Administrator than the requester is stricter than D-25 and untagged. (ii) The `alt.tenant_export.reason_categories` list and the 7-day `structured_expiry_days` are untagged. (iii) Retention agreements cannot set the warning period, although §9.10.2 allows it; this is acceptable as a gap but unrecorded | Tag (i) and (ii) **[IMPL-REC]** in ADR 0018. Record (iii) as a follow-up or note: "warning period per agreement not offered; platform default applies" | Nothing now |
| A-8 | Low | §9.10.3 "the school (or AfroLandTech on the school's behalf) can request reactivation"; OFF-03 catalogue "School admin or AfroLandTech (request)" | OFF-03 is marked **Done**, but a school has no in-app reactivation request: the offboarding page says "Contact AfroLandTech" | Either mark OFF-03 Partial with a follow-up, or record as **[IMPL-REC]** that the school's request is made through AfroLandTech and entered by a `tenant.lifecycle` holder, then keep Done | Prompt 13 Passed (traceability honesty) |
| A-9 | Low | §9.10.4 "Category 1 data becoming irrecoverable from the school's live/archived database" | Category 1 is purged with `DELETE` and the schema is kept. InnoDB free pages, and binary logs on the server, can still hold the deleted rows for a while | After the purge, run `OPTIMIZE TABLE`, or `TRUNCATE` where no FK checks are needed, on the purged tables. Document that binlogs and backups are Category 3 and age out under ADR 0014 B11 | Nothing now (follow-up) |
| A-10 | Low | §9.10.6 row 1 "blocks **production** deletion of academic records" | `DataClassifications::academicDeletionBlocked()` keys on `app()->environment('production')`. A mislabelled `APP_ENV` on a real server would fail open | Fail closed: block unless the environment is explicitly non-production (`local`, `testing`, `e2e`), or add a dedicated `alt.lifecycle.allow_academic_deletion` flag that defaults to false | Nothing now (before Prompt 43) |
| A-11 | Info | §9.10.4 Category 2 example "records tied to AfroLandTech's own subscription/settlement history"; §13 (read-only school-side copy); EV-17 | Prompt 26 will add the school-side read-only subscription copy | Prompt 26 must classify that copy as Category 2 in `config/data_classification.php` (the arch test will force a classification but not the category) | Prompt 26 |
| A-12 | Info | §9.10.6 rows 1 and 3 | The registry's Category 2 choices (N13-9) and the decision to classify `users`, `login_events` and `files:school` as Category 1 are classification judgements within the interim rule. They are compliant but not product decisions | List them for AfroLandTech confirmation together with EV-01 and EV-24 (no code change) | Nothing now |

## 7. Traceability honesty (OFF-01 to OFF-08, EXP-01, TEN-06)

- **Partial is correct for** OFF-05 (XLSX and documents P13-F3), OFF-07 (rendering P13-F2), OFF-08 (delivery P13-F1, consumers P13-F5), EXP-01 (D-46 external delivery) and TEN-06.
- **OFF-01, OFF-02, OFF-04 and OFF-06** are acceptable as Done on design grounds once G-1 is met. OFF-06 also needs A-1 to be fixed.
- **OFF-03:** see A-8.
- **G-1 (condition).** `docs/evidence/PROMPT_13/` holds only `CURRENT_STATE.md`. Every Done row cites that folder, but no stored test output yet backs it. Governance rule 6 and non-negotiable 7 apply: the Done statuses stand only once the following are stored:
  - the Pest and JUnit output for `tests/Acceptance/Prompt13/`, `tests/Arch/DataClassificationTest.php` and `tests/Isolation/LifecycleExportIsolationTest.php`
  - the §33.6 timeline output
  - the backup suite (2b) results
  - the code and security reviews

## Conditions

| ID | Condition | Blocks |
|---|---|---|
| G-1 | Store the Prompt 13 evidence (test output, timeline test output, gate list, code and security reviews with no Blocking item open) before any traceability row is relied on as Done or the prompt is marked Passed | Prompt 13 Passed |
| C-1 | Fix A-1 (deletion audit durability) and add its failure test | Prompt 13 Passed |
| C-2 | A-2, A-3, A-4: label the choices as IMPL-REC, raise Q-130, restrict Archived sign-in to the staff guard, and make the manual export expiry optional | Prompt 13 Passed |
| C-3 | A-8: correct the OFF-03 status, or record the IMPL-REC | Prompt 13 Passed |
| C-4 | A-5 before Prompt 27, A-6 and A-11 before Prompt 26, A-10 before Prompt 43; record them as follow-ups (P13-F7 onward) | Later prompts |

Re-review is requested once C-1 to C-3 and G-1 are done.
