# Prompt 12 — decisions, implementation notes, questions and follow-ups (2 December 2026)

Written by Claude Code during Prompt 12 (Central Platform administration, school onboarding and provisioning).
Implementation recommendations are in ADR 0017 (onboarding and provisioning). Nothing here changes a confirmed
decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (2 December 2026)

| ID | Question | Answer | What it means |
|---|---|---|---|
| D12-1 | Who may approve an onboarding record? D-60's maker-checker list does not include onboarding approval | **A different person** (recommended) | The approver can never be the person who created or submitted the record. Stricter than the document: an implementation recommendation, also raised as Q-123 so AfroLandTech can confirm it |
| D12-2 | How to split the onboarding rights | **Three new keys** (recommended) | Platform catalog v3: `onboarding.manage` (create, edit, submit; apply school change requests), `onboarding.approve` (approve or reject), `onboarding.contacts_view` (see Principal contacts and photos). Provisioning keeps `tenant.provision`. All granted individually; no template holds them (§16.1 "granted individually") |
| D12-3 | Delivery of the invitation and status notices before the Notification Engine (Prompt 18) | **Invitation by mail, notices fake** (recommended) | The first School Administrator's invitation is a security message (SecurityMessenger: Laravel mail, Mailpit in development). Onboarding status notices go through the `OnboardingNotifier` interface, bound to a log-only fake until Prompt 18 |
| D12-4 | Which follow-ups Prompt 12 takes on | **Core + security** (recommended) | Done here: P05-F2, P05-F9, P07-F2, P06-F6, P06-F11, P06-F17, P10-F1, P10-F6 (Prompt 12 part), P11-F8, P09-F2 (new lists). Re-targeted: P06-F4 and P06-F10 → 30; P07-F10 (Q-104) → 38; P10-F8 → 34 |

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N12-1 | **Safe defaults applied.** Q-026: a similar name in the same district is a warning, never a block. Q-027: no academic structure is created; the provisioning step records "pending: Prompt 15" and the checklist item stays open. Q-064: school counts and estimated enrolment are shown to platform roles unsuppressed (platform-internal, aggregates only); persons counts that need data from school databases (active students, PWA adoption, SMS usage) are placeholders naming their prompt. Q-075: support access stays read-only. Q-119: `registry.manage` stays individually granted |
| N12-2 | **Student ID sequence.** Prompt 12 §9 says "student_id_sequences (empty)" while §8.5 says provisioning "initializes" the sequence. The table gets one row: the school's geographic prefix (`StudentIdPrefix`, CC-DD-SSSS) with `next_value` = 1. No Student ID is issued; Prompt 16 issues them |
| N12-3 | **Plan and base features.** Provisioning puts the school on the plan chosen in the onboarding record (an active plan, or none). Base features (B, D-49) follow from an active tenant automatically. No centrally activated module is switched on by provisioning: activation stays an explicit platform act (§8.7). The step log records the effective states at provisioning time |
| N12-4 | **Pending hooks.** Academic structure (Prompt 15) and the initial SMS allocation (Prompt 18) are recorded as `pending_hook` steps with a plain instruction, never with invented content or quantities. The run is "Provisioned with pending hooks" and each hook names its prompt |
| N12-5 | **Activation link (D6-5, P06-F11/F17).** Invited accounts, and privileged accounts whose second factor an administrator reset, carry `activation_required`. Their two-step login set-up is refused unless the browser session came through a valid, single-use, expiring activation link for that account. Existing accounts are unaffected |
| N12-6 | **Provisioning runs on the queue** (decision D5-2): the web request only records the approval and dispatches the job. The page polls the step log |
| N12-7 | **Tenant key** for a new school is `s` + the 8-digit school code (`s06001001`): stable, internal (database and user names), never shown to school users, who sign in with the school code |
| N12-8 | **Reviews.** Code review (request changes: C12-1 killed run not resumable, C12-2 invitation recorded as sent after a failed send) and security review (pass with changes, S12-1–S12-7) are resolved: `docs/evidence/PROMPT_12/REVIEW_RESOLUTION.md` |
| N12-9 | **Named rate limiter for activation pages.** Laravel's unnamed `throttle:N,M` keys one counter per IP shared by every route that uses one; the browser tests hit it. Activation pages now use the named `activation` limiter (30 per minute per address). The other unnamed throttles are follow-up P12-F6 |

## Questions for AfroLandTech (also in docs/decisions/open-questions.md)

| ID | Question | Interim behaviour |
|---|---|---|
| Q-123 | Confirm D12-1 (approver ≠ anyone who prepared, edited or submitted the record) as the product rule | Applied |
| Q-124 | Initial SMS credits at onboarding: quantity, plan-dependent? | Pending allocation instruction, no quantity; Prompt 18 applies it |
| Q-125 | Default document-numbering patterns and type codes | `{PREFIX}-{TYPE}-{YEAR}-{SEQ:5}`, prefix = school code; schools edit them (Prompt 27) |
| Q-126 | Activation link lifetime | 72 hours, single use |
| Q-127 | What an approver without contact access may see | The first administrator's email only, audited |

## Follow-ups

| ID | Follow-up | Owner prompt |
|---|---|---|
| P12-F1 | Manual §13 check by a person: onboard "Demo Mission School" in a test county and district; check the code, the database, the invitation in Mailpit and the checklist (`docs/evidence/PROMPT_12/MANUAL_CHECK.md`) | Person (AfroLandTech) |
| P12-F2 | Applicant status notices through the Notification Engine (rebinding `OnboardingNotifier`). **Recorded deferral: no applicant notice reaches a person yet** (D12-3) | 18 |
| P12-F3 | Apply the pending initial SMS allocation of every school provisioned before Prompt 18 (Q-124) | 18 |
| P12-F4 | Set `alt.onboarding.academic_structure_hook`; schools provisioned before then get their structure through the checklist (Q-027) | 15 — **closed in Prompt 15** (`AcademicStructureHook`, empty default; D15-3) |
| P12-F5 | Platform figures still shown as placeholders: subscription-status filter (26), active students (37), PWA adoption (30), SMS usage (18) | 18/26/30/37 |
| P12-F6 | Replace the remaining unnamed throttles (identity administration, file downloads, onboarding photos, gallery) with named, per-purpose limiters | 38 |
| P12-F7 | Re-send an invitation from the console (today: `onboarding:reinvite` on the server) | 30 |
| P12-F8 | Lifecycle actions (suspend, cancel, export) on the console's school page | 13 |
| P12-F9 | Cleanup of orphan onboarding photos after a failed save (C12-16) | 39 |
| P12-F10 | Re-targeted from D12-4: P06-F4 and P06-F10 → 30; P07-F10 (Q-104) → 38; P10-F8 → 34 | 30/34/38 |
