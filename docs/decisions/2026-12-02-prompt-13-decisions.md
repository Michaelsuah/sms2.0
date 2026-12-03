# Prompt 13 — decisions, implementation notes, questions and follow-ups (2 December 2026)

Written by Claude Code during Prompt 13 (tenant lifecycle, offboarding, retention, deletion approval and tenant
database export). Implementation recommendations are in ADR 0018. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (2 December 2026)

| ID | Question | Answer | What it means |
|---|---|---|---|
| D13-1 | How does an authorized platform user download a tenant export (§19.1 "single-use, short-lived links for authorized platform users only")? | **Public-key bundle** (recommended) | The backup agent re-encrypts the export to AfroLandTech's export PUBLIC key (AES-256 data, RSA-OAEP-wrapped key) and stages it; the requester gets a 15-minute single-use link; the staged copy is deleted after download or expiry. The private key is kept offline by AfroLandTech and never placed on a server |
| D13-2 | Who approves a late reactivation (after the final warning, D-23 "with platform approval")? | **Second person** (recommended) | Requested by a `tenant.lifecycle` holder with a settlement reference; approved by a DIFFERENT Platform Super Administrator before the scheduled deletion timestamp |
| D13-3 | Who may request a cancellation (§9.10.1 "School or AfroLandTech initiates")? | **Both, new school key** (recommended) | Platform `tenant.lifecycle` holders request, withdraw and confirm. Schools: new permission `subscription.request_cancellation` (catalog v4, MFA, granted individually, in no template) to request or withdraw for their own school |
| D13-4 | Where is the Category 2 archive kept after deletion (§9.10.4 "restricted tenant-scoped archive")? | **Keep the school database as the archive** (recommended) | Category 1 is purged in place; Category 2 (and academic records while EV-01 is open) stays; the resolver refuses every purpose for a Deleted school and its MySQL account is locked |

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N13-1 | **Safe defaults applied (risk register).** EV-01/EV-24: Category 2 and academic records are never deleted; the deletion screen shows the block. EV-16: raw export to schools disabled; structured export only |
| N13-2 | **The timeline is frozen at cancellation**: periods and dates are stored on the tenant row; configuration changes do not move a running timeline; the warning never moves the date (D-20) |
| N13-3 | **Two resolver purposes**: `Offboarding` (Active, Cancellation Requested, Suspended, Archived; sign-in, identity pages, offboarding page only) and `Deletion` (Pending Deletion only, deletion job). `SubscriptionOnly` is unchanged (the Prompt 05 isolation test still holds) |
| N13-4 | **Deletion approvals outside D-60's table**: D-21 needs two capacities (Super Administrator + `tenant.approve_deletion`). The D-60 framework expresses one permission per operation, so `deletion_approvals` (append-only) applies the same rules. Manual exports use the D-60 framework (`ManualTenantExport`). Recorded in the register's D-60 wiring table |
| N13-5 | **Notices before Prompt 18**: recorded in-app at once with the D-46 due time; external delivery `pending_engine` (no message leaves the platform yet) |
| N13-6 | **Structured export format**: CSV files in one ZIP with a manifest. XLSX per module and document PDFs follow when those modules store data (Prompt 27 for documents). Written through `ReportOutput::archive` so the single export service and its filters apply |
| N13-7 | **Business days** for D-46 are Monday to Friday minus `alt.lifecycle.public_holidays`, which is empty until AfroLandTech supplies the list (Q-128) |
| N13-8 | **Suspension capabilities** (task 6) are defined in `LifecycleCapabilities` and tested; their consumers are Prompts 26, 27 and 28 |
| N13-9 | **Category 2 now**: `migrations`, `audit_events`, `approval_requests`, `approval_decisions`, `document_number_patterns`, `student_id_sequences`. Every other current tenant table and the school file storage is Category 1; backups are Category 3 (confirmation asked in Q-134) |
| N13-10 | **Review outcomes (independent reviews, docs/evidence/PROMPT_13/REVIEW_RESOLUTION.md).** Deletion stores its inventory before removing anything and is resumed, never failed, once the purge started; one execution per request (lock); the pre-deletion backup is taken again when older than `alt.lifecycle.pre_deletion_backup_max_age_hours` (24) when the deletion is about to run; Pending Deletion is never raised before the final warning was sent; publishing for a suspended school stays suspended; downloads only for an approved manual export by its requester (Q-132); a school withdraws only its own cancellation (Q-131); students and parents never sign in to an Archived school (Q-133); a manual export expiry is optional (§19.1); academic records stay protected in every environment except local and testing |

