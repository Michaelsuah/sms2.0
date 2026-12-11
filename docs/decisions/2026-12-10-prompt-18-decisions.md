# Prompt 18 — decisions, implementation notes, questions and follow-ups (10 December 2026)

Written by Claude Code during Prompt 18: the Notification Engine and the central SMS credit ledger. The implementation recommendations are in ADR 0023. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session

D18-1 to D18-7 were asked in the Claude Code session on 10 December 2026, before the engine was built. D18-8 (Q-156) and D18-9 (Q-157) were answered on 11 December 2026, after the full gate. The AfroLandTech user running the session chose the recommended option each time.

| ID | Question | Answer | What it means |
|---|---|---|---|
| D18-1 | **Q-031**: what is the "academic term" of the D-31 emergency allowance when the school designs its own calendar? | **Top-level period** (recommended) | The term is the top-level dated period below the academic year in the school's own calendar (for example "Semester 1"). A school without dated top-level periods uses its active academic year. A school with neither uses the platform term table that AfroLandTech platform administrators enter. With no term at all, an Emergency SMS can use only the ordinary balance, and the screen says why. |
| D18-2 | **Q-058** (with D6-3): SMS that no school pays for: governance users, onboarding applicants, offboarding notices, security codes | **Separate platform ledger with the same rule** (recommended) | An append-only AfroLandTech platform ledger with the same atomic reservation. Governance, applicant and lifecycle SMS are refused when it is empty (in-app and email still go). Security SMS (sign-in codes, password resets) is never blocked: it is recorded and may take the platform balance below zero, which raises an alert to platform administrators. |
| D18-3 | **Q-061**: segment sizes: §12.5 says 160 GSM-7 / 70 Unicode; the prompt says multipart 153 / 67 | **160/70 for one segment, 153/67 per segment when longer** (recommended) | Matches how carriers bill long messages, so credits are never under-reserved. The four sizes are platform configuration, reviewed against the Orange agreement (EV-10). |
| D18-4 | **Q-124 / Q-060**: initial allocation at onboarding and plan allocations, with no quantities (EV-11; billing is Prompt 26) | **A platform administrator enters the quantity** (recommended) | Provisioning lists the school under "Initial allocation pending" on the platform SMS console. A holder of `sms.allocate` enters the quantity and a reason; it is a `plan_allocation` entry. Plan allocations are manual until Prompt 26. No quantity exists in code. Schools provisioned before Prompt 18 are listed the same way (P12-F3). |
| D18-5 | **Q-059**: are credits for a scheduled SMS reserved when it is scheduled or when it is sent? | **When it is scheduled** (recommended) | A scheduled send can never fail later for lack of balance. Cancelling releases the whole reservation. Scheduled sends are pending items in the feature-deactivation impact preview (P08-F2). |
| D18-6 | Unusual-consumption and low-balance alert thresholds (§12.5 names the alerts, not the values) | **Configuration defaults, editable** (recommended) | Unusual: a school's consumption in a day is more than 3 × its average daily consumption over the previous 30 days and more than 100 credits. Low balance: each school sets its own threshold (none until set); the platform sees every school at or below zero. Both are implementation-recommendation defaults in platform configuration (Q-156), changed by platform administrators. |
| D18-7 | P17-F1: may teachers message the guardians of their own class without seeing the numbers? | **Not now** (recommended) | Teachers send class SMS only when a school role gives them `sms.send`; recipients are resolved on the server and phone numbers are never shown to the sender. A teacher-specific "message the guardian" action is a follow-up for the Teacher Portal (Prompt 29, P18-F1). |
| D18-8 | **Q-156**: unusual-consumption and low-balance alert thresholds (D18-6) and the two send limits (architecture review finding 4) | **Confirm the defaults** (recommended) | Unusual consumption: a school's consumption in a day above 3 × its average daily consumption over the previous 30 days and above 100 credits. Low balance: each school sets its own threshold (none until set); the platform sees every school at or below zero. Send limits: 20 sends per school per minute, at most 6 parts per message. Platform administrators can still change the thresholds; the limits stay in platform configuration. |
| D18-9 | **Q-157** (N18-5): should the "Permanent deletion is awaiting approval" notice reach the school by SMS and email? | **(b) Keep the final warning as the last external notice** (recommended) | The pending-deletion notice is recorded and shown on the platform but not sent by SMS or email. The final warning, sent while the school is Archived and before the deletion date, is the last notice sent outside the platform. The tenancy resolver keeps opening a Pending Deletion school only for the approved deletion (Prompt 13). Not chosen: (a) letting the offboarding purpose read a Pending Deletion school. |

