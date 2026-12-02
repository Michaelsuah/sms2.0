# ADR 0017 — School onboarding, provisioning orchestration, platform console and support sessions

- Status: Proposed (Prompt 12).
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71). Every choice the document does not fix is marked **[IMPL-REC]**.
- **Date:** 2 December 2026 (Prompt 12). Session decisions D12-1–D12-4: `docs/decisions/2026-12-02-prompt-12-decisions.md`.
- Requirements: GEO-04, GEO-05 (Prompt 12 part), PLT-01, PLT-02, PLT-03, TEN-09 (Prompt 12 part), AUZ-05; follow-ups P05-F2, P05-F9, P06-F6, P06-F11, P06-F17, P07-F2, P10-F1, P10-F6, P11-F8, P09-F2 (new lists).

## 1. Context

§8.5 turns provisioning into a governed onboarding profile placed in the education hierarchy; Figure 6 shows the flow, and "a public onboarding application never creates a tenant by itself: provisioning starts only after an authorized AfroLandTech platform role approves the onboarding record". §9.9 lists what every onboarding event must produce. Prompts 05 (tenant provisioning), 07 (role templates), 08 (entitlements), 09 (setup checklist) and 10 (codes) built the parts; Prompt 12 orchestrates them.

## 2. Data placement (central unless stated)

| Table | Purpose |
|---|---|
| `school_categories`, `school_levels` | Platform-managed lists (§8.5 "not hardcoded"); seeded with the document's names; entries are switched off, never deleted |
| `onboarding_records` | Draft → Submitted → Approved → Provisioning → Provisioned, or Rejected; contacts encrypted (TEXT + `SensitiveEncrypted`), photos as platform `file_objects` |
| `school_profiles`, `school_profile_levels` | The central profile (§8.5 source of truth); coordinates stay central and Pending (§8.8, Prompt 14); `public_profile_status = unpublished` (Prompt 33) |
| `school_profile_history` | Append-only, encrypted before/after |
| `principal_contacts` | Dated Principal history, encrypted |
| `provisioning_runs`, `provisioning_steps` | One run per record; step log with non-sensitive details |
| `profile_change_requests` | School requests (requester = opaque reference), applied or declined by AfroLandTech |
| `support_sessions` | Persisted support access (AUZ-05) |
| `central_account_activations`; `central_users.activation_required` | D6-5 activation links (central accounts) |
| Tenant: `school_settings`, `document_number_patterns`, `student_id_sequences`, `account_activations`; `users.activation_required` | School defaults and D6-5 links of school accounts |

`tenants.school_code` is now a foreign key to `schools.code` (P10-F1).

## 3. Provisioning orchestration (`ProvisionSchool`)

Twelve steps, in the prompt's order: allocate code → create tenant + database → roles → plan and base features → currency and numbering → academic structure → Student ID sequence → setup checklist → profile and unpublished public profile → SMS allocation → first administrator → audit.