## Questions for AfroLandTech (also in docs/decisions/open-questions.md)

| ID | Question | Safe default |
|---|---|---|
| Q-128 | Which Liberian public holidays count as non-business days for the D-46 "within one business day" notice? | Weekends only; `alt.lifecycle.public_holidays` is empty until the list is supplied |
| Q-129 | May a holder of `tenant.lifecycle` also hold `tenant.approve_deletion`? Today one person may hold both, but never acts as requester and approver of the same request | Allowed; the per-request rule prevents self-approval |
| Q-130 | Keep the "submit" step, so a permanent deletion involves three people (requester + the two D-21 approvers)? | Keep (stricter than D-21) |
| Q-131 | May a school withdraw a cancellation that AfroLandTech started? | No; a school withdraws only its own request |
| Q-132 | May scheduled or pre-deletion backups ever be downloaded, or anyone but the requester of an approved manual export? | No; never for a Deleted school |
| Q-133 | Who may sign in to a Suspended or Archived (cancelled) school? | Staff only, to the restricted offboarding page; students and parents never |
| Q-134 | Confirm the interim Category 1 / Category 2 split (with EV-01) | Interim split applies; Category 2 and academic records never deleted while EV-01 is open |

## Follow-ups

| ID | What | Prompt |
|---|---|---|
| P13-F1 | Rebind `LifecycleNotifier` to the Notification Engine (in-app + SMS/email to School Administrator and Principal) | 18 |
| P13-F2 | Render the holding page and the "not currently active" directory label from `PublicPresence::state()` | 33 |
| P13-F3 | Add issued documents (PDF) to the structured export | 27 |
| P13-F4 | Raw export release workflow, once EV-16 records the contract terms | after EV-16 |
| P13-F5 | Use `LifecycleCapabilities` in subscription (26), document verification with "issuer no longer active" (27) and transfer codes (28) | 26/27/28 |
| P13-F6 | Stream large CSV datasets (and the ZIP download) instead of building them in memory | 34 (reporting) |
| P13-F7 | Let a D-25 retention agreement also set the final warning period (§9.10.2 "per tenant by written agreement"); agreements set grace and retention today | 26 |
| P13-F8 | **Closed 3 Dec 2026 (Q-131 answer):** in-app reactivation request by the school built in Prompt 13 (`TenantLifecycle::requestReactivationBySchool`); OFF-03 Done | 13 |
| P13-F9 | Align `LifecycleCapabilities::mayUseSubscription` with the `SubscriptionOnly` purpose for Archived schools, and classify the school-side subscription copy as Category 2 | 26 |
| P13-F10 | After the purge, rebuild purged tables (`OPTIMIZE TABLE`) so removed rows do not linger in InnoDB pages; record binary logs as Category 3 with their own retention | 39 (operations) |
| P13-F11 | Before production use of downloads: sign the bundle with a key only the backup agent holds (authenticity), stage plaintext on tmpfs or stream it, and verify `files.tar` against a checksum recorded when the files snapshot was taken | 43 (pre-production) |
| P13-F12 | Retention clock for Category 3 pre-deletion backups of deleted schools, once EV-01 sets the periods (today never pruned automatically, ADR 0014 B11) | after EV-01 |
| P13-F13 | §13 manual walk-through by a person (docs/evidence/PROMPT_13/MANUAL_CHECK.md); `lifecycle:tick --as-of` (local and testing only) provides the time travel | before phase exit |

## AfroLandTech answers (3 December 2026)

Q-128 to Q-134 and the EV-01 evidence requirement were answered; the record and the resulting changes are in `docs/decisions/2026-12-03-prompt-13-answers.md`. In short: per-table `retention_verified` flag (unverified Category 1 is kept as `retained_unverified`), the central append-only deletion evidence package with a precheck before removal, and the school's in-app reactivation request (P13-F8 closed). The AC3 and AC5 changes follow Q-134.
