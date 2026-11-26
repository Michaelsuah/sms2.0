# PROMPT 25 — Human Resources expansion and Staff Payroll

## 1. Purpose
Expand the base staff records into the full Human Resources module (§10.10). Implement centrally activated Staff Payroll (§11.8) with school-configured deductions only (no hardcoded statutory rates), the payroll run workflow, locked periods, payslips and reports, under segregated permissions.

## 2. Architecture sections to review
§10.10 (complete), §11.8 (complete, including the deduction rules table and workflow), §5 (government payroll context), §10.6.2 (salary currency), §10.8 (Teacher Portal payslips), §16.1–§16.2 (Payroll Officer; segregated permissions), §18.2, §26.2 (statutory payroll EV-08), §17 (payroll and HR reports), §21.1.

## 3. Implementation objectives
- HR records for employment, qualifications, workload, leave, transfers, training, performance, restricted disciplinary records, and separation.
- Payroll with structures, allowances, deductions and advances, running Draft → Adjust → Review → Approve → Pay → Payslips → Lock.
- No money movement.
- No "statutory" wording unless the rule is verified.

## 4. Detailed tasks
1. **HR expansion (§10.10 table).**
   - Employment history, positions, departments, contracts and appointment letters generated from templates (document engine from Prompt 27; until then store uploaded copies and add the template hook).
   - Qualifications, certificates and specialization, with verification (verified by, method, date, status: Unverified, Verified, Could not verify).
   - Teaching assignments (links to Prompt 17).
   - Workload: periods per week from the timetable, number of classes, subjects and students, sponsor duties. Workload report by teacher, department and school, with school-set threshold warnings.
   - Leave types, requests, approval, balances (where entitlements are used) and a leave calendar.
   - Transfers: internal moves between departments or positions, and leaving to another school (§10.10 Transfers row).
   - Training and professional development.
   - Performance appraisals (school-chosen rating scale).
   - **Disciplinary records:** restricted permission; designated HR or Principal roles only; **every read audited**.
   - Separation and retirement with a clearance checklist; records are retained read-only.
   - Government-paid teachers are recorded with that employment type. No government payroll integration.
2. **Payroll configuration (payroll-configuration permission).**
   - Salary structures (grade/step scales or individual salaries).
   - Allowance types (transport, housing, responsibility, e.g. a Class Sponsor allowance).
   - Salary currency per staff member: LRD, USD or split.
   - Payslip template and approval roles.
   - Optional: pay per period or per hour taught for part-time teachers, with quantities entered manually (§11.8 optional features).
3. **Deduction rules (§11.8 table).**
   - Name and description; calculation (fixed amount in a stated currency, or a percentage of a defined base such as basic or gross); applies to individuals and/or staff categories; effective date, optional end date, frequency (every period, specific months, N installments); mandatory or optional (optional only for enrolled staff).
   - Every change to a rule or an individual's deduction is audited with previous and new values, user, time and reason, and applies from its effective date. It never alters locked periods.
   - **Labelling:** payslips and reports call these "school-configured deductions". Block the words "statutory" and "tax-compliant" with a validation rule on names and descriptions, and a template check, unless a verified rule record exists (EV-08). Keep room for future statutory rule types (versioned by effective date) without changing the run workflow.
4. **Advances.** Staff advances with repayment schedules, recovered in payroll.
5. **Payroll run.**
   - Open the period (month).
   - Generate Draft = structure + allowances − deductions − advance recoveries.
   - Adjustments, each with a reason. Attendance-based deductions only as explicit, reviewed adjustments; never automatic.
   - Review → Approval by an authorized role.
   - Payment Recorded (method cash/bank/mobile money label, currency, date, reference). **AfroLandTech SMS records payments; it never moves money.**
   - Payslips issued → Period Locked.
   - A locked period is immutable. Corrections are adjustments in a later period referencing the original.
   - Approved payroll posts as expenditure with balanced postings (Prompt 24 hook).
6. **Payslips.** PDFs with a gross-to-net breakdown (gross, each allowance, each deduction by name, net) in the salary currency or currencies. Staff see only their own payslips in the Teacher Portal where enabled (Prompt 29 surfaces them; the API comes now). Notification "payslip available" through the engine (in-app/email; SMS only if the school opts in), and an approval-pending notice to approvers (§11.8).
7. **Reports.** Monthly payroll register; allowances and deductions summary by rule; outstanding advances; payment list by method and currency; staff payroll history; HR reports (workload, leave, qualifications).
8. **Permissions.**
   - Separate permission sets: payroll processing, payroll configuration, and payroll reports.
   - The general Finance and School Administrator roles **don't** include payroll unless explicitly granted.
   - Payroll data and HR data (especially disciplinary and performance records) are excluded from cross-tenant analytics; governance reporting uses only aggregate staff indicators (§10.10 Rules). Flag the tables for Prompt 34/37.
   - AfroLandTech support access to payroll is audited.
9. **Feature keys:** hr.extended, payroll (with dependencies HR + Expenditure + Currency).

## 5. Required Claude Code agents
laravel-backend-engineer (lead), financial-integrity-specialist (payroll maths), security-engineer (mandatory), livewire-frontend-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, financial-integrity, laravel-security, data-privacy, pest-testing.

## 7. Required external tools
A PDF renderer, Pest.

## 8. Expected files and deliverables
`app/Modules/HR/**`, `app/Modules/Payroll/**`, UIs, payslip template, reports, docs, and `docs/privacy/hr-payroll.md`.

## 9. Database changes
Tenant: `employment_history`, `contracts`, `qualifications`, `qualification_verifications`, `leave_types`, `leave_requests`, `leave_balances`, `trainings`, `appraisals`, `staff_disciplinary_records`, `separations`, `salary_structures`, `salary_grades`, `staff_salaries`, `allowance_types`, `staff_allowances`, `deduction_rules`, `staff_deductions`, `deduction_rule_history`, `advances`, `advance_repayments`, `payroll_periods`, `payroll_runs`, `payroll_lines`, `payroll_adjustments`, `payroll_payments`, `payslips`.

## 10. Security requirements
- Segregated payroll permissions.
- Disciplinary read audit.
- Staff see their own payslips only.
- Salary data never in logs.
- Exclusion flags for analytics.
- Statutory wording blocked.

## 11. Tenant isolation requirements
Isolation tests for HR and payroll routes, payslip downloads and payroll jobs.

## 12. Automated tests
- Gross-to-net golden tests (multi-currency, split salary, percentage of base, installment deductions, optional enrollment).
- Locked period immutability, with corrections in the next period.
- No automatic attendance deduction.
- Admin without a payroll grant gets 403.
- Staff see only their own payslip.
- Disciplinary reads are audited.
- "Statutory" wording rejected.
- Rule change history.
- Workload calculation from the timetable.
- Leave balances.
- Isolation.

## 13. Manual verification
A payroll officer runs a month with one split-currency staff member and an advance, approves, records payment, and issues payslips. Confirm the general admin can't see payroll.

## 14. Acceptance criteria
- AC1: The HR module covers every §10.10 area with restricted disciplinary access.
- AC2: The payroll workflow and locking per §11.8.
- AC3: School-configured deductions only, with no statutory claims (EV-08 gate).
- AC4: Segregated permissions and analytics exclusion.
- AC5: Isolation passes. Security review passed.

## 15. Dependencies on previous prompts
17, 23, 24 Passed (posting hook).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, a payroll officer quick guide, a staff guide "Viewing your payslip", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
