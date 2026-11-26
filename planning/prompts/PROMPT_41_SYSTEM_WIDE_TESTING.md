# PROMPT 41 — System-wide testing and the Section 33.6 must-pass suite

## 1. Purpose
Run and complete end-to-end, cross-module, role-based testing of the whole ecosystem:
- the Section 33.6 "must pass before the first school is onboarded" list as one automated, evidenced suite
- accessibility, low-bandwidth and mobile tests
- usability testing with real school staff

## 2. Architecture sections to review
§33.6 (every bullet), §27 phase exits, §24, §24.1, §30.3–§30.5, §14 (offline), §5 (context), plus all acceptance criteria in `docs/acceptance/ACCEPTANCE_GATES.md`.

## 3. Implementation objectives
A single command produces the pre-pilot evidence pack. Every §33.6 item is green, and real-user usability has been observed and acted on.

## 4. Detailed tasks
1. **§33.6 suite** (`tests/Acceptance/PrePilot/`), one test group per bullet:
   1. cross-tenant isolation: requests, queues, files, exports, map endpoints, all denied
   2. authorization per domain, including governance roles blocked from every platform route
   3. feature-state tests: inactive and read-only block new transactions server-side
   4. concurrency for school codes, Learner IDs and Student IDs
   5. duplicate detection never auto-merges
   6. backup and single-school restore within the RTO (scripted drill)
   7. MFA enforcement, enrolment and recovery for every D-61 role (platform, governance, school administrator, finance, payroll, HR): login refused server-side without a verified second factor
   8. offboarding schedule: deletion = Cancelled + 120 days, warning at day 106, website offline and directory Inactive at Cancelled
   9. Student ID derivation with leading zeros; 100th district refused
   10. map failure: onboarding works with tiles stopped
   11. low-bandwidth and low-end Android usability of onboarding, registration and attendance with real staff (manual + recorded)
   12. monitoring and alerting active for CPU, RAM, disk, queues, backups and errors (alert drill)

   `make prepilot` runs all of them and writes `docs/evidence/PRE_PILOT/`.
2. **Cross-module E2E journeys (Playwright),** each on desktop and mobile:
   - onboarding → first admin → setup checklist complete
   - a full academic year (Phase 2 exit) plus documents and a transfer
   - finance cycle + subscription bulk payment + D-71 entry
   - governance return through all levels
   - public verification and transfer status
   - offline teacher day
   - online learning lesson + live session (Fake provider)
3. **Role coverage.** Each of the 12 dashboard user groups has at least one E2E journey. The permission matrix test covers 100% of routes.
4. **Accessibility.** axe on every main page template (0 serious or critical), plus a keyboard-only pass on the key journeys.
5. **Low bandwidth.** Throttled 3G and CPU-throttled mobile runs. Page-weight and timing budgets per §24.1 recorded. Fix regressions.
6. **Regression and data integrity.** Golden tests (grades, allocations, postings) re-run against a large synthetic dataset (e.g. 5 schools × 800 students × a full year).
7. **Usability study (§33.6 bullet 11, §27 Ongoing).**
   - With AfroLandTech, run moderated sessions with real staff (registrar, teacher, bursar, school admin) on low-end Android phones and slow networks.
   - Record task success, time and issues.
   - Fix high-severity usability issues, and log the rest.
8. **Defect triage.** Every failure gets an issue, a severity and an owner. The pilot can't start with open Blocker or Critical defects.

## 5. Required Claude Code agents
qa-automation-engineer (lead), ux-accessibility-designer, performance-engineer, multi-tenancy-specialist, project-orchestrator.

## 6. Required skills
pest-testing, playwright-browser-testing, ux-accessibility, performance-testing, tenancy-isolation.

## 7. Required external tools
Pest, Playwright, axe-core, k6, real Android devices.

## 8. Expected files and deliverables
`tests/Acceptance/PrePilot/**`, E2E journeys, the `make prepilot` target, `docs/evidence/PRE_PILOT/**`, the usability study report, and the defect log.

## 9. Database changes
None (synthetic data seeders for testing only).

## 10. Security requirements
Synthetic data only; no real personal data in tests or recordings without consent.

## 11. Tenant isolation requirements
Isolation is the first §33.6 item. Coverage must be 100%.

## 12. Automated tests
As described above.

## 13. Manual verification
The usability sessions with real staff, plus a review of the evidence pack by AfroLandTech.

## 14. Acceptance criteria
- AC1: All 12 §33.6 items pass with evidence.
- AC2: All cross-module journeys pass on desktop and mobile.
- AC3: Accessibility and low-bandwidth budgets met or recorded with approved exceptions.
- AC4: No open Blocker or Critical defects.
- AC5: The usability study is done and high-severity issues are fixed.

## 15. Dependencies on previous prompts
37–40 Passed. CI available (deferral from Prompt 03 closed).

## 16. Conditions before proceeding
AfroLandTech arranges the usability participants.

## 17. Documentation updates
Test strategy doc, evidence pack, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the §33.6 checklist with evidence links.