## Implementation notes (recorded during the work; details in ADR 0023)

| ID | Note |
|---|---|
| N18-1 | **ADR number.** The prompt names "ADR 0015", which Prompt 11 already used (monitoring). The Prompt 18 ADR is **0023**. |
| N18-2 | **P17-F6 closed first.** Every school a test provisions is dropped after the test (`tests/Support/DropsProvisionedSchools.php`); `scripts/school-schema-gate.php` fails the gate on leftovers; the test stack is back on one file per table. |
| N18-3 | **One SMS per phone number.** Two recipients of one message who share a phone (two guardians, two staff records) get one SMS, and only that one is costed and reserved. Found by the AC2 acceptance test: the delivery's unique key is per address, so before the fix the second recipient's credit stayed reserved with no delivery to settle it. |
| N18-4 | **Lifecycle notices.** `LifecycleNotice.external_delivery` keeps `pending_engine`, now meaning "handed to the Notification Engine". The Prompt 13 AC4 acceptance test pins the value, and the engine tracks each delivery itself (ADR 0023 §9). |
| N18-5 | **The pending-deletion notice is not sent outside the platform.** Found in the full gate's logs: when a school enters Pending Deletion, the engine cannot read its administrators, because the tenancy resolver opens a Pending Deletion school only for the approved deletion (Prompt 13). The notice is recorded and shown as before; the tenancy rule is unchanged. Raised as Q-157. |
| N18-6 | **CI after the merge of PR #26 (11 December 2026).** Two CI checks failed on the PR. (1) Gitleaks found a sample web-push `auth` value in `tests/Feature/Notifications/ReviewFindingsTest.php` (commit d131200, now in main's history). It is a public example, not a secret. The local scan had run before that commit existed, and the pre-commit hook was not installed in this clone. AfroLandTech chose the exact allowlist (recommended): that value in that file only, added to the frozen guard test, and the test now generates its keys at runtime. (2) The Pest job hit CI's 30-minute limit and the isolation group was cancelled; the limit is now 60 minutes. Fixed on `fix/p18-ci-gitleaks-timeout`. |

## Open questions raised

| # | Question | Interim behaviour |
|---|---|---|
| Q-156 | Unusual-consumption and low-balance thresholds (D18-6): AfroLandTech confirms or replaces 3 × the 30-day daily average and 100 credits; also the send limits `sends_per_minute` = 20 per school and `max_segments` = 6 parts (architecture review finding 4) | **Answered 2026-12-11 as D18-8: defaults confirmed.** |
| Q-157 | Should the "Permanent deletion is awaiting approval" notice reach the school by SMS and email, which needs the offboarding purpose to read a Pending Deletion school's recipients (N18-5)? | **Answered 2026-12-11 as D18-9: (b).** |

## Follow-ups

| ID | Follow-up | Owner |
|---|---|---|
| P18-F1 | Teacher "message the guardians of my class" action without showing numbers (D18-7, P17-F1) | Prompt 29 |
| P18-F2 | Registry alerts (unfilled governance assignments, code limits approaching) still reach AfroLandTech as log, audit and screen only; send them through the engine to platform registry maintainers | Prompt 19 or the next registry change |
| P18-F3 | The pending-registrations notice to identity reviewers (P16-F11): the notification type `identity.pending_registrations` exists; its daily caller does not yet | Next Learner Identity change |
| P18-F4 | Show real SMS usage on the platform schools list (P12-F5) from `SmsAccounts::summary` | Prompt 19 |
| P18-F5 | Read recipients through module read APIs (Guardians, Enrollment, Classes, Staff) instead of direct read-only queries, and the Eloquent models of other modules used directly (`Identity\Models\SchoolUser`, `Classes\Models\ClassLevel`), which `NotificationsForeignTablesTest` does not see (ADR 0023 §2a, architecture review finding 1 and its confirmation) | When those modules next change; before Prompt 29 |
| P18-F6 | Security review lows kept for later: webhook replay window for the real provider (L1, with EV-10); a dedicated pepper for the push endpoint hash instead of the app key (L3); a per-user limit on recipient previews (L4) | Prompt 40 (L1), Prompt 30 (L3, L4) |
