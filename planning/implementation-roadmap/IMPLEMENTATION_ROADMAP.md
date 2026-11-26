# Implementation Roadmap

The programme follows the v1.4 phase plan (§27) and dependency maps (§21, §21.1, §29.D). Two adjustments, both permitted by §27, are marked **(sequencing)**:

1. **Notification Engine before Attendance.** The Notification Engine is built at the start of Phase 2 (Prompt 18) because Attendance, Grade Change Alerts and every later module depend on it (§21).
2. **Communication and portals after their content.** Communication and the portals (Prompt 29) come after records, documents and transfers, because the portals display those records.

Security, audit, isolation, backup and monitoring are continuous from Prompt 04 onward (§27 "Ongoing").

| Phase (§27) | Prompts | Exit gate (must be evidenced in the execution register) |
|---|---|---|
| Foundation | 00–03 | The Laravel `sms2.0` app runs in Docker; the CI pipeline is green; the planning blueprint is accepted; the Claude Code framework is validated |
| Phase 0 — Architecture & product foundation | 04–11 | **§27 Phase 0 exit:** a test school is provisioned into its own database; cross-tenant access tests fail as expected; a restore test passes. Added by the programme (IMPL-REC, from §33.6 items 3 and 7): MFA is enforced; feature states block writes. KVM 4 provisioning is Phase 0 in §27 but production waits for Prompt 43 (Q-084) |
| Phase 0–1 lifecycle | 13 | Offboarding schedule test (D-20, D-22); two-person deletion; tenant export |
| Phase 1 — Platform & school foundation | 12, 14–17 | **§27 Phase 1 exit:** a pilot school can be onboarded, located, configured, and can register learners with correct IDs |
| Phase 2 — Academic operations | 18–22 | **§27 Phase 2 exit:** a school can run a full academic year from enrollment to promotion (end-to-end scenario test) |
| Phase 3 — Financial & administrative | 23–26 | Fees through accounting reconcile; payroll runs lock; subscription billing allocates correctly; separation tests pass | IMPL-REC exit check (§27 states none; Q-086; see `docs/acceptance/ACCEPTANCE_GATES.md`):
| Phase 4 — Official records & communication | 27–30 | Documents verify centrally; transfers complete across tenants; portals live; PWA offline flows pass; holds are built but gated | IMPL-REC exit check (§27 states none; Q-086; see `docs/acceptance/ACCEPTANCE_GATES.md`):
| Phase 4A | 31 | Lightweight learning acceptance list (§10.11.14) |
| Phase 4B | 32 | Jitsi pilot measured on a separate server (EV-14); production stays gated until the results are approved |
| Phase 5 — Public & governance | 33–34 | Public pages read only from the publication store; governance workflow, suppression and grants pass | IMPL-REC exit check (§27 states none; Q-086; see `docs/acceptance/ACCEPTANCE_GATES.md`):
| Phase 6 — Extended operations | 35–36 | Activated modules pass their tests; inactive modules have zero footprint | IMPL-REC exit check (§27 states none; Q-086; see `docs/acceptance/ACCEPTANCE_GATES.md`):
| Cross-phase consolidation | 37–40 | Report catalogue complete; security hardening; DR drills within RTO; integration readiness |
| Pre-pilot | 41–43 | **§33.6 must-pass list** fully green; pentest findings closed; production deployed **only with explicit authorization** |
| Pilot | 44 | Pilot schools onboarded after a capacity review; usability with real staff |
| Phase 7 | 45 | Only items whose triggers or approvals exist |
| Handover & acceptance | 46–47 | Documentation complete; final acceptance against every requirement and decision |

## Verified against §27 (Prompt 01, 26 November 2026)
Every §27 bullet maps to a prompt:
- **Phase 0:** 04–11
- **Phase 1:** 12, 14–17
- **Phase 2:** 18–22
- **Phase 3:** 23–26
- **Phase 4:** 27–30
- **Phases 4A and 4B:** 31 and 32
- **Phase 5:** 33–34
- **Phase 6:** 35–36
- **Phase 7:** 45

Open points, all logged as questions:
- **Phase 0 items with an open placement (Q-091):** the publication-store skeleton (Prompt 04) and the tenant-export pipeline core (Prompt 11; §29.A.1 says Phase 0).
- **Phase 1 items with an open placement (Q-091):** the school profile and website foundation (Prompt 12) and the admissions foundation (Prompt 16).
- **Phase 2 "academic reporting for the school"** has no named owner (Q-036). The proposed owner is Prompt 22.
- **Exit checks:** §27 states them only for Phases 0–2. The others are IMPL-REC (Q-086).
- **§33.6 "before the first school is onboarded"** is read as the first real school in production (Q-085).
- **KVM 4 provisioning** is Phase 0 in §27 and §33.1, but production is authorized only in Prompt 43 (Q-084).

## Pilot fast path (optional, AfroLandTech decision)
§27 allows extended modules to move to after the pilot, and any module to be brought forward when a pilot school needs it. AfroLandTech may therefore choose to run 41–44 directly after 34. In that case 35–36 and the remaining cross-phase work run afterwards, and 41–42 are repeated before final acceptance. Record the choice in the execution register.

## Parallelism
Prompts are sequential by default. These pairs may run in parallel git worktrees once both entry conditions hold:
- 09 ∥ 10 (both after 08)
- 14 ∥ 15
- 25 ∥ 26 (both after 24)
- 31 ∥ 33
- 35 ∥ 36

The project-orchestrator must merge them, and the full test suite must pass after the merge.
