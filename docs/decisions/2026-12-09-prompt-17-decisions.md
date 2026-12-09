# Prompt 17 — decisions, implementation notes, questions and follow-ups (9 December 2026)

Written by Claude Code during Prompt 17: base staff records, classes, subjects, class-subject assignments, enrolment, timetable, Class Sponsors and Assistant Sponsors, and the Phase 1 exit. The implementation recommendations are in ADR 0022. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session

Asked in the Claude Code session on 9 December 2026, before implementation started. The AfroLandTech user running the session chose the recommended option each time.

| ID | Question | Answer | What it means |
|---|---|---|---|
| D17-1 | P16-F21 / D16-2: once class assignments exist, what may teachers see of their assigned students' guardian contacts? | **No contacts** (recommended) | Subject teachers, Class Sponsors and Assistant Sponsors see the student record (name, IDs, class, status, photo) of students enrolled in a class they hold an active assignment for. They never see guardian phone numbers or email addresses. Contact goes through the school office or the Notification Engine (Prompt 18). Staff with school-wide scope keep what D16-2 gives them. |
| D17-2 | §10.3 gives a class section a "capacity" without a rule: what happens when a student is enrolled into a full section? | **Allow with a reason** (recommended) | The person enrolling is warned that the section is full. Enrolling anyway needs a typed reason, which goes into the audit log. A learner is never left without a place because of a number. A section with no capacity set has no limit. |
| D17-3 | §10.3.1 "a teacher may sponsor more than one class where the school allows it": what is the default? | **Off by default** (recommended) | One primary sponsorship per teacher per academic year, until the school administrator turns on "allow a teacher to sponsor more than one class" in the school settings. The setting applies to primary sponsorship only; there is no limit on Assistant Sponsor assignments. |
| D17-4 | Scope of the smaller follow-ups that earlier prompts aimed at Prompt 17 | **Security follow-ups now** (recommended) | Done in Prompt 17: P15-F9, P15-F10, P15-F11, P16-F16 and P16-F18, along with the core items P07-F7, P15-F4, P16-F1, P16-F21 and the assignment reference rework. Moved to Prompt 41 with a register note: P16-F12, P16-F15, P16-F17, P16-F19 and P16-F20. |

## Implementation notes (recorded during the work; details in ADR 0022)

_Filled in as the work proceeds._

## Open questions raised

_None yet._

## Follow-ups

_None yet._
