# Prompt 18 — decisions, implementation notes, questions and follow-ups (10 December 2026)

Written by Claude Code during Prompt 18: the Notification Engine and the central SMS credit ledger. The implementation recommendations are in ADR 0023. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session

D18-1 to D18-7 were asked in the Claude Code session on 10 December 2026, before the engine was built. The AfroLandTech user running the session chose the recommended option each time.

| ID | Question | Answer | What it means |
|---|---|---|---|
| D18-1 | **Q-031**: what is the "academic term" of the D-31 emergency allowance when the school designs its own calendar? | **Top-level period** (recommended) | The term is the top-level dated period below the academic year in the school's own calendar (for example "Semester 1"). A school without dated top-level periods uses its active academic year. A school with neither uses the platform term table that AfroLandTech platform administrators enter. With no term at all, an Emergency SMS can use only the ordinary balance, and the screen says why. |
| D18-2 | **Q-058** (with D6-3): SMS that no school pays for: governance users, onboarding applicants, offboarding notices, security codes | **Separate platform ledger with the same rule** (recommended) | An append-only AfroLandTech platform ledger with the same atomic reservation. Governance, applicant and lifecycle SMS are refused when it is empty (in-app and email still go). Security SMS (sign-in codes, password resets) is never blocked: it is recorded and may take the platform balance below zero, which raises an alert to platform administrators. |
| D18-3 | **Q-061**: segment sizes: §12.5 says 160 GSM-7 / 70 Unicode; the prompt says multipart 153 / 67 | **160/70 for one segment, 153/67 per segment when longer** (recommended) | Matches how carriers bill long messages, so credits are never under-reserved. The four sizes are platform configuration, reviewed against the Orange agreement (EV-10). |
| D18-4 | **Q-124 / Q-060**: initial allocation at onboarding and plan allocations, with no quantities (EV-11; billing is Prompt 26) | **A platform administrator enters the quantity** (recommended) | Provisioning lists the school under "Initial allocation pending" on the platform SMS console. A holder of `sms.allocate` enters the quantity and a reason; it is a `plan_allocation` entry. Plan allocations are manual until Prompt 26. No quantity exists in code. Schools provisioned before Prompt 18 are listed the same way (P12-F3). |
| D18-5 | **Q-059**: are credits for a scheduled SMS reserved when it is scheduled or when it is sent? | **When it is scheduled** (recommended) | A scheduled send can never fail later for lack of balance. Cancelling releases the whole reservation. Scheduled sends are pending items in the feature-deactivation impact preview (P08-F2). |
| D18-6 | Unusual-consumption and low-balance alert thresholds (§12.5 names the alerts, not the values) | **Configuration defaults, editable** (recommended) | Unusual: a school's consumption in a day is more than 3 × its average daily consumption over the previous 30 days and more than 100 credits. Low balance: each school sets its own threshold (none until set); the platform sees every school at or below zero. Both are implementation-recommendation defaults in platform configuration (Q-156), changed by platform administrators. |
| D18-7 | P17-F1: may teachers message the guardians of their own class without seeing the numbers? | **Not now** (recommended) | Teachers send class SMS only when a school role gives them `sms.send`; recipients are resolved on the server and phone numbers are never shown to the sender. A teacher-specific "message the guardian" action is a follow-up for the Teacher Portal (Prompt 29, P18-F1). |

## Implementation notes (recorded during the work; details in ADR 0023)

| ID | Note |
|---|---|
| N18-1 | **ADR number.** The prompt names "ADR 0015", which Prompt 11 already used (monitoring). The Prompt 18 ADR is **0023**. |
| N18-2 | **P17-F6 closed first.** Every school a test provisions is dropped after the test (`tests/Support/DropsProvisionedSchools.php`); `scripts/school-schema-gate.php` fails the gate on leftovers; the test stack is back on one file per table. |

## Open questions raised

| # | Question | Interim behaviour |
|---|---|---|
| Q-156 | Unusual-consumption and low-balance thresholds (D18-6): AfroLandTech confirms or replaces 3 × the 30-day daily average and 100 credits | The D18-6 defaults, editable by platform administrators |

## Follow-ups

| ID | Follow-up | Owner |
|---|---|---|
| P18-F1 | Teacher "message the guardians of my class" action without showing numbers (D18-7, P17-F1) | Prompt 29 |
