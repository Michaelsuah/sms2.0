# PROMPT 44 — Pilot school rollout

## 1. Purpose
Onboard the AfroLandTech pilot cohort onto production through the governed workflow, after a capacity review. Support guided setup, observe real usage on low-end devices and slow networks, and collect structured feedback and metrics to decide on wider onboarding.

## 2. Architecture sections to review
§2, §3, §5 (context), §8.5 (onboarding), §9.6 and §19.2.4 (capacity review before batches), §23 (pilot band), §27 (phases; Phase 6 modules by demand), §30.3 (guided setup, training support), §33.6, §26.2 (EV-15 measured capacity; EV-11 billing prices).

## 3. Implementation objectives
Pilot schools are live with correct configuration, trained users, monitored performance, and a feedback loop that turns findings into prioritized work.

## 4. Detailed tasks
1. **Readiness.** Prompt 43 passed. The pilot list, agreements (§9.10.6 service agreement contents, EV) and contacts come from AfroLandTech (EV-22). Capacity review against Prompt 39 measurements is recorded (EV-15).
2. **Per school.**
   - Onboarding record → approval → provisioning → location capture and verification (maker-checker) → first admin invite and MFA → guided setup checklist completed with the school: academic year and structure, classes and subjects, staff, **school-approved grading and promotion rules**, fees and currency, users and roles, feature activation per the agreed plan.
   - SMS allocation.
   - Subscription rate entered by AfroLandTech management, or billing deferred (D-34).
3. **Training.** Role quick guides (printable, Prompt 46 drafts), short in-app help, and on-site or remote sessions. A practice mode is a later enhancement (§30.3); use a demo tenant for training.
4. **Data migration (if needed).** Import of existing student lists through a validated CSV import with the identity checks (duplicates never auto-merged). If the import tool isn't built yet, build it now as a registrar-facing, audited, dry-run-first import that uses the normal registration path (Learner Identity Service). Never bulk-insert around the identity service.
5. **Monitoring.** Daily review of errors, queue waits, slow queries, SMS delivery rates, sync failures and device issues for the first weeks. Weekly capacity snapshot.
6. **Feedback loop.** A structured feedback log (issue, school, role, severity, screenshot). Weekly triage into fix-now, backlog, or AfroLandTech decision needed. Phase 6 modules are brought forward if a pilot school needs them (§27).
7. **Pilot exit review.** After the agreed pilot period: metrics (active users, attendance and grade entry adoption, sync success, SMS delivery, support tickets, performance), the §33.6 items re-verified in production, a lessons-learned report, and a recommendation on the next onboarding batch (with a capacity review).

## 5. Required Claude Code agents
project-orchestrator (lead), infrastructure-dr-engineer (monitoring and capacity), ux-accessibility-designer (usability observation), documentation-engineer (guides), qa-automation-engineer (regressions).

## 6. Required skills
release-management, monitoring-observability, ux-accessibility, technical-documentation.

## 7. Required external tools
Production monitoring, the feedback tracker (the execution register or the issue tracker chosen by AfroLandTech).

## 8. Expected files and deliverables
Pilot runbook, the per-school onboarding record, the import tool (if built), the feedback log, weekly reports, and the pilot exit report.

## 9. Database changes
None planned, beyond the import tool tables if built (tenant `import_batches`, `import_rows`).

## 10. Security requirements
- MFA enforced for all privileged pilot users.
- Real personal data now exists, so least-privilege support access is used and audited.
- Incident response is active.

## 11. Tenant isolation requirements
Each pilot school has its own DB. Weekly automated isolation smoke test in production (test tenant).

## 12. Automated tests
Production smoke and synthetic monitoring. Regression tests for every pilot defect fixed.

## 13. Manual verification
On-site observation of staff using the PWA on their own phones.

## 14. Acceptance criteria
- AC1: Every pilot school is onboarded through the governed workflow, with school-approved academic rules.
- AC2: Monitoring is healthy, with no unresolved Critical incidents.
- AC3: The pilot exit report is accepted by AfroLandTech, with the next-batch recommendation backed by capacity evidence.

## 15. Dependencies on previous prompts
43 Passed.

## 16. Conditions before proceeding
EV-22 (pilot selection and agreements) and EV-23 (the school service agreement states the §9.10 lifecycle, export rights and deletion; §9.10.6 row 2 blocks signing pilot agreements until it does).

## 17. Documentation updates
Pilot runbook, guides updated from feedback, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus pilot metrics.