- **Idempotent and resumable.** Each step writes its outcome to `provisioning_steps`; a resumed run skips finished steps. Steps that create something do so in a transaction with the record's link to it (school code, tenant), so a retry never creates a second code or tenant. Tenant-side defaults are created only when missing, so a resumed run never overwrites what the school already changed.
- **[IMPL-REC] Queue only.** The web request records the approval/start and dispatches `ProvisionSchoolJob`; `ProvisionSchool::run()` refuses to run outside the CLI or queue worker (D5-2, the provisioning database account never serves a web request). The job is not retried automatically (`tries = 1`): a failure is recorded on the run and a person resumes it.
- **Approval re-checked in the run** (AC1): the record must be in Provisioning with an approval, and the person who started it must still hold `tenant.provision`.
- **[IMPL-REC] One NEW database.** Before the database step, if the school has no registry database row yet but a schema with its name already exists, the step stops: an existing schema is never adopted (Prompt 12 §11). Checked with the provisioning account, the only one that can see every schema.
- **Registry code by a provisioning actor.** `RegistryActor::provisioning($startedBy)` may only register a school (checked by `RegistryAuthority`), with `tenant.provision` instead of `registry.manage`, so an onboarding operator does not also need geographic administration rights.
- **Pending hooks, never invented content.** Academic structure (Q-027, Prompt 15: `alt.onboarding.academic_structure_hook`) and the initial SMS allocation (Q-124, Prompt 18) are recorded as `pending_hook` with an instruction. Grading and promotion rules are never created; the checklist item stays open and the step detail says it is required before results are finalized (§9.9, §10.4.8, Prompt 22).
- **Plan.** The tenant starts on the record's plan (active plan or none). Base features follow from the active tenant (D-49). No centrally activated module is switched on (§8.7 activation is a separate, explicit act).
- **[IMPL-REC] Tenant key** = `alt.onboarding.tenant_key_prefix` (`s`) + school code. Internal only; school users sign in with the code.
- **[IMPL-REC] Defaults.** Currency setting `{operating: LRD|USD (chosen at onboarding, never defaulted), supported: [LRD, USD]}`. Document numbering: one row per §10.4.10 document type, pattern `{PREFIX}-{TYPE}-{YEAR}-{SEQ:5}` (the document's own example form), prefix = school code (Q-125). Student ID sequence: one row with the `StudentIdPrefix` of the code and `next_value = 1`; nothing issued (N12-2).

## 4. Authorization

- **[IMPL-REC] Permissions (D12-2, catalog v3):** `onboarding.manage`, `onboarding.approve`, `onboarding.contacts_view`; provisioning keeps `tenant.provision`; support keeps `support.access`. All granted individually; no template holds them.
- **D12-1:** the approver can never be the preparer or submitter (stricter than D-60; Q-123).
- `OnboardingAuthority` checks domain, permission, suspension and the release of Tenant & School Management (`platform.tenancy`, now **pilot**) inside every action; screens authorize on mount and on every Livewire request. Screens that load a record by code or reference authorize **before** the lookup, so an unauthorized person always receives 403 and cannot tell which codes exist (found by the permission matrix).
- Contacts and photos: `onboarding.contacts_view` only; every view is a sensitive-read audit entry. Photos are served by a dedicated platform route (the generic signed file route reads the default guard).

## 5. Activation links (D6-5; P06-F6, P06-F11, P06-F17)

Invited accounts and MFA-required accounts whose second factor an administrator reset carry `activation_required`. A single-use link (keyed hash, 72 h `[IMPL-REC]`, Q-126, replaces older links) is sent through the `SecurityMessenger` (decision D12-3: mail; Mailpit in development). Opening it (and, for an invitation, choosing the password) marks **this browser session** for the account. `MfaEnrol` refuses to begin or confirm a set-up for a flagged account in any session without that mark; a successful enrolment clears the flag. Accounts created before Prompt 12 are not flagged and behave as before.

## 6. Support sessions (AUZ-05, P05-F2)

`SupportSessions` persists the Prompt 05 `PlatformContext` session: start (support.access, reason ≥ 10 characters, 1–120 minutes; audited in the platform and school logs), read (re-checks owner, end time and permission; opens only that school with `ResolutionPurpose::Support` for one closure, read-only per `SupportAccessPolicy`), end, and expiry (`support:close-expired` every minute, or at next use), recorded as "expired" in both logs. The school sees its support log at `school/support-access` (P07-F2).

## 7. Console

Platform console (schools with search and the §8.5 filters, county/district totals, placeholders that name the prompt delivering each missing figure), school page (lifecycle and history, database status without credentials, features, profile and history, change requests, platform audit, support log), categories and levels, change requests, monitoring (school database status and size from MySQL statistics; backups and restores, P11-F8; uptime and errors stay in Prometheus/Alertmanager, ADR 0015), platform audit, read-only configuration. New lists use the DataTable (P09-F2). Subscription-status filtering arrives with subscription data (Prompt 26).

## 8. Consequences

- Prompt 13 builds lifecycle actions on the school page. Prompt 14 verifies coordinates. Prompt 15 sets the academic-structure hook. Prompt 18 rebinds `OnboardingNotifier` and applies pending SMS allocations. Prompt 26 adds subscription status. Prompt 33 creates applications through `OnboardingService::createFromApplication()` and publishes profiles. Prompt 28 uses `TransferDirectory`.
