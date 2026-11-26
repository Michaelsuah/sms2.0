# PROMPT 36 — Discipline, clinic, welfare, infrastructure, feeding, inspection, grants, alumni, activities and guidance (Phase 6 exit)

## 1. Purpose
Build the remaining centrally activated extended modules:
- the sensitive care modules, with the strictest access and read auditing: Discipline (§11.5), School Clinic/Health (§11.6), Student Welfare & Safeguarding (§11.12)
- the operational and community modules: Infrastructure & Facilities (§11.9), School Feeding (§11.11), Inspection & Supervision (§11.13), Grants (§11.14), Alumni (§11.15), Extracurricular & Sports (§11.16), Career & Guidance (§11.17)

Then pass the Phase 6 exit gate.

## 2. Architecture sections to review
§11.5, §11.6, §11.9–§11.17 (table), §11 intro (sensitive information restrictions), §10.9.2 (conduct records in the transfer packet; health and welfare never), §16.2, §18.2, §18.5 (audit of sensitive reads), §8.6 and §29.A.2 (inspection by governance users within scope), §10.6.5 (fund rules for grants and feeding), §17.1 (infrastructure aggregates to governance), §27 Phase 6.

## 3. Implementation objectives
- Sensitive records are visible only to named designated roles. Every read is audited. They never appear in portals, transfer packets or analytics, except the transferable conduct records under explicit policy review.
- Operational modules feed only aggregates above the school.
- Publication and contact require recorded consent.

## 4. Detailed tasks
1. **Discipline (§11.5).**
   - Incidents with category and severity (school-defined), action taken, case status, and an optional escalation workflow for repeat incidents.
   - Parent notices on qualifying incidents per school policy (through the engine).
   - Reports by student, class and category, and a repeat-incident report.
   - Access: discipline and guidance and authorized admins only.
   - **Transfer packet:** only records the school's policy marks as transferable, reviewed by an authorized staff member before release (Prompt 28 consumes this through a dedicated provider).
2. **Clinic / Health (§11.6).** Student health profile (allergies, conditions, emergency contact), visit and incident log, optional medication administration log, urgent incident notice to guardians, visit and recurring-condition reports (aggregate, restricted). **Highest sensitivity:** clinic and admin roles only, with stricter audit logging than other modules (every read logged; asking the user for a purpose is an implementation recommendation in an ADR, not a §11.6 requirement). Never in portals, packets or analytics.
3. **Welfare & Safeguarding (§11.12).** Welfare cases and referrals, counselling notes, safeguarding concerns, case status and follow-up, and a designated safeguarding lead. **Strictest:** named designated roles only (assignment to named users, not just a role); every read audited. Never in portals, packets or analytics.
4. **Infrastructure & Facilities (§11.9).** Buildings, classrooms (capacity, condition), labs and equipment, water, sanitation, electricity source, furniture counts, condition assessments and repair requests (linked to expenditure). Defined aggregate indicators feed governance infrastructure returns (register indicators for Prompt 34; aggregates only leave the school).
5. **School Feeding (§11.11).** Feeding days, meals served, enrolled beneficiaries (restricted list), food stock received and used (inventory link), feeding fund tracking (restricted funds rules), and donor or programme reporting.
6. **Inspection & Supervision (§11.13).** Inspection visits by authorized governance users (within geo scope) or internal supervisors; checklists, findings, action plans and follow-up status. The school sees and responds to findings. Visible to the school and the assigned officers only. Records live in the school DB, with a central summary only as needed for the governance dashboards. Access path: governance users act through an audited, scope-checked service. Document whether it is a cross-tenant write path; if it requires one, record it as an **open question for AfroLandTech** before implementing, because §9.2.1 lists only four cross-tenant services. The alternative is storing inspection records centrally with the school's response mirrored. Choose only after the answer, with the ADR citing §11.13 and §9.2.1.
7. **Grants (§11.14).** Applications and awards, conditions, tranches received, budget, spending against the grant, donor reports. Restricted fund rules apply (Prompt 24).
8. **Alumni (§11.15).** Records created from graduates and leavers **with recorded consent for contact**; events; communications (engine); contributions recorded as donations (fund link).
9. **Extracurricular & Sports (§11.16).** Clubs, teams, memberships, events, fixtures and results, achievements. Achievements are published only with consent (to the website via the publication store).
10. **Career & Guidance (§11.17).** Guidance sessions, career interests, subject-choice advice, post-school destinations. Notes are restricted to guidance roles.
11. **Analytics exclusions.** Mark welfare, clinic, discipline, HR disciplinary and payroll tables as excluded from aggregation (an arch test checks the aggregation job against the exclusion list).
12. **Phase 6 exit.** Activated modules pass their tests; inactive modules have zero footprint; sensitive-read audits are proven. Write `docs/evidence/PHASE_6_EXIT.md`.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), security-engineer (mandatory for sensitive modules), reporting-governance-specialist (indicators and exclusions), livewire-frontend-engineer, chief-architect (inspection decision, Phase 6 sign-off), code-reviewer.

## 6. Required skills
laravel-module-development, data-privacy, laravel-security, reporting-suppression, pest-testing.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/{Discipline,Clinic,Welfare,Infrastructure,Feeding,Inspection,Grants,Alumni,Activities,Guidance}/**`, UIs, privacy notes per sensitive module, ADR 0021 (inspection data placement, after AfroLandTech's answer), docs, and `docs/evidence/PHASE_6_EXIT.md`.

## 9. Database changes
Tenant tables per module, all registered in data classification. Clinic, welfare and discipline tables are marked sensitive with read-audit triggers at application level. Central tables only if ADR 0021 requires them.

## 10. Security requirements
- Designated-role access for the sensitive modules.
- Every read audited.
- Never in portals, packets or analytics (except policy-reviewed transferable conduct).
- Consent records for alumni contact and achievement publication.

## 11. Tenant isolation requirements
Isolation tests for all modules. Inspection access is scope-checked and audited.

## 12. Automated tests
- Sensitive read audit: every view, list or export creates an audit row.
- Non-designated users get 403, including the Principal unless designated for welfare.
- Exclusion from portals and packets (render tests) and from aggregation (arch test).
- Transferable conduct only after review.
- Consent gates.
- Restricted fund rules for grants and feeding.
- Infrastructure indicators produce aggregates only.
- Inspection scope.
- Isolation.

## 13. Manual verification
A welfare lead records a concern. The Principal (not designated) can't open it. The audit view shows the welfare lead's reads.

## 14. Acceptance criteria
- AC1: Each module matches §11.5, §11.6 and the §11.9–§11.17 table.
- AC2: Sensitive-module restrictions and read auditing proven.
- AC3: Inspection data placement decided with AfroLandTech and documented. No unapproved cross-tenant path.
- AC4: **Phase 6 exit** signed off.

## 15. Dependencies on previous prompts
24, 28, 34 Passed (may run in parallel with 35, except Infrastructure & Facilities and School Feeding, which depend on Inventory (§11.9–§11.17 table) and wait for its Prompt 35 delivery).

## 16. Conditions before proceeding
AfroLandTech's answer on inspection data placement before the Inspection submodule is built. The other submodules can proceed.

## 17. Documentation updates
Module docs, privacy notes, designated-role guides, CHANGELOG, and the register (tag `phase-6`).

## 18. Final report requirements
Protocol section D, plus a per-module completion table.
